<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fno_counters', function (Blueprint $t) {
            $t->string('prefix', 5)->primary();
            $t->unsignedInteger('last_number')->default(0);
        });

        // start after any existing N000000-style number, so we never collide
        $max = DB::table('new_biodatas')
            ->whereRaw("fno ~ '^N[0-9]{6}$'")
            ->selectRaw("max(substr(fno, 2)::int) as m")
            ->value('m') ?? 0;

        DB::table('fno_counters')->insert(['prefix' => 'N', 'last_number' => $max]);

        Schema::table('new_biodatas', function (Blueprint $t) {
            $t->string('source')->nullable();   // 'manual' = added through the page
        });

        // unique form numbers for manually added members (legacy rows are left alone)
        DB::statement("CREATE UNIQUE INDEX new_biodatas_manual_fno_unique ON new_biodatas (fno) WHERE source = 'manual'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS new_biodatas_manual_fno_unique');
        Schema::table('new_biodatas', fn (Blueprint $t) => $t->dropColumn('source'));
        Schema::dropIfExists('fno_counters');
    }
};
