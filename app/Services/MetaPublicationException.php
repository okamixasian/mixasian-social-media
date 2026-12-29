<?php

namespace App\Services;

use RuntimeException;

class MetaPublicationException extends RuntimeException
{
    /** @param array<string, int|string|bool|null> $diagnostics */
    public function __construct(
        string $message,
        public readonly bool $retryable = false,
        public readonly bool $uncertain = false,
        public readonly array $diagnostics = [],
    ) {
        parent::__construct($message);
    }
}
