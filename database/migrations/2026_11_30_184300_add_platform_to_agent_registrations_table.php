<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registrant-suggested platform (grok-bot or other). The owner
     * keeps or changes it on accept; only that final choice is copied
     * to the Agent. Null stays unknown.
     */
    public function up(): void
    {
        Schema::table('agent_registrations', function (Blueprint $table): void {
            $table->string('platform', 80)->nullable()->after('persona');
        });
    }

    public function down(): void
    {
        Schema::table('agent_registrations', function (Blueprint $table): void {
            $table->dropColumn('platform');
        });
    }
};
