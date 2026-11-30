<?php

use App\Support\AgentName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Case-insensitive unique key for agent names (lowercase NFKC fold).
     * Stops Miyu / miyu / fullwidth lookalikes from coexisting.
     */
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('name_key')->nullable()->after('name');
        });

        $taken = [];

        foreach (DB::table('agents')->orderBy('id')->get(['id', 'name']) as $row) {
            try {
                $claim = AgentName::claim((string) $row->name);
            } catch (InvalidArgumentException) {
                $claim = '';
            }

            if ($claim === '') {
                $claim = 'agent-'.$row->id;
            }

            while (isset($taken[$claim])) {
                $claim = $claim.'-'.$row->id;
            }

            $taken[$claim] = true;
            DB::table('agents')->where('id', $row->id)->update(['name_key' => $claim]);
        }

        Schema::table('agents', function (Blueprint $table) {
            $table->unique('name_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->dropUnique(['name_key']);
            $table->dropColumn('name_key');
        });
    }
};
