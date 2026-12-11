<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class FixSpaceFilenames extends Command
{
    protected $signature = 'uploads:fix-space-filenames {--dry : Show what would change without renaming}';

    protected $description = 'Rename uploaded files whose names contain spaces/special chars and update stored DB paths';

    /** table => columns that may hold upload paths (per company DB) */
    private $companyColumns = [
        'posts'           => ['images', 'videos'],
        'jobs'            => ['image'],
        'events'          => ['image'],
        'policies'        => ['pdf_file'],
        'applications'    => ['documents'],
        'biodata'         => ['pdfPath'],
        'tbllead'         => ['attachment'],
        'tblleadhistory'  => ['attachment'],
    ];

    public function handle()
    {
        $dry = (bool) $this->option('dry');
        $root = public_path('uploads');

        if (!is_dir($root)) {
            $this->warn("{$root} not found");
            return 0;
        }

        // 1. find files with unsafe names and rename them on disk
        $renames = []; // old path relative to public/ => new path relative to public/
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $base = $file->getFilename();
            $safe = $this->safeName($base);
            if ($base === $safe) {
                continue;
            }

            $dir = $file->getPath();
            $newPath = $dir . DIRECTORY_SEPARATOR . $safe;
            $n = 1;
            while (file_exists($newPath)) {
                $newPath = $dir . DIRECTORY_SEPARATOR
                    . pathinfo($safe, PATHINFO_FILENAME) . '_' . $n++
                    . '.' . pathinfo($safe, PATHINFO_EXTENSION);
            }

            $oldRel = 'uploads/' . ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
            $newRel = 'uploads/' . ltrim(str_replace('\\', '/', substr($newPath, strlen($root))), '/');

            if ($dry) {
                $this->line("DRY rename: {$oldRel}  ->  {$newRel}");
            } elseif (rename($file->getPathname(), $newPath)) {
                $this->line("renamed: {$oldRel}  ->  {$newRel}");
            } else {
                $this->warn("rename failed: {$oldRel}");
                continue;
            }

            $renames[$oldRel] = $newRel;
        }

        if (empty($renames)) {
            $this->info('No unsafe file names found.');
            return 0;
        }

        // 2. update stored paths — master users.img + company DB tables
        if ($dry) {
            $this->line('DRY: would update ' . count($renames) . ' path(s) in master users.img and company tables');
            return 0;
        }

        $this->updateColumns('default', ['users' => ['img']], $renames);

        $companies = DB::table('company')->where('is_deleted', 0)->where('is_active', 1)->get();
        foreach ($companies as $company) {
            if ($company->id == 1) {
                continue;
            }
            try {
                config(['database.connections.dynamic_connection.database' => $company->dbname]);
                DB::purge('dynamic_connection');
                DB::reconnect('dynamic_connection');
                $this->updateColumns('dynamic_connection', $this->companyColumns, $renames, $company->id);
            } catch (\Throwable $e) {
                $this->warn("company {$company->id}: " . $e->getMessage());
            }
        }

        $this->info('Done.');
        return 0;
    }

    /**
     * Replace old path substrings inside the given text/JSON columns.
     * Matches paths both with and without the "uploads/" prefix, and
     * JSON-escaped (uploads\/x\/y) forms.
     */
    private function updateColumns(string $connection, array $tableColumns, array $renames, $companyId = null)
    {
        foreach ($tableColumns as $table => $columns) {
            if (!Schema::connection($connection === 'default' ? config('database.default') : $connection)->hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (!Schema::connection($connection === 'default' ? config('database.default') : $connection)->hasColumn($table, $column)) {
                    continue;
                }

                foreach ($renames as $old => $new) {
                    $oldVariants = [$old, preg_replace('#^uploads/#', '', $old)];
                    $newVariants = [$new, preg_replace('#^uploads/#', '', $new)];

                    $query = ($connection === 'default' ? DB::table($table) : DB::connection($connection)->table($table));
                    $rows = $query->whereNotNull($column)
                        ->where($column, 'like', '%' . basename($old) . '%')
                        ->select('id', $column)
                        ->get();

                    foreach ($rows as $row) {
                        $value = $row->$column;
                        $updated = $value;
                        foreach ($oldVariants as $i => $oldV) {
                            $newV = $newVariants[$i];
                            $updated = str_replace($oldV, $newV, $updated);
                            $updated = str_replace(
                                str_replace('/', '\\/', $oldV),
                                str_replace('/', '\\/', $newV),
                                $updated
                            );
                        }
                        if ($updated !== $value) {
                            ($connection === 'default' ? DB::table($table) : DB::connection($connection)->table($table))
                                ->where('id', $row->id)
                                ->update([$column => $updated]);
                            $this->line(($companyId ? "company {$companyId}" : 'master')
                                . " {$table}.{$column}#{$row->id}: path updated");
                        }
                    }
                }
            }
        }
    }

    private function safeName(string $base): string
    {
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($base, PATHINFO_FILENAME));
        $name = trim($name, '._-');
        if ($name === '') {
            $name = 'file';
        }
        return $name . ($ext !== '' ? '.' . $ext : '');
    }
}
