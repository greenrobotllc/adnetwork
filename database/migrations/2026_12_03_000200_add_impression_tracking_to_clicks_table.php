<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Click de-duplication and exact publisher credit auditing.
 * impression_id is unique, so one signed impression can be billed only once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clicks', function (Blueprint $table) {
            $table->uuid('impression_id')->nullable()->unique();
            $table->integer('publisher_revenue')->nullable();
            $table->index(['ad_id', 'widget_id', 'ip_address', 'created_at'], 'clicks_dedupe_index');
            $table->index(['campaign_id', 'click_date'], 'clicks_campaign_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('clicks', function (Blueprint $table) {
            $table->dropIndex('clicks_dedupe_index');
            $table->dropIndex('clicks_campaign_date_index');
            $table->dropUnique(['impression_id']);
            $table->dropColumn(['impression_id', 'publisher_revenue']);
        });
    }
};
