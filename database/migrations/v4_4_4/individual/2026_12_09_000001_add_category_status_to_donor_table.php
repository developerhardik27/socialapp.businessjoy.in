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
        Schema::table('donor', function (Blueprint $table) {
            $table->string('category', 20)->default('regular')->after('donation_type_id');
            $table->string('status', 20)->default('approved')->after('category');
            $table->integer('approved_by')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('donor', function (Blueprint $table) {
            $table->dropColumn(['category', 'status', 'approved_by']);
        });
    }
};
