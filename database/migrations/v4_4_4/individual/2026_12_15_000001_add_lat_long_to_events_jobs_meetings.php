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
        foreach (['events', 'jobs', 'karobari_meetings'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->decimal('latitude', 10, 7)->nullable();
                $t->decimal('longitude', 10, 7)->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['events', 'jobs', 'karobari_meetings'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn(['latitude', 'longitude']);
            });
        }
    }
};
