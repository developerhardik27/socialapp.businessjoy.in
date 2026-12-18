<?php

namespace App\Http\Controllers\v4_4_4\api;

use Throwable;
use App\Models\company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;

class commonController extends Controller
{
    public $companyVersion;

    public function dbname($id = null)
    {
        if ($id == null) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 500,
                'message' => 'Database Not Found'
            ]);
            die();
        }
        $dbname = company::find($id);

        $this->companyVersion = 'v4_4_4';
        config(['database.connections.dynamic_connection.database' => $dbname->dbname]);

        // Establish connection to the dynamic database
        DB::purge('dynamic_connection');
        DB::reconnect('dynamic_connection');

        return true;
    }

    public function customerrorresponse()
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 403,
            'message' => 'Forbidden!'
        ]);
        die();
    }

    public function getmodel($model)
    {
        if (session_status() !== PHP_SESSION_ACTIVE)
            session_start();
        if (isset($_SESSION['folder_name'])) {
            $version = $_SESSION['folder_name'];
            return 'App\\Models\\' . $version . "\\" . $model;
        } else {
            return 'App\\Models\\v4_4_4\\' . $model;
        }
    }
 
    public function returnresponse()
    {
        return response()->json(['error' => 'Unauthorized'], 401);
    }

    public function successresponse($status, $statuskey, $message, $extrakey = null, $extrakeyvalue = null, $code = 200)
    {

        $response = [
            'status' => $status,
            $statuskey => $message
        ];
        if (isset($extrakey) && isset($extrakeyvalue)) {
            $response[$extrakey] = $extrakeyvalue;
        }

        return response()->json($response, $code);
    }

    public function errorresponse($status, $errorsdata, $code = 422)
    {
        if ($status == 422) {
            $response = [
                'status' => $status,
                'errors' => $errorsdata
            ];
            return response()->json($response, $code);
        }
        

        $response = [
            'status' => $status,
            "message" => $errorsdata
        ];

        return response()->json($response, 200);
    }


    /**
     * Build a unique, filesystem/URL-safe upload filename.
     * Spaces and special characters never make it into the name — output is
     * like "1733912345_ab12cd.jpg" or "Amit_1733912345_ab12cd.jpg" when a
     * prefix is given. The original extension is preserved.
     */
    public static function safeFileName($file, string $prefix = ''): string
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === '') {
            $ext = strtolower(pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION));
        }
        $ext = preg_replace('/[^a-z0-9]/', '', $ext);

        $prefix = self::safeFilePart($prefix);

        return ($prefix !== '' ? $prefix . '_' : '')
            . time() . '_' . substr(uniqid(), -6)
            . ($ext !== '' ? '.' . $ext : '');
    }

    /**
     * Strip anything that is unsafe in a file name fragment (spaces,
     * unicode, symbols) down to [A-Za-z0-9._-].
     */
    public static function safeFilePart(?string $part): string
    {
        $part = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $part);
        return trim((string) $part, '._-');
    }

    /**
     * True when the logged-in user is flagged can_moderate on the master
     * users table (trusted members who may delete others' content).
     * Reads the live DB row on every call — turning the flag off revokes
     * delete access immediately, no re-login needed.
     * Returns false when the column does not exist yet.
     */
    protected function canModerate(): bool
    {
        try {
            $flag = (bool) DB::table('users')
                ->where('id', $this->userId)
                ->value('can_moderate');
            Log::debug('canModerate check', [
                'user_id' => $this->userId,
                'can_moderate' => $flag,
                'db' => DB::connection()->getDatabaseName(),
            ]);
            return $flag;
        } catch (\Throwable $e) {
            Log::warning('canModerate check failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete gate for posts/jobs/events/comments: allowed when the user
     * created the item, is an admin (module alldata or super admin),
     * or is a flagged moderator.
     */
    protected function canDeleteContent($createdBy, string $module): bool
    {
        $isOwner = $createdBy == $this->userId;
        $isAdmin = ($this->rp['societymodule'][$module]['alldata'] ?? 0) == 1 || $this->userId == 1;

        return $isOwner || $isAdmin || $this->canModerate();
    }

    protected function executeTransaction(callable $callback)
    {
        $defaultDb = DB::connection();
        $dynamicDb = DB::connection('dynamic_connection');

        try {
            $defaultDb->beginTransaction();
            $dynamicDb->beginTransaction();

            $result = $callback();

            // Commit in reverse order
            $dynamicDb->commit();
            $defaultDb->commit();

            return $result;
        } catch (Throwable $e) {

            // Rollback only if active
            if ($dynamicDb->transactionLevel() > 0) {
                $dynamicDb->rollBack();
            }

            if ($defaultDb->transactionLevel() > 0) {
                $defaultDb->rollBack();
            }

            Log::error('Transaction Rolled Back', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            throw $e; // always rethrow
        }
    }
}
