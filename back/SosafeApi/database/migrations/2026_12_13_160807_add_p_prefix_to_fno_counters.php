<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // start after any existing P000000-style number, so we never collide
        $max = DB::table('new_biodatas')
            ->whereRaw("fno ~ '^P[0-9]{6}$'")
            ->selectRaw("max(substr(fno, 2)::int) as m")
            ->value('m') ?? 0;

        DB::table('fno_counters')->insertOrIgnore(['prefix' => 'P', 'last_number' => $max]);
    }

    public function down(): void
    {
        DB::table('fno_counters')->where('prefix', 'P')->delete();
    }
};