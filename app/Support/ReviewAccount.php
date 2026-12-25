<?php

namespace App\Support;

use App\Models\User;

/**
 * Play-Store review accounts are identified by the users.is_review flag
 * (a changed email must never break the isolation).
 */
class ReviewAccount
{
    /** Master ids of users flagged is_review = 1. */
    public static function flaggedUserIds(): array
    {
        try {
            return User::where('is_review', 1)->pluck('id')
                ->map(fn($id) => (int) $id)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Quick flag check for a single user id. */
    public static function isFlagged($userId): bool
    {
        if (!$userId) {
            return false;
        }
        try {
            return User::where('id', $userId)->where('is_review', 1)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
