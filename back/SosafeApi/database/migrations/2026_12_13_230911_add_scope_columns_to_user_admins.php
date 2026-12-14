<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_admins', function (Blueprint $t) {
            if (!Schema::hasColumn('user_admins', 'fno'))     $t->string('fno')->nullable()->index();
            if (!Schema::hasColumn('user_admins', 'zone_id')) $t->unsignedBigInteger('zone_id')->nullable();
            if (!Schema::hasColumn('user_admins', 'area_id')) $t->unsignedBigInteger('area_id')->nullable();
        });
    }

    public function down(): void {}
};
