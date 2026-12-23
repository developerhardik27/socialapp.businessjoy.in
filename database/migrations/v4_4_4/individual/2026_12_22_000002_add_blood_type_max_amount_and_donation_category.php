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
            $table->string('blood_type', 5)->nullable()->after('gender');
        });

        Schema::table('types', function (Blueprint $table) {
            $table->decimal('max_amount', 12, 2)->nullable()->after('category');
        });

        Schema::table('donestion_type', function (Blueprint $table) {
            $table->string('category', 20)->default('regular')->after('name');
        });

        DB::table('donestion_type')
            ->whereNull('category')
            ->orWhere('category', '')
            ->update(['category' => 'regular']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('family_person', function (Blueprint $table) {
            $table->dropColumn('blood_type');
        });
        Schema::table('types', function (Blueprint $table) {
            $table->dropColumn('max_amount');
        });
        Schema::table('donestion_type', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
