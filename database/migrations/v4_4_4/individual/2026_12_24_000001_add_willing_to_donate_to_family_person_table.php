<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_person', function (Blueprint $table) {
            if (!Schema::hasColumn('family_person', 'willing_to_donate')) {
                $table->tinyInteger('willing_to_donate')->nullable()->after('blood_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('family_person', function (Blueprint $table) {
            if (Schema::hasColumn('family_person', 'willing_to_donate')) {
                $table->dropColumn('willing_to_donate');
            }
        });
    }
};
