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
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_email')->nullable()->index();
            $t->string('user_name')->nullable();
            $t->string('user_role')->nullable();
            $t->string('user_scope')->nullable();            // e.g. YEWA
            $t->string('action')->index();                   // person.view, person.update ...
            $t->string('status')->default('success')->index(); // success | failed | denied
            $t->string('target_type')->nullable();
            $t->string('target_id')->nullable()->index();
            $t->string('target_label')->nullable();          // "S007603 · AYODEJI LAD-DUROJAIYE"
            $t->jsonb('details')->nullable();                // changes, filters, counts
            $t->string('ip', 64)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }
    public function down(): void { Schema::dropIfExists('audit_logs'); }
};
