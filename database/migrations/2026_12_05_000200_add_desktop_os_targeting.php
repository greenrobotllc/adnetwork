<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mac and Windows join Android and iOS as operating systems a campaign can
 * target. Both default to on, so existing campaigns keep reaching every
 * desktop as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['campaigns', 'ads'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->boolean('macos_enabled')->default(true);
                $t->boolean('windows_enabled')->default(true);
            });
        }
    }

    public function down(): void
    {
        foreach (['campaigns', 'ads'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['macos_enabled', 'windows_enabled']));
        }
    }
};
