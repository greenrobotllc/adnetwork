<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-app API tokens (one per connected adserver, revocable on the Account
 * page) and the short-lived codes of the "Connect" authorization flow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id')->index();
            $table->string('name', 120);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('connect_codes', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->char('code_hash', 64)->unique();
            $table->string('client_name', 120);
            $table->string('redirect_uri', 2048);
            $table->string('code_challenge', 128);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_codes');
        Schema::dropIfExists('api_tokens');
    }
};
