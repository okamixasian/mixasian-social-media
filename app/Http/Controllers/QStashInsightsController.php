<?php

namespace App\Http\Controllers;

use App\Services\InsightSync;
use App\Services\QStash\QStashConfiguration;
use App\Services\QStash\QStashEndpoint;
use App\Services\QStash\QStashSignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

final class QStashInsightsController extends Controller
{
    public function __invoke(Request $request, QStashSignatureVerifier $verifier, InsightSync $sync): JsonResponse
    {
        if (! $sync->enabled() || ! QStashConfiguration::accepts($request, QStashEndpoint::Insights)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        try {
            if (! $sync->ready()) {
                return response()->json(['message' => 'Insight sync unavailable.'], 503);
            }

            $body = $request->getContent();
            $headers = $request->headers->all('Upstash-Signature');
            if (strlen($body) > 64 || count($headers) !== 1 || ! $verifier->verify($headers[0], $body, QStashEndpoint::Insights)) {
                return response()->json(['message' => 'Invalid signature.'], 401);
            }
            if ($request->getContentTypeFormat() !== 'json' || $body !== '{}'
                || $request->query->count() || $request->files->count()) {
                return response()->json(['message' => 'Invalid insight request.'], 400);
            }

            $sync->run(hash('sha256', $headers[0]));

            return response()->json(['message' => 'Acknowledged.']);
        } catch (Throwable) {
            Log::error('QStash insight sync unavailable.');

            return response()->json(['message' => 'Insight sync unavailable.'], 503);
        }
    }
}
