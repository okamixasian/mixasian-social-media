<?php

namespace App\Services\QStash;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

final class QStashException extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?string $uncertainOperation = null,
    ) {
        parent::__construct($message);
    }
}
