<?php

namespace App\Http\Controllers;

use App\Services\QStash\QStashConfiguration;
use App\Services\QStash\QStashEndpoint;
use App\Services\QStash\QStashException;
use App\Services\QStash\QStashMessage;
use App\Services\QStash\QStashSignatureVerifier;
use App\Services\QStash\QStashTaskDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use stdClass;
use Throwable;

class QStashWebhookController extends Controller
{
    public function __invoke(Request $request, QStashSignatureVerifier $verifier, QStashTaskDelivery $delivery): JsonResponse
    {
        if (! QStashConfiguration::accepts($request, QStashEndpoint::Tasks)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $body = $request->getContent();
        if (strlen($body) > 4096) {
            return response()->json(['message' => 'Payload too large.'], 413);
        }

        try {
            $headers = $request->headers->all('Upstash-Signature');
            if (! $verifier->verify(count($headers) === 1 ? $headers[0] : '', $body)) {
                return response()->json(['message' => 'Invalid signature.'], 401);
            }

            try {
                $payload = json_decode($body, false, 8, JSON_THROW_ON_ERROR);
                if (! $payload instanceof stdClass || $request->getContentTypeFormat() !== 'json'
                    || $request->query->count() !== 0 || $request->files->count() !== 0) {
                    return $this->reject();
                }
                $message = QStashMessage::fromArray(get_object_vars($payload));
            } catch (JsonException|QStashException) {
                return $this->reject();
            }

            $delivery->receive($message);

            return response()->json(['message' => 'Acknowledged.']);
        } catch (QStashException $exception) {
            if ($exception->reason === 'invalid_task') {
                return $this->reject();
            }

            if ($exception->reason === 'configuration') {
                Log::error('QStash webhook configuration unavailable.');
            }
        } catch (Throwable) {
            Log::error('QStash webhook processing failed.');
        }

        return response()->json(['message' => 'Task unavailable.'], 503);
    }

    private function reject(): JsonResponse
    {
        return response()->json(['message' => 'Invalid task.'], 489, ['Upstash-NonRetryable-Error' => 'true']);
    }
}
