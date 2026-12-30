<?php

use AdminPhp\AdminPhp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gives an expiry date and a right to write to the access tokens of an install made before they
     * existed. The tokens made until then never expired: they are deleted, to be made again.
     * A new install gets the columns from the migration creating the table.
     */
    public function up(): void
    {
        $tableName = app(AdminPhp::class)->table('access_tokens');

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'expires_at')) {
            return;
        }

        DB::table($tableName)->delete();

        Schema::table($tableName, function (Blueprint $table) {
            $table->boolean('can_write')->default(false)->after('token');
            $table->timestamp('expires_at')->nullable()->after('last_used_at');
        });
    }

    public function down(): void
    {
        // The columns belong to the access tokens table from now on, dropped with it.
    }
};
