<?php

namespace App\Services\QStash;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Throwable;

final class QStashSignatureVerifier
{
    public function assertConfigured(): void
    {
        if (QStashConfiguration::webhookIssues() !== []) {
            throw new QStashException('configuration', 'Webhook configuration unavailable.');
        }
    }

    public function verify(#[\SensitiveParameter] string $signature, #[\SensitiveParameter] string $body, QStashEndpoint $endpoint = QStashEndpoint::Tasks): bool
    {
        $this->assertConfigured();
        $callback = $endpoint->destination();
        $keys = [config('services.qstash.current_signing_key'), config('services.qstash.next_signing_key')];

        if (strlen($signature) > 4096 || ! preg_match('/\A[\w-]+\.[\w-]+\.[\w-]{43}\z/', $signature)) {
            return false;
        }

        foreach ($keys as $key) {
            try {
                $claims = JWT::decode($signature, new Key($key, 'HS256'));
            } catch (SignatureInvalidException) {
                continue;
            } catch (Throwable) {
                return false;
            }

            $digest = JWT::urlsafeB64Encode(hash('sha256', $body, true));

            return ($claims->iss ?? null) === 'Upstash'
                && ($claims->sub ?? null) === $callback
                && is_int($claims->exp ?? null)
                && is_int($claims->nbf ?? null)
                && is_string($claims->body ?? null)
                && (hash_equals($digest, $claims->body) || hash_equals($digest.'=', $claims->body));
        }

        return false;
    }
}
