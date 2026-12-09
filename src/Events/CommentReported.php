<?php

declare(strict_types=1);

namespace Nvl\Comments\Events;

use Nvl\Comments\Services\CommentActor;
use Nvl\Support\Contracts\DomainEvent;

/**
 * Announces a durable report for moderation consumers.
 *
 * @api
 */
final class CommentReported implements DomainEvent
{
    /** @var array{type: ?string, id: ?string, system: bool} */
    public readonly array $actor;

    public function __construct(
        public readonly string $commentId,
        public readonly string $reportId,
        CommentActor $actor,
        public readonly int $schemaVersion = 1,
    ) {
        $this->actor = ['type' => $actor->type, 'id' => $actor->id, 'system' => $actor->system];
    }

    /** Return the immutable event payload schema version. */
    public function schemaVersion(): int
    {
        return $this->schemaVersion;
    }
}
