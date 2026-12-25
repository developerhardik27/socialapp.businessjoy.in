<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Creates notification records and dispatches Expo push messages.
 *
 * Conventions for this codebase:
 *  - notifications / user_devices live on `dynamic_connection` (company DB)
 *  - users live on the master connection; `users.id` == `$this->userId`
 *    everywhere and `users.family_person_id` links to family_person
 *
 * The class is instantiated per event: `new NotificationService($companyId, $actorId)`
 * and must be used after `commonController::dbname()` has connected
 * the dynamic company database.
 */
class NotificationService
{
    /**
     * Notification type -> user_notification_settings column.
     * Types not listed here (e.g. admin-only application/donor alerts)
     * are always pushed — they have no setting.
     */
    const TYPE_SETTINGS = [
        'post'                      => 'notify_posts',
        'job'                       => 'notify_jobs',
        'event'                     => 'notify_events',
        'biodata'                   => 'notify_biodata',
        'policy'                    => 'notify_policies',
        'like'                      => 'notify_likes',
        'comment'                   => 'notify_comments',
        'karobari_meeting'          => 'notify_meetings',
        'karobari_meeting_changed'  => 'notify_meetings',
        'karobari_meeting_edited'   => 'notify_meetings',
        'karobari_meeting_reminder' => 'notify_meeting_reminders',
        'birthday'                  => 'notify_birthdays',
    ];

    protected $companyId;
    protected $actorId;
    protected $actorName;
    protected $notificationModel;
    protected $userDeviceModel;

    public function __construct($companyId, $actorId)
    {
        $this->companyId = $companyId;
        $this->actorId = $actorId;
        $this->notificationModel = 'App\\Models\\v4_4_4\\Notification';
        $this->userDeviceModel = 'App\\Models\\v4_4_4\\UserDevice';
    }

    /**
     * Notify every non-deleted user of this company (actor excluded).
     */
    public function notifyAllUsers(string $type, string $title, string $body, string $itemType, $itemId)
    {
        $recipientIds = DB::connection()->table('users')
            ->where('company_id', $this->companyId)
            ->where('is_deleted', 0)
            ->pluck('id')
            ->all();

        $this->createAndPush($recipientIds, $type, $title, $body, $itemType, $itemId);
    }

    /**
     * Notify all admins (role = 1) and live-flagged moderators
     * (users.can_moderate, read fresh) of this company.
     */
    public function notifyAdminsAndModerators(string $type, string $title, string $body, string $itemType, $itemId)
    {
        // role 1 = Super Admin, 2 = Admin — plus live-flagged moderators
        $recipientIds = DB::connection()->table('users')
            ->where('company_id', $this->companyId)
            ->where('is_deleted', 0)
            ->where(function ($q) {
                $q->whereIn('role', [1, 2])->orWhere('can_moderate', 1);
            })
            ->pluck('id')
            ->all();

        $this->createAndPush($recipientIds, $type, $title, $body, $itemType, $itemId);
    }

    /**
     * Notify an explicit list of users (actor excluded by createAndPush).
     */
    public function notifyUsers(array $recipientIds, string $type, string $title, string $body, string $itemType, $itemId)
    {
        $this->createAndPush($recipientIds, $type, $title, $body, $itemType, $itemId);
    }

    /**
     * Notify a single user (the item owner). No-op when owner is the actor.
     */
    public function notifyUser($recipientId, string $type, string $title, string $body, string $itemType, $itemId)
    {
        if (empty($recipientId)) {
            Log::info("NotificationService: {$type}/{$itemType}#{$itemId} skipped - no owner found");
            return;
        }
        $this->createAndPush([(int) $recipientId], $type, $title, $body, $itemType, $itemId);
    }

    /**
     * Notify all Karobari members (kraobari_member -> family_person -> users).
     */
    public function notifyKarobariMembers(string $type, string $title, string $body, string $itemType, $itemId)
    {
        $familyPersonIds = DB::connection('dynamic_connection')
            ->table('kraobari_member')
            ->where('is_deleted', 0)
            ->pluck('familyPersonId');

        if ($familyPersonIds->isEmpty()) {
            return;
        }

        $recipientIds = DB::connection()->table('users')
            ->where('company_id', $this->companyId)
            ->where('is_deleted', 0)
            ->whereIn('family_person_id', $familyPersonIds)
            ->pluck('id')
            ->all();

        $this->createAndPush($recipientIds, $type, $title, $body, $itemType, $itemId);
    }

    /**
     * Notify all Karobari members AND all admins (role = 1) of this company.
     * A user who is both is only notified once (deduped in createAndPush).
     */
    /**
     * Meeting notifications (new/updated meeting + 24h/4h reminders) go to
     * karobari members, moderators (can_moderate) and admins (role 1/2).
     * A user matching more than one group is notified only once.
     * Each recipient's own notification settings still apply in createAndPush.
     */
    public function notifyKarobariMembersAndAdmins(string $type, string $title, string $body, string $itemType, $itemId)
    {
        $familyPersonIds = DB::connection('dynamic_connection')
            ->table('kraobari_member')
            ->where('is_deleted', 0)
            ->pluck('familyPersonId');

        $karobariUserIds = $familyPersonIds->isEmpty() ? [] : DB::connection()->table('users')
            ->where('company_id', $this->companyId)
            ->where('is_deleted', 0)
            ->whereIn('family_person_id', $familyPersonIds)
            ->pluck('id')
            ->all();

        // moderators + admins of this company
        $staffUserIds = DB::connection()->table('users')
            ->where('company_id', $this->companyId)
            ->where('is_deleted', 0)
            ->where(function ($q) {
                $q->where('can_moderate', 1)->orWhereIn('role', [1, 2]);
            })
            ->pluck('id')
            ->all();

        $recipientIds = array_values(array_unique(array_merge($karobariUserIds, $staffUserIds)));

        if (empty($recipientIds)) {
            return;
        }

        $this->createAndPush($recipientIds, $type, $title, $body, $itemType, $itemId);
    }

    /**
     * Actor's display name (firstname + lastname from users table).
     */
    protected function actorDisplayName()
    {
        if ($this->actorName === null) {
            $actor = DB::connection()->table('users')->where('id', $this->actorId)
                ->select('firstname', 'lastname')->first();
            $this->actorName = $actor ? trim($actor->firstname . ' ' . $actor->lastname) : '';
        }
        return $this->actorName;
    }

    /**
     * Insert one notification per recipient (skipping the actor and
     * exact-duplicate unread notifications) then push via Expo.
     * `{actor}` in title/body is replaced with the actor's display name.
     */
    protected function createAndPush(array $recipientIds, string $type, string $title, string $body, string $itemType, $itemId)
    {
        // company DB may not have the notification tables yet - skip silently
        try {
            if (!\Illuminate\Support\Facades\Schema::connection('dynamic_connection')->hasTable('notifications')) {
                Log::warning("NotificationService: notifications table missing on dynamic_connection - skipped {$type}");
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        $title = str_replace('{actor}', $this->actorDisplayName(), $title);
        $body  = str_replace('{actor}', $this->actorDisplayName(), $body);

        $recipientIds = array_values(array_unique(array_filter($recipientIds, function ($id) {
            return $id && $id != $this->actorId;
        })));

        // blocked pairs (either direction) never notify each other
        $recipientIds = $this->filterBlockedRecipients($recipientIds);

        // review accounts: their actions never notify real members, and
        // real members' content never lands in the review inbox
        $recipientIds = $this->filterReviewRecipients($recipientIds);

        if (empty($recipientIds)) {
            Log::info("NotificationService: {$type}/{$itemType}#{$itemId} skipped - no recipients (actor {$this->actorId} excluded)");
            return;
        }

        $created = [];
        foreach ($recipientIds as $userId) {
            // avoid exact duplicates for the same user/actor/item/type that are still unread
            $exists = $this->notificationModel::where('user_id', $userId)
                ->where('actor_id', $this->actorId)
                ->where('type', $type)
                ->where('item_type', $itemType)
                ->where('item_id', $itemId)
                ->where('is_read', 0)
                ->exists();
            if ($exists) {
                Log::info("NotificationService: {$type}/{$itemType}#{$itemId} duplicate skipped for user {$userId}");
                continue;
            }

            $created[] = $this->notificationModel::create([
                'user_id'    => $userId,
                'actor_id'   => $this->actorId,
                'type'       => $type,
                'title'      => $title,
                'body'       => $body,
                'item_type'  => $itemType,
                'item_id'    => $itemId,
                'is_read'    => 0,
            ]);
        }

        if (empty($created)) {
            return;
        }

        Log::info('NotificationService: ' . count($created) . " notification(s) created for {$type}/{$itemType}#{$itemId} by actor {$this->actorId}");
        $this->push($created, $type, $title, $body, $itemType, $itemId);
    }

    /**
     * Drop recipients who blocked the actor or whom the actor blocked.
     * Reports/admin alerts still reach admins since admins can't be blocked.
     */
    protected function filterBlockedRecipients(array $recipientIds): array
    {
        if (empty($recipientIds)) {
            return $recipientIds;
        }
        try {
            if (!DB::connection('dynamic_connection')->getSchemaBuilder()->hasTable('blocked_users')) {
                return $recipientIds;
            }
            $blocked = DB::connection('dynamic_connection')->table('blocked_users')
                ->where(function ($q) use ($recipientIds) {
                    $q->where('user_id', $this->actorId)->whereIn('blocked_user_id', $recipientIds);
                })
                ->orWhere(function ($q) use ($recipientIds) {
                    $q->where('blocked_user_id', $this->actorId)->whereIn('user_id', $recipientIds);
                })
                ->select('user_id', 'blocked_user_id')
                ->get();

            $hidden = $blocked->map(function ($r) {
                return $r->user_id == $this->actorId ? $r->blocked_user_id : $r->user_id;
            })->unique()->all();

            return array_values(array_diff($recipientIds, $hidden));
        } catch (\Throwable $e) {
            return $recipientIds;
        }
    }

    /**
     * Review (Play Store) isolation: a review actor notifies only review
     * users; real actors never notify review users.
     */
    protected function filterReviewRecipients(array $recipientIds): array
    {
        try {
            $reviewIds = \App\Support\ReviewAccount::flaggedUserIds();
            if (empty($reviewIds)) {
                return $recipientIds;
            }
            $actorIsReview = in_array((int) $this->actorId, $reviewIds, true);
            return array_values(array_filter($recipientIds, function ($id) use ($reviewIds, $actorIsReview) {
                $isReview = in_array((int) $id, $reviewIds, true);
                return $actorIsReview ? $isReview : !$isReview;
            }));
        } catch (\Throwable $e) {
            return $recipientIds;
        }
    }

    /**
     * Fetch device tokens for the recipients and send Expo messages.
     * Push failures never surface to the caller.
     */
    protected function push(array $notifications, string $type, string $title, string $body, string $itemType, $itemId)
    {
        try {
            $userIds = array_map(fn($n) => $n->user_id, $notifications);

            // Per-user opt-out: types in TYPE_SETTINGS respect the receiver's
            // user_notification_settings flag (missing row => default ON).
            $optedOut = [];
            $settingKey = self::TYPE_SETTINGS[$type] ?? null;
            if ($settingKey) {
                try {
                    $optedOut = DB::connection('dynamic_connection')
                        ->table('user_notification_settings')
                        ->whereIn('user_id', $userIds)
                        ->where($settingKey, 0)
                        ->pluck('user_id')
                        ->all();
                } catch (\Throwable $e) {
                    $optedOut = []; // settings table missing -> push to all
                }
            }

            $devices = $this->userDeviceModel::whereIn('user_id', $userIds)
                ->whereNotIn('user_id', $optedOut ?: [0])
                ->get();
            if ($devices->isEmpty()) {
                return;
            }

            $notifByUser = collect($notifications)->keyBy('user_id');

            $messages = $devices->map(function ($device) use ($notifByUser, $type, $title, $body, $itemType, $itemId) {
                $notif = $notifByUser->get($device->user_id);
                if (!$notif) {
                    return null;
                }
                return [
                    'to'    => $device->push_token,
                    'title' => $title,
                    'body'  => $body,
                    'sound' => 'default',
                    'data'  => [
                        'notification_id' => $notif->id,
                        'type'            => $type,
                        'item_type'       => $itemType,
                        'item_id'         => $itemId,
                    ],
                ];
            })->filter()->values()->all();

            if (empty($messages)) {
                return;
            }

            ExpoPushService::send($messages, function ($token) {
                // token is dead on Expo side -> drop it so we never retry it
                $this->userDeviceModel::where('push_token', $token)->delete();
            });
        } catch (\Throwable $e) {
            Log::warning('Push notification delivery failed: ' . $e->getMessage());
        }
    }
}
