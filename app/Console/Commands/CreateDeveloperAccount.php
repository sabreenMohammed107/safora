<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates (or resets the password of) the hidden developer account: every permission, invisible on the
 * staff screens and never written to the audit trail. It is the only way to set `is_developer`.
 * An existing staff account is never turned into the developer account.
 */
#[Signature('safora:developer {email : Sign-in email of the developer account}
    {--name=Developer : Display name}
    {--password= : Password (asked for, or generated with --no-interaction, when omitted)}')]
#[Description('Create or update the hidden developer admin account')]
class CreateDeveloperAccount extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $developer = Admin::query()->where('email', $email)->first();

        if ($developer !== null && ! $developer->is_developer) {
            $this->error("{$email} already belongs to a staff account; use another email for the developer account.");

            return self::FAILURE;
        }

        $password = $this->option('password');
        $generated = false;

        if (! is_string($password) || $password === '') {
            $password = $this->input->isInteractive() ? (string) $this->secret('Password') : null;

            if ($password === null || $password === '') {
                $password = Admin::generatePassword();
                $generated = true;
            }
        }

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => ['required', 'email', 'max:255'], 'password' => ['required', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $developer ??= new Admin(['email' => $email, 'locale' => 'ar']);
        $developer->fill([
            'name' => (string) $this->option('name'),
            'title' => 'Developer',
            'admin_role_id' => null,
            'active' => true,
        ]);
        $developer->is_super_admin = true;
        $developer->is_developer = true;
        $developer->assignOwnPassword($password)->save();

        $this->info("Developer account ready: {$email}");

        if ($generated) {
            $this->line("Password: {$password}");
        }

        return self::SUCCESS;
    }
}
