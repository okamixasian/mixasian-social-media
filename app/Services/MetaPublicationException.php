<?php

namespace App\Services;

use RuntimeException;

class MetaPublicationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $retryable = false,
        public readonly bool $uncertain = false,
    ) {
        parent::__construct($message);
    }
}
