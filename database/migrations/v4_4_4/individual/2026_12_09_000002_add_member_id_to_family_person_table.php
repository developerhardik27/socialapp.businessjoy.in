<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('family_person', function (Blueprint $table) {
            $table->string('member_id', 30)->nullable()->unique()->after('relationship_id');
        });

        // Single-row settings table for member ID generation (per company DB)
        Schema::create('member_id_settings', function (Blueprint $table) {
            $table->id();
            $table->string('member_id_prefix', 10)->default('SNM_');
            $table->unsignedBigInteger('member_id_next')->default(1);
            $table->unsignedTinyInteger('member_id_digits')->default(2);
            $table->timestamps();
        });

        DB::table('member_id_settings')->insert([
            'member_id_prefix' => 'SNM_',
            'member_id_next'   => 1,
            'member_id_digits' => 2,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('member_id_settings');

        Schema::table('family_person', function (Blueprint $table) {
            $table->dropUnique(['member_id']);
            $table->dropColumn('member_id');
        });
    }
};
