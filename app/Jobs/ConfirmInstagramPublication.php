<?php

namespace App\Jobs;

use App\Models\ClientContentPublication;
use App\Services\ConfirmInstagramPublicationAction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ConfirmInstagramPublication implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 20;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $publicationId) {}

    public function uniqueId(): string
    {
        return (string) $this->publicationId;
    }

    public function handle(ConfirmInstagramPublicationAction $action): void
    {
        ClientContentPublication::confirmationLock($this->publicationId)->get(fn () => $action->handle($this->publicationId));
    }
}
