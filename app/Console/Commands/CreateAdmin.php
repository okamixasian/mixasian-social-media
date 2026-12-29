<?php

namespace App\Console\Commands;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\UserRole;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    use PasswordValidationRules, ProfileValidationRules;

    protected $signature = 'users:create-admin';

    protected $description = 'Create the first Admin account interactively';

    public function handle(): int
    {
        if (! app()->runningInConsole() || ! $this->input->isInteractive()) {
            $this->error('Run this command in an interactive terminal.');

            return self::FAILURE;
        }

        if ($this->adminExists()) {
            $this->error('An Admin account already exists.');

            return self::FAILURE;
        }

        $validator = Validator::make([
            'name' => trim((string) $this->ask('Name')),
            'email' => Str::lower(trim((string) $this->ask('Email'))),
            'password' => $this->secret('Password', false),
            'password_confirmation' => $this->secret('Confirm Password', false),
        ], [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin = new User($validator->validated());
        $admin->role = UserRole::Admin;

        // Kunci pengecekan akhir dan penyimpanan agar sesi CLI paralel tidak membuat dua admin.
        $store = Cache::store('database')->getStore();
        if (! $store instanceof LockProvider) {
            $this->error('Admin creation requires a cache store that supports locks.');

            return self::FAILURE;
        }

        try {
            $created = $store->lock('users:create-admin', 60)->get(
                fn (): bool => $this->saveIfFirstAdmin($admin)
            );
        } catch (UniqueConstraintViolationException) {
            $this->error('This email is already in use.');

            return self::FAILURE;
        }

        if (! $created) {
            $this->error('Admin creation is already in progress or an Admin already exists.');

            return self::FAILURE;
        }

        $this->info('First Admin account created.');

        return self::SUCCESS;
    }

    private function saveIfFirstAdmin(User $admin): bool
    {
        return ! $this->adminExists() && $admin->save();
    }

    private function adminExists(): bool
    {
        return User::query()->where('role', UserRole::Admin)->exists();
    }
}
