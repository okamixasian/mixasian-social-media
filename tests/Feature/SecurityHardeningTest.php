<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Services\ClientContentFiles;
use App\Services\ClientMetaSession;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function enableRemoteDisk(): void
    {
        Storage::fake('r2');
        config([
            'filesystems.media_disk' => 'r2',
            'filesystems.disks.r2' => [
                'driver' => 's3',
                'key' => 'test-key',
                'secret' => 'test-secret',
                'region' => 'auto',
                'bucket' => 'mixasian-test',
                'url' => 'https://media.mixasian.test',
                'endpoint' => 'https://account.r2.cloudflarestorage.com',
                'use_path_style_endpoint' => true,
            ],
            'inertia.ssr.enabled' => false,
        ]);
    }

    public function test_team_member_cannot_delete_existing_client_media_via_failed_remote_store_or_update(): void
    {
        $this->enableRemoteDisk();
        $client = Client::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $member = User::factory()->create(['role' => UserRole::Team]);
        $member->assignedClients()->attach($client);

        $image = UploadedFile::fake()->image('existing.jpg', 100, 100);
        $bytes = file_get_contents($image->getPathname());
        $size = strlen($bytes);
        $existingPath = "client-content/{$client->id}/existing/photo.jpg";
        Storage::disk('r2')->put($existingPath, $bytes);

        $client->contentItems()->create([
            'user_id' => $admin->id,
            'title' => 'Existing item',
            'format' => 'feed',
            'platforms' => ['instagram'],
            'media' => [['path' => $existingPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg']],
        ]);

        $draft = $client->contentItems()->create([
            'user_id' => $member->id,
            'title' => 'Member draft',
            'format' => 'feed',
            'platforms' => ['instagram'],
            'media' => [['path' => "client-content/{$client->id}/draft/photo.jpg", 'name' => 'draft.jpg', 'mime' => 'image/jpeg']],
        ]);

        $this->actingAs($member)
            ->post(route('clients.content.store', $client), [
                'title' => 'Attempted delete',
                'format' => 'feed',
                'platforms' => ['instagram'],
                'slot' => '2020-01-01 00:00',
                'remote_media' => [['path' => $existingPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => $size]],
            ])
            ->assertSessionHasErrors('media.0');

        Storage::disk('r2')->assertExists($existingPath);

        $this->actingAs($member)
            ->patch(route('clients.content.update', [$client, $draft]), [
                'title' => 'Attempted delete on update',
                'format' => 'feed',
                'platforms' => ['instagram'],
                'remote_media' => [['path' => $existingPath, 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => $size]],
            ])
            ->assertSessionHasErrors('media.0');

        Storage::disk('r2')->assertExists($existingPath);
    }

    public function test_presigned_upload_reservation_is_single_use_and_bound_to_user(): void
    {
        $this->enableRemoteDisk();
        $client = Client::factory()->create(['is_active' => true]);
        $uploader = User::factory()->create(['role' => UserRole::Team]);
        $other = User::factory()->create(['role' => UserRole::Team]);
        $uploader->assignedClients()->attach($client);
        $other->assignedClients()->attach($client);

        $image = UploadedFile::fake()->image('photo.jpg', 100, 100);
        $bytes = file_get_contents($image->getPathname());
        $size = strlen($bytes);
        $path = "client-content/{$client->id}/batch/photo.jpg";
        Storage::disk('r2')->put($path, $bytes);

        app(ClientContentFiles::class)->registerPresignedUpload($client, $uploader->id, $path);

        // Another team member cannot claim uploader's presigned path.
        $this->actingAs($other)
            ->post(route('clients.content.store', $client), [
                'title' => 'Stolen upload',
                'format' => 'feed',
                'platforms' => ['instagram'],
                'remote_media' => [['path' => $path, 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => $size]],
            ])
            ->assertSessionHasErrors('media.0');

        Storage::disk('r2')->assertExists($path);

        // Original uploader consumes reservation on save.
        $this->actingAs($uploader)
            ->post(route('clients.content.store', $client), [
                'title' => 'Valid upload',
                'format' => 'feed',
                'platforms' => ['instagram'],
                'remote_media' => [['path' => $path, 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => $size]],
            ])
            ->assertSessionHasNoErrors();

        // Reservation cannot be reused by a second item.
        $this->actingAs($uploader)
            ->post(route('clients.content.store', $client), [
                'title' => 'Reused upload',
                'format' => 'feed',
                'platforms' => ['instagram'],
                'remote_media' => [['path' => $path, 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => $size]],
            ])
            ->assertSessionHasErrors('media.0');

        Storage::disk('r2')->assertExists($path);
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Outsider',
            'email' => 'outsider@example.com',
            'password' => 'StrongPass!1234',
            'password_confirmation' => 'StrongPass!1234',
        ])->assertNotFound();
    }

    public function test_security_headers_are_applied_globally(): void
    {
        $response = $this->get('/login');

        $response
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self' https://www.facebook.com");
    }

    public function test_production_csp_report_only_allows_wasm_and_blob_workers(): void
    {
        $this->app->instance('env', 'production');

        $response = $this->get('/login');
        $csp = (string) $response->headers->get('Content-Security-Policy-Report-Only');

        $this->assertStringContainsString("'wasm-unsafe-eval'", $csp);
        $this->assertStringContainsString("worker-src 'self' blob:", $csp);
    }

    public function test_password_reset_request_endpoint_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => 'nobody@example.com'])
                ->assertStatus(302);
        }

        $this->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertTooManyRequests();
    }

    public function test_meta_session_rejects_legacy_serialized_or_malformed_choices(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create();

        $this->actingAs($user)
            ->withSession([ClientMetaSession::KEY => [
                'client_id' => $client->id,
                'user_id' => $user->id,
                'expires_at' => now()->addMinutes(10)->timestamp,
                'eligible_choices' => Crypt::encrypt([['facebook_page_id' => '123']]),
            ]]);

        $request = request();
        $request->setLaravelSession(session()->driver());
        $request->setUserResolver(fn () => $user);

        $this->assertNull(app(ClientMetaSession::class)->selection($request, $client));
    }

    public function test_invalid_appearance_cookie_falls_back_to_dark(): void
    {
        $response = $this->withUnencryptedCookie('appearance', "dark\\';alert(1)//")
            ->get('/login');

        $response->assertOk();
        $this->assertStringContainsString("const appearance = 'dark';", $response->getContent());
    }

    public function test_updating_password_cycles_remember_token_and_deletes_other_database_sessions(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        DB::table('sessions')->insert([
            'id' => 'other-device-session',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'OtherBrowser',
            'payload' => base64_encode('[]'),
            'last_activity' => time(),
        ]);

        $this->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password-123!',
                'password_confirmation' => 'new-password-123!',
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotSame('old-remember-token', $user->refresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session']);
    }
}
