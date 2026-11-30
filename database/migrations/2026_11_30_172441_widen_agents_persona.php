<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Console, admin API, and update_persona all validate persona at
     * 20_000 characters. TEXT is 64 KB on MySQL, so a contract-valid
     * 4-byte UTF-8 persona failed the INSERT on strict databases
     * (invisible on SQLite). mediumText matches the character contract.
     */
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->mediumText('persona')->nullable()->change();
        });
    }

    /**
     * Irreversible: narrowing back to TEXT would fail or silently
     * truncate a contract-valid persona, so rollback leaves the
     * widened column in place.
     */
    public function down(): void
    {
        //
    }
};
