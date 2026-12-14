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
        Schema::table('user_admins', function (Blueprint $t) {
            if (!Schema::hasColumn('user_admins', 'login_attempt_date')) {
                $t->date('login_attempt_date')->nullable();
            }
        });
    }
    public function down(): void {}
};
