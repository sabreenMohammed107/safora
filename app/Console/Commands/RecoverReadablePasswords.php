<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Agent;
use App\Models\ClientUser;
use Database\Seeders\DemoClientSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;

/**
 * Fills the password admins can show (config safora.show_passwords) for accounts that existed before it was
 * turned on. A hash cannot be read back, so only accounts still using the seeded demo password are found;
 * the others are kept at their next sign-in or password change. `--forget` erases every kept copy: run it
 * when the site stops being a demo.
 */
#[Signature('safora:passwords:recover {--forget : Erase every readable password instead}')]
#[Description('Make the demo password of existing portal users and agents visible to admins, or erase all readable passwords')]
class RecoverReadablePasswords extends Command
{
    public function handle(): int
    {
        if ($this->option('forget')) {
            $erased = ClientUser::query()->whereNotNull('readable_password')->toBase()->update(['readable_password' => null])
                + Agent::query()->whereNotNull('readable_password')->toBase()->update(['readable_password' => null]);
            $this->info("Erased {$erased} readable passwords.");

            return self::SUCCESS;
        }

        if (! config('safora.show_passwords')) {
            $this->error('Showing passwords is off. Set SAFORA_SHOW_PASSWORDS=true first (demo and test sites only).');

            return self::FAILURE;
        }

        $this->recover('Portal users', ClientUser::query()->companyUsers()->orderBy('id')->get());
        $this->recover('Agents', Agent::query()->orderBy('id')->get());

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, ClientUser>|Collection<int, Agent>  $accounts
     */
    private function recover(string $label, Collection $accounts): void
    {
        $unknown = [];

        foreach ($accounts as $account) {
            if ($account->readablePassword() !== null) {
                continue;
            }

            if (Hash::check(DemoClientSeeder::PASSWORD, $account->password)) {
                $account->keepReadablePassword(DemoClientSeeder::PASSWORD)->saveQuietly();
            } else {
                $unknown[] = $account->email;
            }
        }

        $this->info("{$label}: ".($accounts->count() - count($unknown))." of {$accounts->count()} can be shown.");

        foreach ($unknown as $email) {
            $this->line("  not known until the next sign-in or reset: {$email}");
        }
    }
}
