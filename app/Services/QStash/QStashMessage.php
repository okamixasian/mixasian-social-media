<?php

namespace App\Services\QStash;

use Illuminate\Support\Str;

final readonly class QStashMessage
{
    private const PUBLICATION_ACTIONS = [
        'publish', 'schedule_facebook', 'confirm_instagram', 'confirm_facebook', 'apply_facebook_cover', 'renew_schedule',
    ];

    private const GLOBAL_ACTIONS = ['sync_insights', 'recover_publication_tasks'];

    private function __construct(
        public string $taskId,
        public string $action,
        public int $version,
        public ?int $publicationId,
    ) {}

    /** @param array<string, mixed> $payload */
    public static function fromArray(#[\SensitiveParameter] array $payload): self
    {
        $task = $payload['task_id'] ?? null;
        $action = $payload['action'] ?? null;
        $version = $payload['version'] ?? null;
        $publication = $payload['publication_id'] ?? null;
        $global = in_array($action, self::GLOBAL_ACTIONS, true);

        if (array_diff_key($payload, array_flip(['task_id', 'action', 'version', 'publication_id'])) !== []
            || ! is_string($task) || ! Str::isUuid($task) || ! preg_match('/-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $task)
            || ! is_int($version) || $version < 1
            || (! $global && ! in_array($action, self::PUBLICATION_ACTIONS, true))
            || ($global ? $publication !== null : ! is_int($publication) || $publication < 1)) {
            throw new QStashException('invalid_payload', 'Invalid QStash task identity, action, publication or version.');
        }

        return new self(strtolower($task), $action, $version, $publication);
    }

    /** @return array{task_id: string, action: string, version: int, publication_id?: int} */
    public function toArray(): array
    {
        $payload = ['task_id' => $this->taskId, 'action' => $this->action, 'version' => $this->version];
        if ($this->publicationId !== null) {
            $payload['publication_id'] = $this->publicationId;
        }

        return $payload;
    }

    public function deduplicationId(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }
}
