<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddLoginFlagsToUsersTable extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'must_setup_login')) {
                $table->tinyInteger('must_setup_login')->default(0)->index();
            }
            if (!Schema::hasColumn('users', 'must_change_password')) {
                $table->tinyInteger('must_change_password')->default(0)->index();
            }
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['must_setup_login', 'must_change_password']);
        });
    }
}
