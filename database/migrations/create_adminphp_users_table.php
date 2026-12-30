<?php

use AdminPhp\AdminPhp;
use AdminPhp\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(app(AdminPhp::class)->table('users'), function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            // Null until an invited user chooses their password.
            $table->string('password')->nullable();
            $table->string('role', 20)->default(UserRole::Editor->value);
            $table->rememberToken();
            // Encrypted. Two-factor authentication is on once two_factor_enabled_at is set.
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            // Period of the last code accepted: a code only works once.
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->timestamp('two_factor_enabled_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(app(AdminPhp::class)->table('users'));
    }
};
