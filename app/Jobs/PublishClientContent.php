<?php

namespace App\Jobs;

use App\Services\ProcessClientContentPublication;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PublishClientContent implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const QUEUE = 'content-publishing';

    public int $tries = 1;

    public int $timeout = 80;

    public int $uniqueFor = 180;

    public function __construct(
        public readonly int $publicationId,
        public readonly int $contentId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->publicationId;
    }

    public function handle(ProcessClientContentPublication $processor): void
    {
        $processor->handle($this->publicationId, $this->contentId, $this->timeout);
    }
}
