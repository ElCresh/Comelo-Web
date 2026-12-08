<?php

namespace App\Console\Commands;

use App\Domain\Admin\GrantAdmin;
use App\Domain\Admin\LastAdmin;
use App\Domain\Admin\RevokeAdmin;
use App\Models\User;
use Illuminate\Console\Command;

class MakeAdmin extends Command
{
    protected $signature = 'comelo:admin {email : Email address of the account} {--revoke : Remove the administrator role instead of granting it}';

    protected $description = 'Grant or revoke the administrator role of an account';

    public function handle(GrantAdmin $grant, RevokeAdmin $revoke): int
    {
        $user = User::where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();

        if (! $user) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            try {
                $revoke($user);
            } catch (LastAdmin $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $this->info("{$user->email} is no longer an administrator.");

            return self::SUCCESS;
        }

        $grant($user);
        $this->info("{$user->email} is now an administrator.");

        return self::SUCCESS;
    }
}
