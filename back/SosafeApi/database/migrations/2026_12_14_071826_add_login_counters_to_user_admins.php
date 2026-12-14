<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_admins', function (Blueprint $t) {
            if (!Schema::hasColumn('user_admins', 'login_attempt')) {
                $t->unsignedInteger('login_attempt')->default(0);
            }
            if (!Schema::hasColumn('user_admins', 'invalid_login_attempts')) {
                $t->unsignedInteger('invalid_login_attempts')->default(0);
            }
            if (!Schema::hasColumn('user_admins', 'login_attempt_date')) {
                $t->date('login_attempt_date')->nullable();
            }
        });

        DB::table('user_admins')->whereNull('login_attempt')->update(['login_attempt' => 0]);
        DB::table('user_admins')->whereNull('invalid_login_attempts')->update(['invalid_login_attempts' => 0]);
    }

    public function down(): void {}
};