<?php

namespace App\Services\QStash;

final readonly class QStashPublishResult
{
    public function __construct(
        public string $messageId,
        public bool $deduplicated,
    ) {}
}
