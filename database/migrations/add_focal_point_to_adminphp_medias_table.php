<?php

use AdminPhp\AdminPhp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the focal point (the point of an image kept in view when it is cropped) to a media
     * library created before it existed. A new one gets it from its own migration.
     */
    public function up(): void
    {
        $tableName = app(AdminPhp::class)->table('medias');

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'focal_x')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) {
            $table->unsignedTinyInteger('focal_x')->nullable()->after('height');
            $table->unsignedTinyInteger('focal_y')->nullable()->after('focal_x');
        });
    }

    public function down(): void
    {
        // The columns belong to the media library table from now on, dropped with it.
    }
};
