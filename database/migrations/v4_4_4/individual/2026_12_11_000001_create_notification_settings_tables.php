<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Per-login-user notification preferences (all default true)
        Schema::create('user_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->boolean('notify_posts')->default(true);
            $table->boolean('notify_jobs')->default(true);
            $table->boolean('notify_events')->default(true);
            $table->boolean('notify_biodata')->default(true);
            $table->boolean('notify_policies')->default(true);
            $table->boolean('notify_likes')->default(true);
            $table->boolean('notify_comments')->default(true);
            $table->boolean('notify_meetings')->default(true);
            $table->boolean('notify_meeting_reminders')->default(true);
            $table->boolean('notify_birthdays')->default(true);
            $table->boolean('show_birthday')->default(true);
            $table->timestamps();
        });

        // Per-date sent log for scheduled notification jobs (birthday, etc.)
        Schema::create('notification_send_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_key', 100)->unique(); // e.g. "birthday:2026-12-11"
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_send_log');
        Schema::dropIfExists('user_notification_settings');
    }
};
