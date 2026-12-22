<?php

namespace App\Http\Controllers\v4_4_4\api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BlockController extends commonController
{
    public $userId, $companyId, $masterdbname, $rp;

    public function __construct(Request $request)
    {
        $this->companyId = $request->company_id;
        $this->userId = $request->user_id;

        $this->dbname($this->companyId);
        $this->masterdbname = DB::connection()->getDatabaseName();

        $user_rp = DB::connection('dynamic_connection')->table('user_permissions')
            ->where('user_id', $this->userId)->get();
        $permissions = json_decode($user_rp, true);
        if (empty($permissions)) {
            $this->customerrorresponse();
        }
        $this->rp = json_decode($permissions[0]['rp'], true);
    }

    /**
     * POST block/{user_id} — block another member of the company.
     * Admins cannot be blocked.
     */
    public function store(Request $request, $id)
    {
        $targetId = (int) $id;

        if ($targetId === (int) $this->userId) {
            return $this->successresponse(422, 'message', 'You cannot block yourself');
        }

        if (!$this->blocksTableReady()) {
            return $this->successresponse(500, 'message', 'Block feature not available for this company');
        }

        $target = DB::table('users')
            ->where('id', $targetId)
            ->where('is_deleted', 0)
            ->where('company_id', $this->companyId)
            ->first();
        if (!$target) {
            return $this->successresponse(404, 'message', 'User not found');
        }

        // admins (role 1 = Super Admin, 2 = Admin) cannot be blocked
        if (in_array((int) $target->role, [1, 2], true) || $targetId == 1) {
            return $this->successresponse(403, 'message', 'Admins cannot be blocked', null, null, 403);
        }

        DB::connection('dynamic_connection')->table('blocked_users')->insertOrIgnore([
            'user_id'         => $this->userId,
            'blocked_user_id' => $targetId,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $this->successresponse(200, 'message', 'User blocked');
    }

    /**
     * DELETE block/{user_id} — remove the block.
     */
    public function destroy(Request $request, $id)
    {
        if (!$this->blocksTableReady()) {
            return $this->successresponse(500, 'message', 'Block feature not available for this company');
        }

        $deleted = DB::connection('dynamic_connection')->table('blocked_users')
            ->where('user_id', $this->userId)
            ->where('blocked_user_id', (int) $id)
            ->delete();

        if (!$deleted) {
            return $this->successresponse(404, 'message', 'User is not blocked');
        }

        return $this->successresponse(200, 'message', 'User unblocked');
    }

    /**
     * GET blocked — users the logged-in member has blocked.
     */
    public function index(Request $request)
    {
        if (!$this->blocksTableReady()) {
            return $this->successresponse(200, 'blocked', []);
        }

        $rows = DB::connection('dynamic_connection')->table('blocked_users')
            ->join($this->masterdbname . '.users', 'users.id', '=', 'blocked_users.blocked_user_id')
            ->where('blocked_users.user_id', $this->userId)
            ->select(
                'users.id as user_id',
                'users.family_person_id',
                DB::raw("TRIM(CONCAT(COALESCE(users.firstname,''), ' ', COALESCE(users.lastname,''))) as name"),
                'users.img as photo',
                'blocked_users.created_at as blocked_at'
            )
            ->orderByDesc('blocked_users.created_at')
            ->get();

        return $this->successresponse(200, 'blocked', $rows);
    }

    private function blocksTableReady(): bool
    {
        try {
            return Schema::connection('dynamic_connection')->hasTable('blocked_users');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
