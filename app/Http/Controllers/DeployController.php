<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;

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
            'optimize' => [
                ['optimize:clear', []],
                ['optimize', []],
            ],
        ];

        if (! array_key_exists($command, $allowedCommands)) {
            abort(404, 'Perintah tidak dikenali.');
        }

        $output = '';
        foreach ($allowedCommands[$command] as [$artisanCmd, $params]) {
            Artisan::call($artisanCmd, $params);
            $output .= Artisan::output();
        }

        return response('<pre>'.e($output).'</pre>', 200);
    }
}
