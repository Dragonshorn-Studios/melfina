<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Untrusted display hint for which runtime an agent lives on
     * (e.g. grok-bot, imppost). Channel is derived from this, not
     * stored. Optional so #108 registration can fill it later.
     */
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table): void {
            $table->string('platform', 80)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table): void {
            $table->dropColumn('platform');
        });
    }
};
