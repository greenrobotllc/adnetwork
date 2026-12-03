<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Publisher API keys used to be stored in plaintext. Store sha256 hashes
 * instead. Existing keys keep working: the hash of the old plaintext is
 * stored, and requests are verified by hashing the presented key.
 *
 * Irreversible by design (plaintext keys cannot be recovered).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('api_key', 64)->nullable()->change();
        });

        DB::table('users')
            ->whereNotNull('api_key')
            ->where('api_key', '!=', '')
            ->orderBy('id')
            ->select(['id', 'api_key'])
            ->chunk(500, function ($users) {
                foreach ($users as $user) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['api_key' => hash('sha256', $user->api_key)]);
                }
            });

        DB::table('users')->where('api_key', '')->update(['api_key' => null]);

        Schema::table('users', function (Blueprint $table) {
            $table->index('api_key');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['api_key']);
        });
    }
};
