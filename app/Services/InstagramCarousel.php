<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use App\Models\ClientMetaConnection;

/**
 * The ordered list is a prefix of the saved media. Only the first "ready"
 * children have been confirmed, so a retry resumes at the first unfinished step.
 *
 * @phpstan-type Progress array{carousel: 1, revision: string, connection: ?string, children: list<string>, ready: int, parent: ?string, poll_until: ?int}
 */
final class InstagramCarousel
{
    public const CHILD_TIMEOUT = 35;

    public const PARENT_TIMEOUT = 20;

    public const STATUS_TIMEOUT = 7;

    public const DEADLINE_MINUTES = 30;

    /** @var Progress */
    private array $progress;

    private bool $finished = false;

    public function __construct(
        private readonly ClientContentPublication $target,
        private readonly ClientContentItem $item,
    ) {
        $this->progress = $this->validatedProgress($target->remote_ids ?? [
            'carousel' => 1,
            'connection' => null,
            'revision' => self::revision($target, $item),
            'children' => [],
            'ready' => 0,
            'parent' => null,
            'poll_until' => null,
        ]);
    }

    public static function applies(ClientContentPublication $target, ClientContentItem $item): bool
    {
        if ($target->platform !== 'instagram') {
            return false;
        }

        // A single legacy ID is already a parent. Keep the existing ready/confirm path.
        return $target->remote_ids !== null
            ? ! array_is_list($target->remote_ids) || count($target->remote_ids) !== 1
            : $item->format === 'feed' && count($item->media) > 1;
    }

    private static function revision(ClientContentPublication $target, ClientContentItem $item): string
    {
        return hash('sha256', json_encode([
            $target->id, $target->platform, $target->account_id, $item->client_id, $item->id,
            $item->format, $item->platforms, $item->caption, $item->proposed_at?->getTimestamp(),
            array_column($item->media, 'path'), array_column($item->media, 'mime'),
        ], JSON_THROW_ON_ERROR));
    }

    public function matches(ClientContentPublication $target, ClientContentItem $item): bool
    {
        return $this->progress['revision'] === self::revision($target, $item);
    }

    /**
     * Validate the saved JSON before resuming a carousel or persisting its next step.
     *
     * @param  array<array-key, mixed>  $state
     * @return Progress
     */
    private function validatedProgress(array $state): array
    {
        $total = count($this->item->media);
        if ($this->item->format !== 'feed' || $total < 2 || $total > 10 ||
            ! in_array('instagram', $this->item->platforms, true) ||
            array_diff(array_column($this->item->media, 'mime'), ['image/jpeg'])) {
            throw new MetaPublicationException('Use 2 to 10 JPEG images for an Instagram carousel.');
        }

        $connection = $state['connection'] ?? null;
        $revision = self::revision($this->target, $this->item);
        $children = $state['children'] ?? null;
        $ready = $state['ready'] ?? null;
        if (($state['carousel'] ?? null) !== 1 || ($state['revision'] ?? null) !== $revision ||
            ! is_array($children) || ! array_is_list($children) || count($children) > $total ||
            ! is_int($ready) || $ready < 0 || $ready > count($children) ||
            ($connection === null ? $children !== [] : ! is_string($connection)) ||
            ! array_key_exists('parent', $state) || ($state['parent'] !== null && $ready !== $total) ||
            ! array_key_exists('poll_until', $state) || ($state['poll_until'] !== null && ! is_int($state['poll_until']))) {
            throw new MetaPublicationException('The Instagram carousel changed. Review the content before scheduling again.');
        }

        $children = array_map(self::containerId(...), $children);
        $parent = $state['parent'] === null ? null : self::containerId($state['parent']);
        $ids = $parent === null ? $children : [...$children, $parent];
        if (count(array_unique($ids)) !== count($ids)) {
            throw new MetaPublicationException('Instagram returned duplicate carousel container IDs.');
        }

        return [
            'carousel' => 1,
            'connection' => $connection,
            'revision' => $revision,
            'children' => $children,
            'ready' => $ready,
            'parent' => $parent,
            'poll_until' => $state['poll_until'],
        ];
    }

    private static function containerId(mixed $id): string
    {
        if (! is_string($id) || ! ctype_digit($id)) {
            throw new MetaPublicationException('Invalid Instagram carousel container ID.');
        }

        return $id;
    }

    public function verifyConnection(ClientMetaConnection $connection): void
    {
        // The encrypted credential changes on reconnection, even for the same profile.
        $identity = hash('sha256', $connection->getKey().':'.$connection->getRawOriginal('access_token'));
        $this->progress['connection'] ??= $identity;
        if ($this->progress['connection'] !== $identity) {
            throw new MetaPublicationException('The Meta connection changed. Check the account before scheduling again.');
        }
    }

    /** @return list<string> */
    public function childIds(): array
    {
        return $this->progress['children'];
    }

    public function stage(): string
    {
        if ($this->finished) {
            return 'publish';
        }
        if ($this->progress['parent'] !== null) {
            return 'parent_status';
        }
        if (count($this->progress['children']) < count($this->item->media)) {
            return 'child_create';
        }

        return $this->progress['ready'] < count($this->item->media) ? 'child_status' : 'parent_create';
    }

    public function index(): ?int
    {
        return match ($this->stage()) {
            'child_create' => count($this->progress['children']),
            'child_status' => $this->progress['ready'],
            default => null,
        };
    }

    public function requiredSeconds(): int
    {
        return match ($this->stage()) {
            'child_create' => self::CHILD_TIMEOUT,
            'parent_create' => self::PARENT_TIMEOUT,
            'parent_status' => self::STATUS_TIMEOUT + 7, // Reserve the final publish request.
            default => self::STATUS_TIMEOUT,
        };
    }

    public function checkDeadline(): void
    {
        if ($this->target->started_at === null || $this->target->started_at->lessThanOrEqualTo(now()->subMinutes(self::DEADLINE_MINUTES)) ||
            ($this->progress['poll_until'] !== null && now()->timestamp > $this->progress['poll_until'])) {
            throw new MetaPublicationException('Instagram did not finish preparing '.$this->subject().' in time. Check the media before scheduling again.', diagnostics: ['deadline_reached' => true]);
        }
    }

    public function subject(): string
    {
        $index = $this->index();

        return $index === null ? 'the carousel' : 'image '.($index + 1).' of '.count($this->item->media);
    }

    public function finished(): bool
    {
        return $this->finished;
    }

    /** Perform one request. False means the same container needs a later status check. */
    public function advance(MetaContentPublisher $publisher, string $token, int $timeout): bool
    {
        $stage = $this->stage();
        if ($stage === 'child_create') {
            $this->progress['children'][] = $publisher->createCarouselChild(
                $this->target, $this->item, $token, count($this->progress['children']), $timeout
            );
        } elseif ($stage === 'parent_create') {
            $this->progress['parent'] = $publisher->createCarouselParent(
                $this->target, $this->item, $token, $this->progress['children'], $timeout
            );
        } else {
            $parent = $this->progress['parent'];
            $id = $parent ?? $this->progress['children'][$this->progress['ready']];
            $status = $publisher->carouselStatus($id, $token, $this->subject());
            if ($status === 'IN_PROGRESS') {
                $this->progress['poll_until'] ??= now()->addMinutes(5)->getTimestamp();
                $this->target->remote_ids = $this->progress;

                return false;
            }
            if ($status === 'PUBLISHED' && $parent !== null) {
                $this->target->remote_ids = [$parent];
                throw new MetaPublicationException('This carousel has already been published.', uncertain: true, diagnostics: ['container_status' => 'PUBLISHED']);
            }
            if ($status !== 'FINISHED') {
                throw match ($status) {
                    'EXPIRED' => new MetaPublicationException('The Instagram container for '.$this->subject().' expired. Review the carousel before scheduling again.', diagnostics: ['container_status' => 'EXPIRED']),
                    'PUBLISHED' => new MetaPublicationException('A carousel image has already been published. Check Instagram.'),
                    default => new MetaPublicationException('Instagram did not confirm the carousel status.', retryable: true),
                };
            }
            $this->progress['poll_until'] = null;
            if ($parent !== null) {
                $this->finished = true;
                $this->target->remote_ids = [$parent];

                return true;
            }
            $this->progress['ready']++;
        }

        $this->progress = $this->validatedProgress($this->progress);
        $this->target->remote_ids = $this->progress;

        return true;
    }
}
