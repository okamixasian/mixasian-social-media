<?php

namespace App\Services\QStash;

use DateRangeError;
use DateTimeInterface;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use stdClass;

final class QStashClient
{
    public function isEnabled(): bool
    {
        try {
            $this->configuration();

            return true;
        } catch (QStashException) {
            return false;
        }
    }

    public function publish(QStashMessage $message, int $retries = 0): QStashPublishResult
    {
        return $this->register($message, $retries);
    }

    public function publishAt(QStashMessage $message, DateTimeInterface $at, int $retries = 0): QStashPublishResult
    {
        return $this->register($message, $retries, $at);
    }

    private function register(QStashMessage $message, int $retries, ?DateTimeInterface $at = null): QStashPublishResult
    {
        $config = $this->configuration();
        $headers = $this->headers($message, $retries, $at, $config['max_delay_days']);
        $response = $this->request($config, 'registration', '/v2/publish/'.$config['callback_url'], $headers, $message->toArray());

        return $this->receipt($response->status(), $this->registrationBody($response));
    }

    /**
     * @param  array<string, array{message: QStashMessage, at: ?DateTimeInterface}>  $entries
     * @return array<string, QStashPublishResult|QStashException>
     */
    public function publishBatch(array $entries, ?float $timeoutSeconds = null): array
    {
        $config = $this->configuration();
        $payload = [];
        foreach ($entries as $entry) {
            $payload[] = [
                'destination' => $config['callback_url'],
                'headers' => ['Content-Type' => 'application/json', ...$this->headers($entry['message'], 0, $entry['at'], $config['max_delay_days'], allowDue: true)],
                'body' => json_encode($entry['message']->toArray(), JSON_THROW_ON_ERROR),
            ];
        }

        $response = $this->request($config, 'registration', '/v2/batch', [], $payload, $timeoutSeconds);
        $status = $response->status();
        $rows = $this->registrationBody($response);
        // Only a complete JSON array preserves the association with request positions.
        if (! is_array($rows) || count($rows) !== count($entries)) {
            throw $this->invalidResponse($status, 'registration');
        }

        $results = [];
        $seen = [];
        foreach (array_keys($entries) as $index => $id) {
            $row = $rows[$index];
            if ($row instanceof stdClass && is_string($row->error ?? null) && trim($row->error) !== ''
                && ! property_exists($row, 'messageId') && ! property_exists($row, 'deduplicated')) {
                $results[$id] = new QStashException('registration_error', 'The provider rejected this message.', $status);

                continue;
            }

            // An ID repeated on a malformed row also makes the other receipt ambiguous.
            $messageId = $row->messageId ?? null;
            if (is_string($messageId)) {
                if (isset($seen[$messageId])) {
                    $results[$seen[$messageId]] = $results[$id] = $this->invalidResponse($status, 'registration');

                    continue;
                }
                $seen[$messageId] = $id;
            }

            try {
                $results[$id] = $this->receipt($status, $row);
            } catch (QStashException $error) {
                $results[$id] = $error;
            }
        }

        return $results;
    }

    /** @return array<string,string> */
    private function headers(QStashMessage $message, int $retries, ?DateTimeInterface $at, int $maxDelayDays, bool $allowDue = false): array
    {
        if ($retries < 0) {
            throw new QStashException('invalid_payload', 'Delivery retries cannot be negative.');
        }

        $headers = [
            'Upstash-Deduplication-Id' => $message->deduplicationId(),
            'Upstash-Retries' => (string) $retries,
        ];
        if ($at !== null) {
            try {
                $timestamp = $at->getTimestamp();
            } catch (DateRangeError) {
                throw new QStashException('invalid_time', 'The delivery time is invalid.');
            }

            $now = now()->getTimestamp();
            if ($timestamp <= $now) {
                // An earlier claim may become due while gathering the rest of a batch.
                if ($allowDue) {
                    return $headers;
                }

                throw new QStashException('invalid_time', 'Choose a future delivery time.');
            }
            if ($timestamp - $now > $maxDelayDays * 86400) {
                throw new QStashException('renewal_required', 'The requested delay requires schedule renewal.');
            }

            $headers['Upstash-Not-Before'] = (string) $timestamp;
        }

        return $headers;
    }

    private function registrationBody(Response $response): mixed
    {
        if (! in_array($response->status(), [200, 201], true)) {
            throw $this->invalidResponse($response->status(), 'registration');
        }

        // Preserve the distinction between JSON arrays and objects with numeric keys.
        return json_decode($response->body());
    }

    private function receipt(int $status, mixed $body): QStashPublishResult
    {
        if (! $body instanceof stdClass || isset($body->error)
            || ! $this->validMessageId($body->messageId ?? null)
            || (property_exists($body, 'deduplicated') && ! is_bool($body->deduplicated))) {
            throw $this->invalidResponse($status, 'registration');
        }

        return new QStashPublishResult($body->messageId, $body->deduplicated ?? false);
    }

    public function cancel(string $messageId, ?float $timeoutSeconds = null): void
    {
        if (! $this->validMessageId($messageId)) {
            throw new QStashException('invalid_payload', 'Invalid QStash message ID.');
        }

        $response = $this->request($this->configuration(), 'cancellation', '/v2/messages/'.$messageId, timeoutSeconds: $timeoutSeconds);
        if ($response->status() !== 202 || $response->json('cancelled') !== 1 || $response->json('error') !== null) {
            throw $this->invalidResponse($response->status(), 'cancellation');
        }
    }

    private function validMessageId(mixed $id): bool
    {
        return is_string($id) && strlen($id) <= 255 && preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9._~-]*\z/', $id) === 1;
    }

    /** @return array{url: string, callback_url: string, token: string, max_delay_days: int, connect_timeout: int, request_timeout: int} */
    private function configuration(): array
    {
        if (! QStashConfiguration::enabled() || QStashConfiguration::clientIssues() !== []) {
            throw new QStashException('configuration', 'Check the QStash integration settings.');
        }

        return [
            'url' => rtrim(config('services.qstash.url'), '/'),
            'callback_url' => config('services.qstash.callback_url'),
            'token' => config('services.qstash.token'),
            'max_delay_days' => config('services.qstash.max_delay_days'),
            'connect_timeout' => config('services.qstash.connect_timeout'),
            'request_timeout' => config('services.qstash.request_timeout'),
        ];
    }

    /**
     * @param  array{url: string, token: string, connect_timeout: int, request_timeout: int}  $config
     * @param  'registration'|'cancellation'  $operation
     * @param  array<string, string>  $headers
     * @param  array<array-key, mixed>  $payload
     */
    private function request(
        #[\SensitiveParameter] array $config,
        string $operation,
        string $path,
        array $headers = [],
        array $payload = [],
        ?float $timeoutSeconds = null,
    ): Response {
        $http = Http::acceptJson()->asJson()->withToken($config['token'])
            ->withoutRedirecting()->connectTimeout(min($config['connect_timeout'], $timeoutSeconds ?? INF))
            ->timeout(min($config['request_timeout'], $timeoutSeconds ?? INF))->withHeaders($headers);

        try {
            $response = $operation === 'registration'
                ? $http->post($config['url'].$path, $payload)
                : $http->delete($config['url'].$path);
        } catch (ConnectionException|TransferException $error) {
            $timeout = preg_match('/cURL error 28\b|timed? out|timeout/i', $error->getMessage());
            throw new QStashException(
                $timeout ? 'timeout' : 'connection_failure',
                $timeout ? 'QStash request timed out.' : 'Could not reach QStash.',
                uncertainOperation: $operation,
            );
        } catch (HttpClientException) {
            throw new QStashException('invalid_response', 'Could not confirm the QStash response.', uncertainOperation: $operation);
        }

        if ($response->successful()) {
            return $response;
        }

        $status = $response->status();
        [$reason, $message] = match ($status) {
            400, 412, 413, 422 => ['invalid_payload', 'QStash rejected the message.'],
            401 => ['authentication_failure', 'QStash authentication failed.'],
            403 => ['authorization_failure', 'QStash denied the request.'],
            404 => $operation === 'cancellation'
                ? ['message_not_found', 'Message not found. It may have already been delivered.']
                : ['invalid_endpoint', 'QStash publication endpoint not found.'],
            410 => $operation === 'cancellation'
                ? ['message_unavailable', 'The QStash message is no longer available.']
                : ['invalid_endpoint', 'QStash publication endpoint is no longer available.'],
            429 => ['rate_limited', 'QStash rate limit reached.'],
            408, 504 => ['timeout', 'QStash request timed out.'],
            default => $response->serverError()
                ? ['provider_unavailable', 'QStash is unavailable.']
                : ['invalid_response', 'Unexpected QStash response.'],
        };

        $uncertain = in_array($reason, ['timeout', 'provider_unavailable', 'invalid_response', 'message_not_found', 'message_unavailable'], true);
        throw new QStashException($reason, $message, $status, $uncertain ? $operation : null);
    }

    private function invalidResponse(int $status, string $operation): QStashException
    {
        return new QStashException('invalid_response', "Could not confirm QStash {$operation}.", $status, $operation);
    }
}
