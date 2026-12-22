<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FixMemberSocialPermissions extends Command
{
    protected $signature = 'members:fix-social-permissions {--company= : Fix a single company id only}';

    protected $description = 'Restore member comment/like/share permissions removed or left empty by a version update';

    // submodule -> parent module whose permissions it mirrors
    protected $map = [
        'post'  => ['postcomment', 'postlike', 'postshare'],
        'job'   => ['jobcomment', 'joblike', 'jobshare'],
        'event' => ['eventcomment', 'eventlike', 'eventshare'],
    ];

    public function handle()
    {
        $companies = DB::table('company')
            ->where('is_deleted', 0)
            ->where('is_active', 1)
            ->when($this->option('company'), function ($q, $id) {
                $q->where('id', $id);
            })
            ->get();

        foreach ($companies as $company) {
            if ($company->id == 1) {
                continue;
            }

            try {
                $this->processCompany($company);
            } catch (\Throwable $e) {
                $this->warn("company {$company->id} ({$company->dbname}): " . $e->getMessage());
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

        if (!Schema::connection('dynamic_connection')->hasTable('user_permissions')) {
            $this->line("company {$company->id}: no user_permissions table - skipped");
            return;
        }

        $rows = DB::connection('dynamic_connection')->table('user_permissions')->get();
        $fixed = 0;

        foreach ($rows as $row) {
            $rp = json_decode($row->rp, true);
            if (!is_array($rp) || !isset($rp['societymodule'])) {
                continue;
            }

            $changed = false;
            foreach ($this->map as $parent => $subs) {
                $parentPerms = $rp['societymodule'][$parent] ?? null;
                // parent feature off for this user -> leave submodules alone
                if (!is_array($parentPerms) || (string) ($parentPerms['view'] ?? '0') !== '1') {
                    continue;
                }
                foreach ($subs as $sub) {
                    $cur = $rp['societymodule'][$sub] ?? null;
                    $hasAny = is_array($cur) && count(array_filter($cur, function ($v) {
                        return (string) $v === '1';
                    })) > 0;
                    if (!$hasAny) {
                        $rp['societymodule'][$sub] = $parentPerms;
                        $changed = true;
                    }
                }
            }

            if ($changed) {
                DB::connection('dynamic_connection')->table('user_permissions')
                    ->where('user_id', $row->user_id)
                    ->update(['rp' => json_encode($rp)]);
                $fixed++;
            }
        }

        $this->info("company {$company->id} ({$company->dbname}): {$fixed} permission rows fixed");
    }
}
