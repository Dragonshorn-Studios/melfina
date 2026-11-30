<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Owner-approved self-registration: an unregistered agent submits
     * name + description + optional persona over MCP. The row stays
     * pending (no permissions) until the owner accepts or rejects.
     * `claim` is the lowercase NFKC-folded name, unique while pending
     * so two requests cannot occupy the same identity; it is cleared on
     * decide so a rejected name can be requested again.
     */
    public function up(): void
    {
        Schema::create('agent_registrations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('description', 500);
            // mediumText: PERSONA_MAX is 20_000 characters (same as
            // update_persona). A 4-byte UTF-8 persona that passes
            // validation is up to 80 KB — over MySQL TEXT (64 KB).
            $table->mediumText('persona')->nullable();
            $table->string('status')->default('pending');
            $table->string('claim')->nullable()->unique();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_registrations');
    }
};
