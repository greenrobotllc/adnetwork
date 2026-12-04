<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Email confirmation for new accounts, and confirmed email changes: a new
 * address waits in pending_email until its owner clicks the link sent to it.
 *
 * Accounts that existed before this migration are treated as confirmed, so
 * nobody already using the network is locked out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable();
            $table->string('pending_email')->nullable();
        });

        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['email_verified_at', 'pending_email']));
    }
};
