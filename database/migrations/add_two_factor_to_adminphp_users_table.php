<?php

use AdminPhp\AdminPhp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds two-factor authentication to the users of an install made before it existed.
     * A new install gets the columns from the migration creating the table.
     */
    public function up(): void
    {
        $tableName = app(AdminPhp::class)->table('users');

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'two_factor_secret')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable()->after('remember_token');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->unsignedBigInteger('two_factor_last_step')->nullable()->after('two_factor_recovery_codes');
            $table->timestamp('two_factor_enabled_at')->nullable()->after('two_factor_last_step');
        });
    }

    public function down(): void
    {
        // The columns belong to the users table from now on, dropped with it.
    }
};
