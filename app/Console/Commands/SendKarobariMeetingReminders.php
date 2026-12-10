<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use App\Services\NotificationService;

class SendKarobariMeetingReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'karobari-meetings:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send 24h and 4h reminder notifications for upcoming karobari meetings';

    protected $tz = 'Asia/Kolkata';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $companies = DB::table('company')
            ->where('is_deleted', 0)
            ->where('is_active', 1)
            ->get();

        foreach ($companies as $company) {
            if ($company->id == 1) {
                continue; // platform company has no tenant tables
            }

            try {
                $this->processCompany($company);
            } catch (\Throwable $e) {
                Log::warning("karobari-meetings:send-reminders failed for company {$company->id}: " . $e->getMessage());
                $this->warn("company {$company->id}: " . $e->getMessage());
            }
        }

        $this->info('Done.');
        return 0;
    }

    protected function processCompany($company)
    {
        config(['database.connections.dynamic_connection.database' => $company->dbname]);
        DB::purge('dynamic_connection');
        DB::reconnect('dynamic_connection');

        if (!Schema::connection('dynamic_connection')->hasTable('karobari_meetings')) {
            $this->line("company {$company->id}: karobari_meetings table missing - skipped");
            return;
        }

        if (!Schema::connection('dynamic_connection')->hasColumn('karobari_meetings', 'reminder_24h_sent_at')) {
            $this->line("company {$company->id}: reminder columns missing - run the migration first");
            return;
        }

        $now = Carbon::now($this->tz);

        $meetings = DB::connection('dynamic_connection')->table('karobari_meetings')
            ->where('is_deleted', 0)
            ->where('is_active', 1)
            ->where(function ($q) {
                $q->whereNull('reminder_24h_sent_at')
                  ->orWhereNull('reminder_4h_sent_at');
            })
            ->get();

        $this->line("company {$company->id}: {$meetings->count()} pending meeting(s), now = {$now->toDateTimeString()} {$this->tz}");

        foreach ($meetings as $meeting) {
            if (empty($meeting->meeting_date) || empty($meeting->meeting_time_from)) {
                continue;
            }

            try {
                $startAt = Carbon::parse($meeting->meeting_date . ' ' . $meeting->meeting_time_from, $this->tz);
            } catch (\Throwable $e) {
                $this->line("  meeting {$meeting->id}: unparsable date/time - skipped");
                continue;
            }

            $this->line("  meeting {$meeting->id} '{$meeting->meeting_name}' starts {$startAt->toDateTimeString()} (24h sent: " . ($meeting->reminder_24h_sent_at ?? 'no') . ", 4h sent: " . ($meeting->reminder_4h_sent_at ?? 'no') . ")");

            // no reminders once the meeting has started (or already passed)
            if ($now->gte($startAt)) {
                $this->line("    already started - no reminders");
                continue;
            }

            $createdAt = $meeting->created_at ? Carbon::parse($meeting->created_at, $this->tz) : null;
            $service = new NotificationService($company->id, 0);

            // ── 24h reminder ─────────────────────────────────────────────
            if (is_null($meeting->reminder_24h_sent_at)
                && $now->gte($startAt->copy()->subHours(24))
                // meeting created less than 24h before start → skip this reminder
                && ($createdAt === null || $createdAt->lte($startAt->copy()->subHours(24)))) {
                $this->sendReminder($company, $service, $meeting, 'Karobari meeting tomorrow', 'reminder_24h_sent_at', $now);
            }

            // ── 4h reminder ──────────────────────────────────────────────
            if (is_null($meeting->reminder_4h_sent_at)
                && $now->gte($startAt->copy()->subHours(4))
                // meeting created less than 4h before start → skip this reminder
                && ($createdAt === null || $createdAt->lte($startAt->copy()->subHours(4)))) {
                $this->sendReminder($company, $service, $meeting, 'Karobari meeting in 4 hours', 'reminder_4h_sent_at', $now);
            }
        }
    }

    protected function sendReminder($company, NotificationService $service, $meeting, $title, $flagColumn, $now)
    {
        $place = implode(', ', array_filter([
            trim((string) $meeting->building_name),
            trim((string) $meeting->landmark),
            trim((string) $meeting->area),
        ]));
        $body = $meeting->meeting_name . ' at ' . $meeting->meeting_time_from . ' · ' . ($place !== '' ? $place : 'Not set');

        // mark first so a send failure can never double-send on the next run
        DB::connection('dynamic_connection')->table('karobari_meetings')
            ->where('id', $meeting->id)
            ->update([$flagColumn => $now->toDateTimeString()]);

        $this->info("    sent '{$title}' for meeting {$meeting->id} ({$flagColumn} marked)");

        try {
            $service->notifyKarobariMembersAndAdmins('karobari_meeting', $title, $body, 'karobari_meeting', $meeting->id);
        } catch (\Throwable $e) {
            Log::warning("Reminder {$flagColumn} push failed for meeting {$meeting->id} (company {$company->id}): " . $e->getMessage());
        }
    }
}
