<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_first_admin_account_interactively(): void
    {
        $this->artisan('users:create-admin')
            ->expectsQuestion('Name', 'First Admin')
            ->expectsQuestion('Email', 'ADMIN@example.com')
            ->expectsQuestion('Password', 'Str0ng!Pass#2026')
            ->expectsQuestion('Confirm Password', 'Str0ng!Pass#2026')
            ->expectsOutputToContain('First Admin account created.')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $this->assertSame('First Admin', $admin->name);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue(Hash::check('Str0ng!Pass#2026', $admin->password));
    }

    public function test_rejects_creation_when_an_admin_already_exists(): void
    {
        User::factory()->create(['role' => UserRole::Admin]);

        $this->artisan('users:create-admin')
            ->expectsOutputToContain('An Admin account already exists.')
            ->assertFailed();

        $this->assertSame(1, User::query()->where('role', UserRole::Admin)->count());
    }

    public function test_validates_email_and_password_confirmation(): void
    {
        $this->artisan('users:create-admin')
            ->expectsQuestion('Name', 'Admin')
            ->expectsQuestion('Email', 'not-an-email')
            ->expectsQuestion('Password', 'Str0ng!Pass#2026')
            ->expectsQuestion('Confirm Password', 'mismatch')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
