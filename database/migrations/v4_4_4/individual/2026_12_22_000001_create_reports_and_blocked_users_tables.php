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
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reporter_user_id');
            $table->string('type', 20); // post | job | event | comment
            $table->unsignedBigInteger('item_id');
            $table->string('parent_type', 20)->nullable(); // for comments: post | job | event
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('reason');
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending'); // pending | resolved
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['reporter_user_id', 'type', 'item_id'], 'reports_user_item_unique');
            $table->index(['type', 'item_id', 'status'], 'reports_item_status_idx');
        });

        Schema::create('blocked_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');         // blocker (master users.id)
            $table->unsignedBigInteger('blocked_user_id'); // blocked (master users.id)
            $table->timestamps();
            $table->unique(['user_id', 'blocked_user_id'], 'blocked_users_pair_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::dropIfExists('blocked_users');
    }
};
