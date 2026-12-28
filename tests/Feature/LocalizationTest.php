<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    public function test_indonesian_auth_password_and_validation_messages_are_human_readable(): void
    {
        App::setLocale('id');

        $this->assertSame('Email atau kata sandi tidak cocok.', __('auth.failed'));
        $this->assertSame('Kata sandi Anda telah direset.', __('passwords.reset'));
        $this->assertSame('Profil berhasil diperbarui.', __('Profile updated.'));
        $this->assertSame('Draft berhasil disimpan.', __('Draft saved.'));
        $this->assertSame('Publikasi otomatis berhasil dijadwalkan.', __('Automatic publication scheduled.'));

        $validator = Validator::make(
            ['password' => 'rahasia123', 'password_confirmation' => 'berbeda123'],
            ['password' => ['required', 'confirmed']],
        );

        $this->assertTrue($validator->fails());
        $message = $validator->errors()->first('password');
        $this->assertSame('Konfirmasi kata sandi tidak cocok.', $message);
        $this->assertStringNotContainsString('validation.', $message);
    }

    public function test_english_fallback_files_are_published(): void
    {
        App::setLocale('en');

        $this->assertStringNotContainsString('validation.', __('validation.confirmed', ['attribute' => 'password']));
        $this->assertStringNotContainsString('passwords.', __('passwords.reset'));
        $this->assertStringNotContainsString('auth.', __('auth.failed'));
    }
}
