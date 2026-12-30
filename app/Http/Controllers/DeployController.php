<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeployController extends Controller
{
    public function __invoke(Request $request, string $command): Response
    {
        $token = config('app.deploy_token');
        $providedToken = $request->query('token');

        // Tolak akses jika token kosong, bukan string, atau tidak cocok
        if (! is_string($token) || $token === '' || ! is_string($providedToken) || ! hash_equals($token, $providedToken)) {
            abort(403, 'Akses ditolak.');
        }

        // Daftar perintah yang diizinkan (whitelist)
        $allowedCommands = [
            'migrate' => [['migrate', []]],
            // 'storage-link' => [['storage:link', []]],
            'clear' => [['optimize:clear', []]],
            'config-cache' => [['config:cache', []]],
            'route-cache' => [['route:cache', []]],
            'event-cache' => [['event:cache', []]],
            'view-cache' => [['view:cache', []]],
            'optimize' => [
                ['optimize:clear', []],
                ['config:cache', []],
                ['event:cache', []],
                ['route:cache', []],
                ['view:cache', []],
            ],
        ];

        if (! array_key_exists($command, $allowedCommands)) {
            abort(404, 'Perintah tidak dikenali.');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $lockPath = storage_path('framework/cache/deploy.lock');
        $lockDir = dirname($lockPath);
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }

        $lockHandle = @fopen($lockPath, 'c+');
        if ($lockHandle === false || ! flock($lockHandle, LOCK_EX | LOCK_NB)) {
            if (is_resource($lockHandle)) {
                fclose($lockHandle);
            }

            return response('<pre>'.e('Perintah deploy lain sedang berjalan. Tunggu beberapa detik lalu coba lagi.').'</pre>', 409);
        }

        $output = '';
        $currentCommand = '';

        try {
            foreach ($allowedCommands[$command] as [$artisanCmd, $params]) {
                $currentCommand = $artisanCmd;
                $output .= ">>> {$artisanCmd}\n";
                Artisan::call($artisanCmd, $params);
                $output .= Artisan::output();
            }

            if ($command !== 'migrate' && function_exists('opcache_reset')) {
                @opcache_reset();
            }

            return response('<pre>'.e($output).'</pre>', 200);
        } catch (Throwable $exception) {
            Log::error('Deploy command failed.', [
                'deploy_command' => $command,
                'artisan_command' => $currentCommand,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            $output .= "\nERROR pada [{$currentCommand}]: {$exception->getMessage()}\n";

            return response('<pre>'.e($output).'</pre>', 500);
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }
}
