<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional click destinations per platform (for example each store's page
 * for a game). Empty means the ad's main url is used.
 */
return new class extends Migration
{
    private const COLUMNS = ['url_ios', 'url_android', 'url_macos', 'url_windows'];

    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                $table->string($column, 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ads', fn (Blueprint $t) => $t->dropColumn(self::COLUMNS));
    }
};
