<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * One-time import of family heads from a CSV after the app is live.
 *
 * Columns (header row): first_name, father_name, grandfather_name,
 * surname, mobile, receipt_number
 *
 * Login created per head:   email = <mobile>@gmail.com, password = <mobile>
 * Those accounts get must_setup_login = 1 and must finish the first-login
 * setup before they appear in member lists.
 * Rows with a missing or already-used mobile are skipped and listed.
 */
class ImportFamilyHeads extends Command
{
    protected $signature = 'sokhda:import-heads
                            {--company= : Company id (required)}
                            {--file= : CSV file path (required)}
                            {--dry-run : Report only, write nothing}';

    protected $description = 'Import family heads from CSV: families + logins (mobile@gmail.com / mobile) with must_setup_login';

    public function handle()
    {
        $companyId = $this->option('company');
        $file = $this->option('file');
        if (!$companyId || !$file) {
            $this->error('--company=<id> and --file=<path> are required');
            return 1;
        }
        if (!is_readable($file)) {
            $this->error("cannot read {$file}");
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
        $tenant = DB::connection('dynamic_connection');
        $dry = (bool) $this->option('dry-run');

        $rows = array_map('str_getcsv', file($file));
        $header = array_map(fn($h) => strtolower(trim($h)), array_shift($rows) ?: []);

        $col = fn($name) => array_search($name, $header, true);
        foreach (['first_name', 'surname', 'mobile', 'receipt_number'] as $needed) {
            if ($col($needed) === false) {
                $this->error("missing column: {$needed}");
                return 1;
            }
        }

        $seen = [];
        $created = 0;
        $skipped = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2; // +1 header, +1 for 1-based
            $get = function ($name) use ($row, $col) {
                $idx = $col($name);
                return $idx === false ? '' : trim((string) ($row[$idx] ?? ''));
            };

            $first = $get('first_name');
            $father = $get('father_name');
            $grandfather = $get('grandfather_name');
            $surname = $get('surname');
            $mobile = preg_replace('/\D/', '', $get('mobile'));
            $receipt = $get('receipt_number');

            if ($first === '' || $surname === '') {
                $skipped[] = "line {$line}: missing name - skipped";
                continue;
            }
            if ($mobile === '' || strlen($mobile) < 10) {
                $skipped[] = "line {$line} ({$first} {$surname}): missing/short mobile - skipped";
                continue;
            }
            $mobile = substr($mobile, -10);
            if (isset($seen[$mobile])) {
                $skipped[] = "line {$line} ({$first} {$surname}): mobile {$mobile} repeated in file - skipped";
                continue;
            }
            $seen[$mobile] = true;

            $exists = $tenant->table('family_person')->where('mobile', $mobile)->where('is_deleted', 0)->exists()
                || User::where('contact_no', $mobile)->where('is_deleted', 0)->exists();
            if ($exists) {
                $skipped[] = "line {$line} ({$first} {$surname}): mobile {$mobile} already used - skipped";
                continue;
            }

            $email = $mobile . '@gmail.com';
            if (User::where('email', $email)->exists() || $tenant->table('family_person')->where('email', $email)->exists()) {
                $skipped[] = "line {$line} ({$first} {$surname}): {$email} already used - skipped";
                continue;
            }

            if ($dry) {
                $created++;
                continue;
            }

            $tenant->beginTransaction();
            DB::beginTransaction();
            try {
                $fullName = implode(' ', array_filter([$first, $father, $grandfather, $surname]));

                $familyId = $tenant->table('families')->insertGetId([
                    'mainFamilyMemberFullName' => $fullName,
                    'created_by' => 1,
                ]);

                $personId = $tenant->table('family_person')->insertGetId([
                    'family_id' => $familyId,
                    'main_family_member' => 1,
                    'relationship_id' => 0,
                    'first_name' => $first,
                    'last_name' => $father ?: null,
                    'grandfather_name' => $grandfather ?: null,
                    'surname' => $surname,
                    'full_name' => $fullName,
                    'email' => $email,
                    'mobile' => $mobile,
                    'created_by' => 1,
                ]);

                $tenant->table('families')->where('id', $familyId)->update([
                    'familyPersonIds' => json_encode([(string) $personId]),
                    'mainFamilyPersonId' => $personId,
                ]);

                $tenant->table('members')->insert([
                    'family_id' => $familyId,
                    'family_person_id' => $personId,
                    'receipt_number' => $receipt ?: null,
                    'status' => $receipt !== '' ? 1 : 0,
                    'created_by' => 1,
                ]);

                $user = User::create([
                    'firstname' => $first,
                    'lastname' => $father ?: $surname,
                    'role' => 3,
                    'email' => $email,
                    'password' => Hash::make($mobile),
                    'contact_no' => $mobile,
                    'company_id' => $company->id,
                    'family_person_id' => $personId,
                    'role_permissions' => 2,
                    'pass_token' => Str::random(40),
                    'must_setup_login' => 1,
                    'is_active' => 1,
                    'user_login' => 0,
                    'created_by' => 1,
                ]);

                $rp = DB::table('user_role_permissions')->where('id', 2)->value('role_permissions');
                if ($rp) {
                    $tenant->table('user_permissions')->updateOrInsert(
                        ['user_id' => $user->id],
                        ['rp' => $rp, 'created_by' => 1]
                    );
                }

                DB::commit();
                $tenant->commit();
                $created++;
            } catch (\Throwable $e) {
                $tenant->rollBack();
                DB::rollBack();
                $skipped[] = "line {$line} ({$first} {$surname}): failed - {$e->getMessage()}";
            }
        }

        $this->info(($dry ? '[DRY-RUN] ' : '') . "imported: {$created}");
        foreach ($skipped as $s) {
            $this->warn($s);
        }
        $this->line('skipped: ' . count($skipped));
        return 0;
    }
}
