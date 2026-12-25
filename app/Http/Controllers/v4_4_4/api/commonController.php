<?php

namespace App\Http\Controllers\v4_4_4\api;

use Throwable;
use App\Models\User;
use App\Models\company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\Controller;

class commonController extends Controller
{
    public $companyVersion;

    /** @var array|null per-request cache for hiddenByBlockUserIds() */
    protected $hiddenBlockIds = null;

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

    /**
     * Tenant-only feature guard: when the resolved company DB has no such
     * table (e.g. requests sent with the master company's company_id),
     * answer cleanly instead of crashing on a missing table.
     */
    protected function requireTenantTable(string $table, string $feature): void
    {
        try {
            $ready = Schema::connection('dynamic_connection')->hasTable($table);
        } catch (\Throwable $e) {
            $ready = false;
        }
        if (!$ready) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 404,
                'message' => $feature . ' feature not available for this company',
            ]);
            die();
        }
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
     * App admin check: users.role 1 = Super Admin, 2 = Admin; members are
     * role 3. Read live from the master users table on every call.
     * (societymodule alldata is a see-all-data flag members also have -
     * it must NOT be used as an admin marker.)
     */
    protected function isAppAdmin(): bool
    {
        if ($this->userId == 1) {
            return true;
        }
        try {
            $role = DB::table('users')->where('id', $this->userId)->value('role');
            return in_array((int) $role, [1, 2], true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Content moderation rights: app admin or a live-flagged moderator
     * (can_moderate is read from the DB on every call).
     */
    protected function isModeratorOrAdmin(): bool
    {
        return $this->isAppAdmin() || $this->canModerate();
    }

    /**
     * True when the logged-in user's family person is an active karobari
     * member (kraobari_member.familyPersonId). Read live on every call.
     */
    protected function isKarobariMember(): bool
    {
        try {
            $fpId = DB::table('users')->where('id', $this->userId)->value('family_person_id');
            if (!$fpId) {
                return false;
            }
            return DB::connection('dynamic_connection')->table('kraobari_member')
                ->where('familyPersonId', $fpId)
                ->where('is_deleted', 0)
                ->exists();
        } catch (\Throwable $e) {
            Log::warning('isKarobariMember check failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Karobari meeting read access: karobari members, moderators, admins.
     */
    protected function canViewKarobariMeetings(): bool
    {
        return $this->isKarobariMember() || $this->isModeratorOrAdmin();
    }

    /**
     * Master user ids hidden from the current viewer by a block in either
     * direction (viewer blocked them, or they blocked the viewer).
     * Admins/moderators see everything so they can handle reports.
     */
    protected function hiddenByBlockUserIds(): array
    {
        if ($this->hiddenBlockIds !== null) {
            return $this->hiddenBlockIds;
        }
        $this->hiddenBlockIds = [];
        try {
            if ($this->isModeratorOrAdmin()) {
                return $this->hiddenBlockIds;
            }
            if (!Schema::connection('dynamic_connection')->hasTable('blocked_users')) {
                return $this->hiddenBlockIds;
            }
            $table = DB::connection('dynamic_connection')->table('blocked_users');
            $this->hiddenBlockIds = $table->where('blocked_users.user_id', $this->userId)
                ->pluck('blocked_user_id')
                ->merge(
                    DB::connection('dynamic_connection')->table('blocked_users')
                        ->where('blocked_user_id', $this->userId)
                        ->pluck('user_id')
                )
                ->unique()->values()->all();
        } catch (\Throwable $e) {
            $this->hiddenBlockIds = [];
        }
        // Review (Play Store test) accounts: real members must never see their
        // sample posts/events/jobs. Review accounts themselves see only their
        // own content, handled via restrictToOwnContentForReview().
        if (!$this->isReviewAccountUser()) {
            $this->hiddenBlockIds = array_values(array_unique(array_merge(
                $this->hiddenBlockIds,
                $this->reviewAccountUserIds()
            )));
        }
        return $this->hiddenBlockIds;
    }

    /** @var array|null cached master user ids of review accounts */
    private $reviewUserIds = null;
    private $isReviewAccount = null;

    /** Emails configured as review accounts (REVIEW_ACCOUNT_EMAILS, comma separated). */
    protected function reviewAccountEmails(): array
    {
        return array_filter(array_map('trim', array_map('strtolower',
            explode(',', (string) env('REVIEW_ACCOUNT_EMAILS', '')))));
    }

    /**
     * Master user ids belonging to review accounts: users flagged is_review
     * plus every user linked to a person inside a review family (other
     * sample members of the seeded family also see only sample data).
     */
    protected function reviewAccountUserIds(): array
    {
        if ($this->reviewUserIds !== null) {
            return $this->reviewUserIds;
        }
        try {
            $ids = \App\Support\ReviewAccount::flaggedUserIds();
            $personIds = $this->reviewFamilyPersonIds();
            if (!empty($personIds)) {
                $ids = array_merge($ids, User::whereIn('family_person_id', $personIds)
                    ->pluck('id')->map(fn($id) => (int) $id)->all());
            }
            $this->reviewUserIds = array_values(array_unique($ids));
        } catch (\Throwable $e) {
            $this->reviewUserIds = [];
        }
        return $this->reviewUserIds;
    }

    /** True when the logged-in user is itself a review account. */
    protected function isReviewAccountUser(): bool
    {
        if ($this->isReviewAccount !== null) {
            return $this->isReviewAccount;
        }
        if (!$this->userId) {
            return $this->isReviewAccount = false;
        }
        try {
            if (\App\Support\ReviewAccount::isFlagged($this->userId)) {
                return $this->isReviewAccount = true;
            }
            $personIds = $this->reviewFamilyPersonIds();
            $this->isReviewAccount = !empty($personIds) && User::where('id', $this->userId)
                ->whereIn('family_person_id', $personIds)->exists();
        } catch (\Throwable $e) {
            $this->isReviewAccount = false;
        }
        return $this->isReviewAccount;
    }

    /** family ids belonging to review accounts. */
    protected function reviewFamilyIds(): array
    {
        try {
            $personIds = User::where('is_review', 1)
                ->whereNotNull('family_person_id')
                ->pluck('family_person_id');
            if ($personIds->isEmpty()) {
                return [];
            }
            return DB::connection('dynamic_connection')->table('family_person')
                ->whereIn('id', $personIds)
                ->pluck('family_id')->map(fn($id) => (int) $id)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * family_person ids inside review-account families — used to keep the
     * sample family invisible to real members (and only the sample family
     * visible to the review account).
     */
    protected function reviewFamilyPersonIds(): array
    {
        $familyIds = $this->reviewFamilyIds();
        if (empty($familyIds)) {
            return [];
        }
        try {
            return DB::connection('dynamic_connection')->table('family_person')
                ->whereIn('family_id', $familyIds)
                ->where('is_deleted', 0)
                ->pluck('id')->map(fn($id) => (int) $id)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * family_person ids whose login still owes first-login setup.
     * Hidden from every member-facing list until setup is done —
     * only admins still see them.
     */
    protected function hiddenPendingPersonIds(): array
    {
        if ($this->isAppAdmin()) {
            return [];
        }
        try {
            return User::where('must_setup_login', 1)
                ->where('is_deleted', 0)
                ->whereNotNull('family_person_id')
                ->pluck('family_person_id')->map(fn($id) => (int) $id)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Direct-ID access gate: true when the requested content must be
     * hidden — review-owned content for normal members, or real content
     * for a review account. $createdBy is the master user id.
     */
    protected function reviewContentBlocked($createdBy): bool
    {
        $reviewIds = $this->reviewAccountUserIds();
        if (empty($reviewIds)) {
            return false;
        }
        if ($this->isReviewAccountUser()) {
            return !in_array((int) $createdBy, $reviewIds, true);
        }
        if ($this->isModeratorOrAdmin()) {
            return false;
        }
        return in_array((int) $createdBy, $reviewIds, true);
    }

    /** Same gate for rows keyed by family_person_id instead of user id. */
    protected function reviewPersonContentBlocked($familyPersonId): bool
    {
        $personIds = $this->reviewFamilyPersonIds();
        if (empty($personIds)) {
            return false;
        }
        if ($this->isReviewAccountUser()) {
            return !in_array((int) $familyPersonId, $personIds, true);
        }
        if ($this->isModeratorOrAdmin()) {
            return false;
        }
        return in_array((int) $familyPersonId, $personIds, true);
    }

    /**
     * Delete gate for posts/jobs/events/comments: allowed when the user
     * created the item, is an admin (module alldata or super admin),
     * or is a flagged moderator.
     */
    protected function canDeleteContent($createdBy, string $module): bool
    {
        $isOwner = $createdBy == $this->userId;
        // owner, or live role-based admin (societymodule alldata is NOT an
        // admin marker - members have it too), or live-flagged moderator
        return $isOwner || $this->isAppAdmin() || $this->canModerate();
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
