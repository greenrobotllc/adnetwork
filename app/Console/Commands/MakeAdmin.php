<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('adnetwork:make-admin {email : Email of an existing user} {--revoke : Remove admin rights instead}')]
#[Description('Grant (or revoke) network admin rights for a user')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $user = User::where('email', strtolower((string) $this->argument('email')))->first();

        if (! $user) {
            $this->error('No user with that email address. Register the account first.');

            return self::FAILURE;
        }

        $admin = ! $this->option('revoke');
        $user->forceFill(['is_admin' => $admin])->save();

        $this->info($admin ? "{$user->email} is now an admin." : "{$user->email} is no longer an admin.");

        return self::SUCCESS;
    }
}
