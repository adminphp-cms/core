<?php

use AdminPhp\AdminPhp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = app(AdminPhp::class)->table('access_tokens');

        Schema::create($table, function (Blueprint $blueprint) use ($table) {
            $blueprint->ulid('id')->primary();
            $blueprint->ulid('user_id');
            $blueprint->string('name');
            // SHA-256 of the token: the token itself is only shown once, when it is created.
            $blueprint->string('token', 64)->unique("{$table}_token_unique");
            // Whether the token may change the content, or only read it.
            $blueprint->boolean('can_write')->default(false);
            $blueprint->timestamp('last_used_at')->nullable();
            // A token without an expiry date is refused.
            $blueprint->timestamp('expires_at')->nullable();
            $blueprint->timestamps();

            $blueprint->index('user_id', "{$table}_user_index");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(app(AdminPhp::class)->table('access_tokens'));
    }
};
