<?php

namespace App\Services\QStash;

use App\Models\PublicationTask;
use App\PublicationTaskStatus;

interface QStashExecutionHandler
{
    public function supports(string $action): bool;

    /** Return the persisted task disposition, independently of the Meta publication status. */
    public function handle(PublicationTask $task): PublicationTaskStatus;
}
