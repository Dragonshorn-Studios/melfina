<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Owner-set closed platform: grok-bot or other. Channel is derived
     * from this (local / imppost / unknown), never stored. Null until
     * the owner picks one — never treated as local.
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
