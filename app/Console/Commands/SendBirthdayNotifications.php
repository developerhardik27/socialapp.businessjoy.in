<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use App\Services\NotificationService;

class SendBirthdayNotifications extends Command
{
    protected $signature = 'birthdays:send';

    protected $description = 'Send birthday notifications at 08:00 Asia/Kolkata to all app users';

    protected $tz = 'Asia/Kolkata';

    public function handle()
    {
        $today = Carbon::now($this->tz);
        Log::info('birthdays:send started for ' . $today->toDateString() . ' (' . $this->tz . ')');
        $this->info("birthdays:send started - {$today->toDateTimeString()} {$this->tz}");

        $companies = DB::table('company')
            ->where('is_deleted', 0)
            ->where('is_active', 1)
            ->get();

        foreach ($companies as $company) {
            if ($company->id == 1) {
                continue;
            }

            try {
                $this->processCompany($company, $today);
            } catch (\Throwable $e) {
                Log::warning("birthdays:send failed for company {$company->id}: " . $e->getMessage());
                $this->warn("company {$company->id}: " . $e->getMessage());
            }
        }

        Log::info('birthdays:send finished for ' . $today->toDateString());
        $this->info('Done.');
        return 0;
    }

    protected function processCompany($company, Carbon $today)
    {
        config(['database.connections.dynamic_connection.database' => $company->dbname]);
        DB::purge('dynamic_connection');
        DB::reconnect('dynamic_connection');

        if (!Schema::connection('dynamic_connection')->hasTable('family_person')
            || !Schema::connection('dynamic_connection')->hasTable('notification_send_log')) {
            $this->line("company {$company->id}: required tables missing - skipped");
            return;
        }

        // send only once per company per date
        $logKey = 'birthday:' . $today->toDateString();
        $logged = DB::connection('dynamic_connection')->table('notification_send_log')
            ->insertOrIgnore(['log_key' => $logKey, 'created_at' => now(), 'updated_at' => now()]);
        if (!$logged) {
            $this->line("company {$company->id}: already sent for {$today->toDateString()} - skipped");
            return;
        }

        // today's birthdays (29 Feb celebrated on 28 Feb in non-leap years)
        $month = $today->month;
        $days  = [$today->day];
        if (!$today->isLeapYear() && $month === 2 && $today->day === 28) {
            $days[] = 29;
        }

        $persons = DB::connection('dynamic_connection')->table('family_person')
            ->where('is_deleted', 0)
            ->whereNotNull('dob')
            ->whereMonth('dob', $month)
            ->whereIn(DB::raw('DAY(dob)'), $days)
            ->select('id', 'family_id', 'full_name', 'first_name', 'mobile')
            ->get();

        if ($persons->isEmpty()) {
            $this->line("company {$company->id}: no birthdays today");
            return;
        }

        // hide persons whose login user has show_birthday = false
        $personIds = $persons->pluck('id')->all();
        $hiddenPersonIds = [];
        if (Schema::connection('dynamic_connection')->hasTable('user_notification_settings')) {
            $hiddenPersonIds = DB::table('users')
                ->join(
                    DB::raw('`' . $company->dbname . '`.user_notification_settings as uns'),
                    'uns.user_id', '=', 'users.id'
                )
                ->where('uns.show_birthday', 0)
                ->whereIn('users.family_person_id', $personIds)
                ->pluck('users.family_person_id')
                ->all();
        }
        $persons = $persons->reject(fn($p) => in_array($p->id, $hiddenPersonIds))->values();

        if ($persons->isEmpty()) {
            $this->line("company {$company->id}: all birthdays hidden by settings");
            return;
        }

        // review (Play Store test) accounts: their family birthdays are
        // announced to the review account only, never to real members
        $reviewEmails = array_filter(array_map('trim', array_map('strtolower',
            explode(',', (string) env('REVIEW_ACCOUNT_EMAILS', '')))));
        $reviewUserIds = empty($reviewEmails) ? [] : DB::table('users')
            ->where('company_id', $company->id)
            ->whereIn(DB::raw('LOWER(email)'), $reviewEmails)
            ->pluck('id')->map(fn($id) => (int) $id)->all();
        $reviewPersonIds = [];
        if (!empty($reviewUserIds)) {
            $reviewFpIds = DB::table('users')->whereIn('id', $reviewUserIds)
                ->whereNotNull('family_person_id')->pluck('family_person_id');
            if ($reviewFpIds->isNotEmpty()) {
                $reviewFamilyIds = DB::connection('dynamic_connection')->table('family_person')
                    ->whereIn('id', $reviewFpIds)->pluck('family_id');
                $reviewPersonIds = DB::connection('dynamic_connection')->table('family_person')
                    ->whereIn('family_id', $reviewFamilyIds)
                    ->pluck('id')->map(fn($id) => (int) $id)->all();
            }
        }
        $persons = $persons->reject(fn($p) => in_array((int) $p->id, $reviewPersonIds))->values();

        if ($persons->isEmpty()) {
            $this->line("company {$company->id}: only review-account birthdays today - skipped");
            return;
        }

        // recipients: every app user in this company, minus review accounts
        $recipientIds = array_values(array_diff(
            DB::table('users')
                ->where('company_id', $company->id)
                ->where('is_deleted', 0)
                ->pluck('id')->map(fn($id) => (int) $id)->all(),
            $reviewUserIds
        ));

        if (empty($recipientIds)) {
            $this->line("company {$company->id}: no users - skipped");
            return;
        }

        // which users ARE birthday persons today (they get the personal wish instead)
        $birthdayUserMap = DB::table('users')
            ->where('company_id', $company->id)
            ->where('is_deleted', 0)
            ->whereIn('family_person_id', $persons->pluck('id')->all())
            ->pluck('family_person_id', 'id')   // user_id => family_person_id
            ->all();

        $names = $persons->map(fn($p) => trim($p->full_name ?: $p->first_name))->all();
        $count = count($names);
        if ($count === 1) {
            $title = '🎂 Birthday today';
            $body  = "Today is {$names[0]}'s birthday. Wish them!";
            $itemId = $persons->first()->id;
        } else {
            $shown = array_slice($names, 0, 2);
            $more  = $count - 2;
            $title = "🎂 {$count} birthdays today";
            $body  = implode(', ', $shown) . ($more > 0 ? " and {$more} more" : '');
            $itemId = null;
        }

        $service = new NotificationService($company->id, 0);

        // combined announcement to everyone who is NOT a birthday person today
        $combinedRecipients = array_values(array_diff($recipientIds, array_keys($birthdayUserMap)));
        if (!empty($combinedRecipients)) {
            $service->notifyUsers($combinedRecipients, 'birthday', $title, $body, 'birthday', $itemId);
            $this->info("company {$company->id}: {$title} -> " . count($combinedRecipients) . ' user(s)');
            Log::info("birthdays:send company {$company->id}: '{$title}' sent to " . count($combinedRecipients) . ' user(s)');
        }

        // personal wish to each birthday person with a login
        foreach ($birthdayUserMap as $userId => $personId) {
            $person = $persons->firstWhere('id', $personId);
            $firstName = trim(explode(' ', trim($person->full_name ?: $person->first_name))[0]);
            $service->notifyUser($userId, 'birthday',
                "🎉 Happy birthday, {$firstName}!",
                'Best wishes from Shree Sokhda Nagrik Mandal',
                'birthday', $personId);
            $this->info("company {$company->id}: personal wish -> user {$userId}");
            Log::info("birthdays:send company {$company->id}: personal birthday wish sent to user {$userId}");
        }
    }
}
