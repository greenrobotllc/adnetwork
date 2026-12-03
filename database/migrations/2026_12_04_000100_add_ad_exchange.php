<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ad exchange (rewarded only, for now): publishers earn exchange credits by
 * showing other members' exchange ads, and spend them to have their own
 * games promoted. A member's exchange campaign also serves free on their own
 * apps (self-promotion). Credits are integer micros (1 credit = 1,000,000),
 * have no cash value and cannot be withdrawn.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('exchange_credit_micros')->default(0);
            $table->timestamp('exchange_starter_granted_at')->nullable();
        });

        // cash = paid in money (the original product); credits = exchange campaign.
        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('funding', 10)->default('cash')->index();
        });

        // off | backfill (exchange ads only when no paid ad fills) | always (one draw with paid ads).
        Schema::table('sites', function (Blueprint $table) {
            $table->string('exchange_mode', 10)->default('backfill');
        });

        // cash | credits | self (the advertiser's own app: nothing moves).
        Schema::table('rewarded_impressions', function (Blueprint $table) {
            $table->string('funding', 10)->default('cash');
            $table->unsignedBigInteger('credit_micros')->default(0);           // spent by the advertiser
            $table->unsignedBigInteger('publisher_credit_micros')->default(0); // earned by the publisher
        });

        Schema::table('rewarded_daily_reports', function (Blueprint $table) {
            $table->unsignedBigInteger('exchange_fills')->default(0); // fills that earn no money
            $table->unsignedBigInteger('credits_spent_micros')->default(0);
            $table->unsignedBigInteger('credits_earned_micros')->default(0);
        });

        // Credits created or removed outside a view: admin grants and starter credits.
        Schema::create('credit_adjustments', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id')->index();
            $table->uuid('admin_user_id')->nullable();
            $table->bigInteger('amount_micros');
            $table->string('reason', 20); // grant | revoke | starter
            $table->string('note', 191)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_adjustments');
        Schema::table('rewarded_daily_reports', fn (Blueprint $t) => $t->dropColumn(['exchange_fills', 'credits_spent_micros', 'credits_earned_micros']));
        Schema::table('rewarded_impressions', fn (Blueprint $t) => $t->dropColumn(['funding', 'credit_micros', 'publisher_credit_micros']));
        Schema::table('sites', fn (Blueprint $t) => $t->dropColumn('exchange_mode'));
        Schema::table('campaigns', function (Blueprint $t) {
            $t->dropIndex(['funding']);
            $t->dropColumn('funding');
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['exchange_credit_micros', 'exchange_starter_granted_at']));
    }
};
