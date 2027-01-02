<?php

namespace App\Http\Controllers;

use App\Services\QStash\QStashConfiguration;
use App\Services\QStash\QStashEndpoint;
use App\Services\QStash\QStashRecovery;
use App\Services\QStash\QStashSignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

final class QStashRecoveryController extends Controller
{
    public function __invoke(Request $request, QStashSignatureVerifier $verifier, QStashRecovery $recovery): JsonResponse
    {
        if (! $recovery->enabled() || ! QStashConfiguration::accepts($request, QStashEndpoint::Recovery)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        try {
            $body = $request->getContent();
            $headers = $request->headers->all('Upstash-Signature');
            if (strlen($body) > 64 || count($headers) !== 1 || ! $verifier->verify($headers[0], $body, QStashEndpoint::Recovery)) {
                return response()->json(['message' => 'Invalid signature.'], 401);
            }
            if ($request->getContentTypeFormat() !== 'json' || $body !== '{}'
                || $request->query->count() || $request->files->count()) {
                return response()->json(['message' => 'Invalid recovery request.'], 400);
            }

            Cache::lock('qstash:recovery', 60)->get(function () use ($headers, $recovery): void {
                $key = 'qstash:recovery:'.hash('sha256', $headers[0]);
                if (! Cache::has($key)) {
                    $recovery->run();
                    Cache::put($key, true, 3600);
                    QStashEndpoint::Recovery->markHealthy();
                }
            });

            return response()->json(['message' => 'Acknowledged.']);
        } catch (Throwable) {
            Log::error('QStash recovery unavailable.');

            return response()->json(['message' => 'Recovery unavailable.'], 503);
        }
    }
}
