<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SeedReviewAccount extends Command
{
    protected $signature = 'sokhda:seed-review-data
                            {--company= : Company id (required)}
                            {--email=sokhda.review@businessjoy.in : Review account email}
                            {--password= : Review account password (default: REVIEW_ACCOUNT_PASSWORD env or Sokhda@12345)}';

    protected $description = 'Create the Google-review test member with a sample family, post, event, job and biodata (idempotent)';

    public function handle()
    {
        $companyId = $this->option('company');
        if (!$companyId) {
            $this->error('--company=<id> is required');
            return 1;
        }

        $company = DB::table('company')->where('id', $companyId)->first();
        if (!$company) {
            $this->error("company {$companyId} not found");
            return 1;
        }

        config(['database.connections.dynamic_connection.database' => $company->dbname]);
        DB::purge('dynamic_connection');
        DB::reconnect('dynamic_connection');

        foreach (['families', 'family_person', 'members', 'posts', 'events', 'jobs', 'biodata'] as $table) {
            if (!Schema::connection('dynamic_connection')->hasTable($table)) {
                $this->error("company {$companyId}: {$table} table missing - skipped");
                return 1;
            }
        }

        $email = strtolower(trim($this->option('email')));
        $password = $this->option('password') ?: env('REVIEW_ACCOUNT_PASSWORD', 'Sokhda@12345');
        $tenant = DB::connection('dynamic_connection');

        // Locate the review user by flag first — its email may have been
        // changed by a reviewer, so email alone is not reliable.
        $user = User::where('is_review', 1)->where('company_id', $company->id)->first()
            ?? User::where('email', $email)->where('is_deleted', 0)->first();

        // ── Family person (head) ─────────────────────────────────────────
        $person = null;
        if ($user && $user->family_person_id) {
            $person = $tenant->table('family_person')->where('id', $user->family_person_id)->first();
        }
        $person = $person
            ?: $tenant->table('family_person')->where('email', $email)->first()
            ?: $tenant->table('family_person')->where('member_id', 'SNM_REVIEW')->first();

        // The user may exist but miss the flag/email match because its
        // email was changed - recover it through the sample person.
        if (!$user && $person) {
            $user = User::where('family_person_id', $person->id)
                ->where('company_id', $company->id)->first();
        }

        if ($person && $person->is_deleted) {
            $tenant->table('family_person')->where('id', $person->id)->update(['is_deleted' => 0]);
            $tenant->table('families')->where('id', $person->family_id)->update(['is_deleted' => 0]);
            $tenant->table('members')->where('family_person_id', $person->id)->update(['is_deleted' => 0]);
            $person = $tenant->table('family_person')->find($person->id);
            $this->line("restored deleted family/person {$person->id}");
        }

        if ($person) {
            // keep the sample identity intact: original email + family linkage
            if (strtolower((string) $person->email) !== $email) {
                $tenant->table('family_person')->where('id', $person->id)->update(['email' => $email]);
                $this->line("person {$person->id}: email restored to {$email}");
            }
            $family = $tenant->table('families')->where('id', $person->family_id)->first();
            if ($family) {
                $ids = json_decode($family->familyPersonIds ?? '[]', true) ?: [];
                if (!in_array((string) $person->id, $ids, true) || (string) $family->mainFamilyPersonId !== (string) $person->id) {
                    $ids[] = (string) $person->id;
                    $tenant->table('families')->where('id', $family->id)->update([
                        'familyPersonIds' => json_encode(array_values(array_unique($ids))),
                        'mainFamilyPersonId' => $person->id,
                    ]);
                    $this->line("family {$family->id}: person linkage restored");
                }
            }
        }

        if ($person) {
            $this->line("person already exists (id {$person->id}) - reusing");
        } else {
            $familyId = $tenant->table('families')->insertGetId([
                'mainFamilyMemberFullName' => 'Review Kumar Patel',
                'created_by' => $user->id ?? 1,
            ]);

            $personId = $tenant->table('family_person')->insertGetId([
                'family_id' => $familyId,
                'main_family_member' => 1,
                'relationship_id' => 0,
                'first_name' => 'Review',
                'last_name' => 'Kumar',
                'surname' => 'Patel',
                'full_name' => 'Review Kumar Patel',
                'email' => $email,
                'mobile' => '9999999999',
                'gender' => 'male',
                'dob' => '1990-01-15',
                'age' => 36,
                'marital_status' => 'married',
                'blood_type' => 'B+',
                'work_type' => 'business',
                'member_id' => 'SNM_REVIEW',
                'created_by' => $user->id ?? 1,
            ]);
            $person = $tenant->table('family_person')->find($personId);

            $tenant->table('families')->where('id', $familyId)->update([
                'familyPersonIds' => json_encode([(string) $personId]),
                'mainFamilyPersonId' => $personId,
            ]);

            $tenant->table('members')->insert([
                'family_id' => $familyId,
                'family_person_id' => $personId,
                'lifetime_member_no' => 'LM-REVIEW-1',
                'receipt_number' => 'RC-REVIEW-1',
                'status' => 1,
                'created_by' => $user->id ?? 1,
            ]);

            $this->line("created family {$familyId}, person {$personId}, member row");
        }

        // ── User (member login, role 3) ──────────────────────────────────
        if ($user) {
            $user->update([
                'email' => $email,
                'password' => Hash::make($password),
                'family_person_id' => $user->family_person_id ?: $person->id,
                'user_login' => 1,
                'is_active' => 1,
                'is_deleted' => 0,
                'is_review' => 1,
                'api_token' => Str::random(60),
                'super_api_token' => null,
                'pass_token' => Str::random(40),
            ]);
            $this->line("user already exists (id {$user->id}) - email restored, password reset, sessions cleared");
        } else {
            $user = User::create([
                'firstname' => 'Review',
                'lastname' => 'Kumar',
                'role' => 3,
                'email' => $email,
                'password' => Hash::make($password),
                'contact_no' => '9999999999',
                'company_id' => $company->id,
                'family_person_id' => $person->id,
                'api_token' => Str::random(60),
                'pass_token' => Str::random(40),
                'user_login' => 1,
                'is_active' => 1,
                'is_review' => 1,
                'role_permissions' => 1,
                'created_by' => 1,
            ]);
            $this->line("created user {$user->id}");
        }

        // ── Tenant permissions row (member role) ─────────────────────────
        $rpTemplate = DB::table('user_role_permissions')->where('id', 1)->value('role_permissions');
        if ($rpTemplate) {
            $tenant->table('user_permissions')->updateOrInsert(
                ['user_id' => $user->id],
                ['rp' => $rpTemplate, 'created_by' => 1]
            );
            $this->line('user_permissions row synced (member role)');
        } else {
            $this->warn('userrolepermission id 1 not found - user_permissions not set');
        }

        // ── Sample content (only when the account has none) ──────────────
        $seeded = [];

        if (!$tenant->table('posts')->where('familyPersonId', $person->id)->where('is_deleted', 0)->exists()) {
            $tenant->table('posts')->insert([
                'familyPersonId' => $person->id,
                'title' => 'Welcome to Sokhda Nagrik Mandal',
                'text' => 'Sample post for app review. The mandal shares community updates, events and announcements here.',
                'created_by' => $user->id,
            ]);
            $seeded[] = 'post';
        }

        if (!$tenant->table('events')->where('familyPersonId', $person->id)->where('is_deleted', 0)->exists()) {
            $tenant->table('events')->insert([
                'familyPersonId' => $person->id,
                'title' => 'Annual Mandal Gathering',
                'description' => 'Sample event for app review. Annual gathering of all Sokhda members.',
                'event_date_from' => now()->addDays(30)->toDateString(),
                'event_date_to' => now()->addDays(30)->toDateString(),
                'event_time_from' => '10:00',
                'event_time_to' => '14:00',
                'event_status' => 'upcoming',
                'event_type' => 'yearly',
                'building_name' => 'Mandal Hall',
                'area' => 'Sokhda',
                'created_by' => $user->id,
            ]);
            $seeded[] = 'event';
        }

        if (!$tenant->table('jobs')->where('familyPersonId', $person->id)->where('is_deleted', 0)->exists()) {
            $tenant->table('jobs')->insert([
                'familyPersonId' => $person->id,
                'title' => 'Accountant Required',
                'description' => 'Sample job for app review. Local business looking for an experienced accountant.',
                'type' => 'looking',
                'company_name' => 'Sample Trading Co',
                'company_area' => 'Sokhda',
                'created_by' => $user->id,
            ]);
            $seeded[] = 'job';
        }

        if (!$tenant->table('biodata')->where('familyPersonId', $person->id)->where('is_deleted', 0)->exists()) {
            $tenant->table('biodata')->insert([
                'familyPersonId' => $person->id,
                'description' => 'Sample biodata for app review. Bride/groom details are managed by the mandal.',
                'created_by' => $user->id,
            ]);
            $seeded[] = 'biodata';
        }

        $this->info('Review account ready:');
        $this->line("  email:    {$email}");
        $this->line("  password: {$password}");
        $this->line("  user_id:  {$user->id}  family_person_id: {$person->id}");
        $this->line($seeded ? '  seeded: ' . implode(', ', $seeded) : '  sample content already present');

        $this->warn("Add this email to API_MULTI_DEVICE_EMAILS in .env so all of Google's phones share the same token:");
        $this->warn("  API_MULTI_DEVICE_EMAILS={$email}");

        return 0;
    }
}
