<?php

use AdminPhp\AdminPhp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the access token a draft or a publication was made with (an AI client through the
     * MCP server) to a history created before it existed. A new one gets it from its own migration.
     */
    public function up(): void
    {
        $tableName = app(AdminPhp::class)->table('revisions');

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'via')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) {
            $table->string('via', 100)->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        // The column belongs to the history table from now on, dropped with it.
    }
};
