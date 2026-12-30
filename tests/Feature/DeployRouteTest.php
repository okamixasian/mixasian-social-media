<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class DeployRouteTest extends TestCase
{
    #[DataProvider('invalidConfiguredTokens')]
    public function test_returns_403_when_deploy_token_config_is_missing_empty_or_non_string(mixed $configuredToken, string $query): void
    {
        config(['app.deploy_token' => $configuredToken]);

        $response = $this->get('/_deploy/clear'.$query);

        $response->assertForbidden();
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidConfiguredTokens(): array
    {
        return [
            'null config' => [null, '?token=secret'],
            'empty config' => ['', '?token='],
            'boolean true config with truthy query' => [true, '?token=1'],
        ];
    }

    #[DataProvider('invalidQueryTokens')]
    public function test_returns_403_when_query_token_is_missing_invalid_or_non_string(string $query): void
    {
        config(['app.deploy_token' => 'secret-token']);

        $response = $this->get('/_deploy/clear'.$query);

        $response->assertForbidden();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidQueryTokens(): array
    {
        return [
            'missing query token' => [''],
            'wrong query token' => ['?token=wrong-token'],
            'array query token' => ['?token[]=secret-token'],
        ];
    }

    public function test_returns_404_for_unknown_deploy_commands_when_authorized(): void
    {
        config(['app.deploy_token' => 'secret-token']);

        $response = $this->get('/_deploy/unknown?token=secret-token');

        $response->assertNotFound();
    }

    public function test_runs_allowed_deploy_command_and_escapes_output_when_authorized(): void
    {
        config(['app.deploy_token' => 'secret-token']);

        Artisan::shouldReceive('call')
            ->once()
            ->with('optimize:clear', []);

        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("done <script>alert('xss')</script>");

        $response = $this->get('/_deploy/clear?token=secret-token');

        $response->assertOk();
        $content = $response->getContent();
        $this->assertIsString($content);
        $this->assertStringContainsString('&lt;script&gt;', $content);
        $this->assertStringNotContainsString("<script>alert('xss')</script>", $content);
    }

    public function test_returns_409_when_another_deploy_command_holds_the_lock(): void
    {
        config(['app.deploy_token' => 'secret-token']);

        $lockPath = storage_path('framework/cache/deploy.lock');
        if (! is_dir(dirname($lockPath))) {
            mkdir(dirname($lockPath), 0755, true);
        }

        $handle = fopen($lockPath, 'c+');
        $this->assertNotFalse($handle);
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));

        try {
            $response = $this->get('/_deploy/clear?token=secret-token');

            $response->assertStatus(409);
            $response->assertSee('Perintah deploy lain sedang berjalan');
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function test_returns_escaped_error_details_when_artisan_command_fails(): void
    {
        config(['app.deploy_token' => 'secret-token']);

        Artisan::shouldReceive('call')
            ->once()
            ->with('optimize:clear', []);

        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("cleared\n");

        Artisan::shouldReceive('call')
            ->once()
            ->with('config:cache', [])
            ->andThrow(new RuntimeException('boom <unsafe>'));

        $response = $this->get('/_deploy/optimize?token=secret-token');

        $response->assertStatus(500);
        $content = $response->getContent();
        $this->assertIsString($content);
        $this->assertStringContainsString('ERROR pada [config:cache]', $content);
        $this->assertStringContainsString('&lt;unsafe&gt;', $content);
        $this->assertStringNotContainsString('<unsafe>', $content);
    }

    #[DataProvider('granularCacheCommands')]
    public function test_runs_granular_cache_deploy_commands_when_authorized(string $routeCommand, string $artisanCommand): void
    {
        config(['app.deploy_token' => 'secret-token']);

        Artisan::shouldReceive('call')
            ->once()
            ->with($artisanCommand, []);

        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("ok\n");

        $response = $this->get("/_deploy/{$routeCommand}?token=secret-token");

        $response->assertOk();
        $response->assertSee($artisanCommand);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function granularCacheCommands(): array
    {
        return [
            'config-cache' => ['config-cache', 'config:cache'],
            'route-cache' => ['route-cache', 'route:cache'],
            'event-cache' => ['event-cache', 'event:cache'],
            'view-cache' => ['view-cache', 'view:cache'],
        ];
    }
}
