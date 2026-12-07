<?php

declare(strict_types=1);

namespace Nvl\Comments\Support;

use Nvl\Comments\Enums\CommentStatus;

/**
 * Applies the configured review status of an edit or restoration without overriding moderation.
 *
 * @internal
 */
final class CommentReviewStatus
{
    /**
     * Resolve the status a comment has after its content or lifecycle changes.
     *
     * Only an approved comment takes the configured `nvl-comments.moderation.{$key}` status.
     * Every other status is awaiting or carries a moderator decision that only moderation
     * changes, so an author cannot clear a rejection or approve unreviewed content by editing.
     *
     * @param  'edited_status'|'restored_status'  $key
     */
    public static function afterChange(CommentStatus $current, string $key): CommentStatus
    {
        if ($current !== CommentStatus::Approved) {
            return $current;
        }

        $configured = config("nvl-comments.moderation.{$key}", CommentStatus::Pending->value);

        return (is_string($configured) ? CommentStatus::tryFrom($configured) : null) ?? CommentStatus::Pending;
    }

    private function __construct() {}
}
