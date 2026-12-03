<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rewarded video / image ads (protocol: liberty-ads-sdk/docs/PROTOCOL.md).
 *
 * Campaigns, ads and widgets (ad units) get a "format": banner (the original
 * product) or rewarded. Rewarded views are billed per completion in micros
 * (1 USD = 1,000,000); balances stay in cents and the sub-cent remainder is
 * carried per user in *_micros_pending.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Was enum(web, ios, android); games also ship on macOS and Windows.
        Schema::table('sites', function (Blueprint $table) {
            $table->string('platform', 20)->default('web')->change();
        });

        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('format', 10)->default('banner')->index();
            $table->unsignedBigInteger('bid_cpm_micros')->default(0); // per 1000 completed views
        });

        Schema::table('ads', function (Blueprint $table) {
            $table->string('image_url')->nullable()->change(); // optional icon for rewarded ads
            $table->string('format', 10)->default('banner');
            $table->string('media_path')->nullable();
            $table->string('media_type', 60)->nullable();
            $table->string('media_kind', 10)->nullable();          // video | image
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->unsignedSmallInteger('min_view_seconds')->nullable();
            $table->string('body', 200)->nullable();
            $table->string('cta', 25)->nullable();
        });

        Schema::table('widgets', function (Blueprint $table) {
            $table->string('format', 10)->default('banner');
            $table->string('public_key', 48)->nullable()->unique(); // ru_…
            $table->text('secret')->nullable();                     // encrypted
            $table->string('reward_type', 40)->nullable();
            $table->unsignedInteger('reward_amount')->nullable();
            $table->unsignedSmallInteger('rewards_per_device_per_day')->default(20);
            $table->string('callback_url', 2048)->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('advertiser_micros_pending')->default(0);
            $table->unsignedInteger('publisher_micros_pending')->default(0);
        });

        Schema::create('rewarded_impressions', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->char('token_hash', 64)->unique();
            $table->uuid('widget_id');
            $table->uuid('site_id');
            $table->uuid('ad_id');
            $table->uuid('campaign_id');
            $table->uuid('publisher_user_id');
            $table->uuid('advertiser_user_id');
            $table->uuid('device_id');
            $table->string('platform', 20);
            $table->string('ip_address', 45)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('user_id', 128)->nullable();
            $table->string('custom_data', 1024)->nullable();
            $table->boolean('via_mediation')->default(false);
            $table->unsignedSmallInteger('min_view_seconds');
            $table->timestamp('expires_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->string('transaction_id', 40)->nullable()->unique();
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->unsignedBigInteger('publisher_micros')->default(0);
            $table->timestamps();

            $table->index(['widget_id', 'device_id', 'completed_at']);
            $table->index(['campaign_id', 'completed_at']);
        });

        Schema::create('rewarded_daily_reports', function (Blueprint $table) {
            $table->id();
            $table->date('report_date');
            $table->uuid('widget_id');
            $table->string('ad_id', 36)->default('');  // '' = request with no fill
            $table->uuid('campaign_id')->nullable();
            $table->uuid('publisher_user_id');
            $table->uuid('advertiser_user_id')->nullable();
            $table->unsignedBigInteger('requests')->default(0);
            $table->unsignedBigInteger('fills')->default(0);
            $table->unsignedBigInteger('starts')->default(0);
            $table->unsignedBigInteger('completions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->unsignedBigInteger('publisher_micros')->default(0);
            $table->timestamps();

            $table->unique(['report_date', 'widget_id', 'ad_id'], 'rewarded_daily_reports_key');
            $table->index(['publisher_user_id', 'report_date']);
            $table->index(['advertiser_user_id', 'report_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rewarded_daily_reports');
        Schema::dropIfExists('rewarded_impressions');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['advertiser_micros_pending', 'publisher_micros_pending']));
        Schema::table('widgets', function (Blueprint $t) {
            $t->dropUnique(['public_key']);
            $t->dropColumn(['format', 'public_key', 'secret', 'reward_type', 'reward_amount', 'rewards_per_device_per_day', 'callback_url']);
        });
        Schema::table('ads', fn (Blueprint $t) => $t->dropColumn(['format', 'media_path', 'media_type', 'media_kind', 'duration_seconds', 'min_view_seconds', 'body', 'cta']));
        Schema::table('campaigns', function (Blueprint $t) {
            $t->dropIndex(['format']);
            $t->dropColumn(['format', 'bid_cpm_micros']);
        });
    }
};
