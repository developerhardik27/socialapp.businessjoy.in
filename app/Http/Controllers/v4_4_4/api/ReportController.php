<?php

namespace App\Http\Controllers\v4_4_4\api;

use App\Models\company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class ReportController extends commonController
{
    public $userId, $companyId, $masterdbname, $rp;

    private const TYPE_TABLES = [
        'post'  => 'posts',
        'job'   => 'jobs',
        'event' => 'events',
    ];

    private const COMMENT_TABLES = [
        'post'  => 'post_comment',
        'job'   => 'job_comment',
        'event' => 'event_comment',
    ];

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
     * POST report — flag a post, job, event or comment for review.
     * One report per user per item.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type'        => 'required|in:post,job,event,comment',
            'item_id'     => 'required|integer',
            'reason'      => 'required|string|max:255',
            'details'     => 'nullable|string',
            'parent_type' => 'nullable|in:post,job,event',
        ]);

        if ($validator->fails()) {
            return $this->successresponse(422, 'message', $validator->errors()->first());
        }

        if (!$this->reportsTableReady()) {
            return $this->successresponse(500, 'message', 'Report feature not available for this company');
        }

        $type = $request->type;
        $itemId = (int) $request->item_id;
        $parentType = null;
        $parentId = null;

        if ($type === 'comment') {
            if (!in_array($request->parent_type, ['post', 'job', 'event'])) {
                return $this->successresponse(422, 'message', 'parent_type is required for comments (post, job or event)');
            }
            $parentType = $request->parent_type;
            $comment = DB::connection('dynamic_connection')
                ->table(self::COMMENT_TABLES[$parentType])
                ->where('id', $itemId)->where('is_deleted', 0)->first();
            if (!$comment) {
                return $this->successresponse(404, 'message', 'Comment not found');
            }
            $parentId = $comment->{$parentType . '_id'};
        } else {
            $item = DB::connection('dynamic_connection')
                ->table(self::TYPE_TABLES[$type])
                ->where('id', $itemId)->where('is_deleted', 0)->first();
            if (!$item) {
                return $this->successresponse(404, 'message', ucfirst($type) . ' not found');
            }
        }

        $already = DB::connection('dynamic_connection')->table('reports')
            ->where('reporter_user_id', $this->userId)
            ->where('type', $type)->where('item_id', $itemId)
            ->exists();
        if ($already) {
            return $this->successresponse(409, 'message', 'You have already reported this ' . $type);
        }

        $reportId = DB::connection('dynamic_connection')->table('reports')->insertGetId([
            'reporter_user_id' => $this->userId,
            'type'             => $type,
            'item_id'          => $itemId,
            'parent_type'      => $parentType,
            'parent_id'        => $parentId,
            'reason'           => $request->reason,
            'details'          => $request->details,
            'status'           => 'pending',
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        // reporter identity stays out of the notification text
        try {
            (new \App\Services\NotificationService($this->companyId, $this->userId))
                ->notifyAdminsAndModerators('report', 'New content report',
                    'A ' . $type . ' was reported: ' . $request->reason, 'report', $reportId);
        } catch (\Throwable $e) {
            Log::warning('Notification failed: ' . $e->getMessage());
        }

        return $this->successresponse(200, 'message', 'Report submitted', 'report_id', $reportId);
    }

    /**
     * GET reports?status=pending — admins and moderators only.
     * One row per reported item; the reporter is never exposed.
     */
    public function index(Request $request)
    {
        if (!$this->isModeratorOrAdmin()) {
            return $this->successresponse(403, 'message', 'You are Unauthorized', null, null, 403);
        }

        if (!$this->reportsTableReady()) {
            return $this->successresponse(200, 'reports', []);
        }

        $query = DB::connection('dynamic_connection')->table('reports')
            ->orderByDesc('created_at');
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $grouped = $query->get()->groupBy(function ($r) {
            return $r->type . ':' . $r->item_id;
        });

        $rows = [];
        foreach ($grouped as $items) {
            $first = $items->first();
            $meta = $this->reportItemMeta($first->type, $first->item_id, $first->parent_type);
            $rows[] = [
                'type'             => $first->type,
                'item_id'          => $first->item_id,
                'parent_type'      => $first->parent_type,
                'parent_id'        => $first->parent_id,
                'text'             => $meta['text'],
                'author'           => $meta['author'],
                'report_count'     => $items->count(),
                'reasons'          => $items->pluck('reason')->unique()->values(),
                'latest_report_at' => $items->max('created_at'),
            ];
        }

        return $this->successresponse(200, 'reports', array_values($rows));
    }

    /**
     * PUT report/{type}/{item_id} — resolve all reports for an item.
     * action=delete removes the item; action=keep keeps it. Admins/moderators only.
     */
    public function resolve(Request $request, $type, $itemId)
    {
        if (!$this->isModeratorOrAdmin()) {
            return $this->successresponse(403, 'message', 'You are Unauthorized', null, null, 403);
        }

        $validator = Validator::make($request->all(), [
            'action'      => 'required|in:delete,keep',
            'parent_type' => 'nullable|in:post,job,event',
        ]);
        if ($validator->fails()) {
            return $this->successresponse(422, 'message', $validator->errors()->first());
        }

        if (!$this->reportsTableReady()) {
            return $this->successresponse(500, 'message', 'Report feature not available for this company');
        }

        if (!in_array($type, ['post', 'job', 'event', 'comment'])) {
            return $this->successresponse(422, 'message', 'Invalid type');
        }

        if ($request->action === 'delete') {
            $table = $type === 'comment'
                ? (self::COMMENT_TABLES[$request->parent_type] ?? null)
                : (self::TYPE_TABLES[$type] ?? null);
            if (!$table) {
                return $this->successresponse(422, 'message', 'parent_type is required for comments');
            }
            DB::connection('dynamic_connection')->table($table)
                ->where('id', $itemId)
                ->update(['is_deleted' => 1, 'updated_by' => $this->userId]);
        }

        DB::connection('dynamic_connection')->table('reports')
            ->where('type', $type)->where('item_id', $itemId)
            ->update([
                'status'      => 'resolved',
                'resolved_by' => $this->userId,
                'resolved_at' => now(),
                'updated_at'  => now(),
            ]);

        return $this->successresponse(200, 'message', $request->action === 'delete'
            ? 'Content deleted and reports closed'
            : 'Reports closed - content kept');
    }

    private function reportsTableReady(): bool
    {
        try {
            return Schema::connection('dynamic_connection')->hasTable('reports');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Text + author (family person name) of the reported item.
     */
    private function reportItemMeta(string $type, int $itemId, ?string $parentType): array
    {
        try {
            if ($type === 'comment') {
                $row = DB::connection('dynamic_connection')
                    ->table(self::COMMENT_TABLES[$parentType] ?? 'post_comment')
                    ->where('id', $itemId)->first();
                return [
                    'text'   => $row->comment ?? '-',
                    'author' => $row ? $this->personName($row->family_person_id ?? null) : null,
                ];
            }
            $row = DB::connection('dynamic_connection')
                ->table(self::TYPE_TABLES[$type] ?? 'posts')
                ->where('id', $itemId)->first();
            return [
                'text'   => $row->title ?? $row->text ?? '-',
                'author' => $row ? $this->personName($row->familyPersonId ?? null) : null,
            ];
        } catch (\Throwable $e) {
            return ['text' => '-', 'author' => null];
        }
    }

    private function personName($familyPersonId): ?string
    {
        if (!$familyPersonId) {
            return null;
        }
        return DB::connection('dynamic_connection')->table('family_person')
            ->where('id', $familyPersonId)->value('full_name');
    }
}
