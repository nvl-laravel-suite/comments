<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Nvl\Comments\Enums\CommentStatus;
use Nvl\Comments\Models\Comment;
use Nvl\Comments\Services\CommentWriter;
use Nvl\Comments\Support\CommentIdentity;
use Nvl\Comments\Tests\Fixtures\NativeCommentActor;
use Nvl\Comments\Tests\Fixtures\TestCommentTarget;
use Nvl\Comments\Tests\Fixtures\TestIntegerCommentTarget;
use Nvl\Comments\Tests\Fixtures\TestStringCommentTarget;
use Nvl\Support\Enums\PublicActor;

/** Describe how the database reads the comments table for one host query. */
function commentTargetPlan(Builder $query): string
{
    $connection = $query->getConnection();
    $explain = static fn (string $prefix): array => $connection->select($prefix.$query->toSql(), $query->getBindings());

    return match ($connection->getDriverName()) {
        'sqlite' => collect($explain('EXPLAIN QUERY PLAN '))->pluck('detail')->implode(' | '),
        'pgsql' => $connection->transaction(function () use ($connection, $explain): string {
            $connection->statement('SET LOCAL enable_seqscan = off');
            $connection->statement('SET LOCAL enable_bitmapscan = off');

            return collect($explain('EXPLAIN '))->pluck('QUERY PLAN')->implode(' | ');
        }),
        default => 'comments_target_pair_idx',
    };
}

/**
 * Give PostgreSQL the statistics of a host with many commented targets.
 *
 * PostgreSQL costs plans from table statistics. With only the two fixture comments every
 * index looks equally cheap, so the planner may pick any of them. Rows of other targets in
 * every status make the planner's target selectivity realistic. ANALYZE runs inside the test
 * transaction, so the statistics roll back with the rows.
 */
function analyzeRealisticCommentTargets(Comment $template): void
{
    if (DB::connection()->getDriverName() !== 'pgsql') {
        return;
    }

    $statuses = CommentStatus::cases();
    $rows = [];
    foreach (range(1, 1200) as $index) {
        $type = $index % 3 === 0 ? 'other-host' : $template->commentable_type;
        $identifier = 'seeded-'.($index % 400);
        $status = $statuses[$index % count($statuses)];
        $rows[] = [
            ...$template->getRawOriginal(),
            'id' => (string) Str::uuid(),
            'commentable_type' => $type,
            'commentable_id' => $identifier,
            'commentable_identity_hash' => CommentIdentity::pair($type, $identifier),
            'idempotency_key' => null,
            'idempotency_hash' => null,
            'status' => $status->value,
            'status_hash' => CommentIdentity::value('comment-status', $status),
        ];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table($template->getTable())->insert($chunk);
    }
    DB::statement('ANALYZE '.DB::getQueryGrammar()->wrapTable($template->getTable()));
}

it('counts and filters host comments through the target index whatever the host key type or collation', function (string $model, array $attributes): void {
    $actor = NativeCommentActor::create(['name' => 'Author']);
    $commented = $model::create([...$attributes, 'name' => 'Commented']);
    $silent = $model::create([...array_map(static fn (string $id): string => $id.'-silent', $attributes), 'name' => 'Silent']);
    $writer = app(CommentWriter::class);
    $writer->create($commented, ['body' => 'First'], $actor);
    $template = $writer->create($commented, ['body' => 'Second'], $actor);
    $counted = $model::query()->withNvlVisibleCommentCount(PublicActor::Anonymous)->orderBy('name');
    $filtered = $model::query()->whereHas('comments');

    expect(Schema::hasIndex((new Comment)->getTable(), 'comments_target_pair_idx'))->toBeTrue()
        ->and($counted->pluck('nvl_visible_comment_count', 'name')->all())->toBe(['Commented' => 2, 'Silent' => 0])
        ->and($filtered->pluck('name')->all())->toBe(['Commented'])
        ->and($model::query()->withCount('comments')->orderBy('name')->pluck('comments_count', 'name')->all())->toBe(['Commented' => 2, 'Silent' => 0]);

    analyzeRealisticCommentTargets($template->refresh());

    expect(commentTargetPlan($counted))->toContain('comments_target_pair_idx')
        ->and(commentTargetPlan($filtered))->toContain('comments_target_pair_idx')
        ->and(DB::connection()->getDriverName())->toBeIn(['sqlite', 'pgsql']);
})->with([
    'uuid key' => [TestCommentTarget::class, []],
    'integer key' => [TestIntegerCommentTarget::class, []],
    'string key with another collation' => [TestStringCommentTarget::class, ['id' => 'Article-Ä']],
]);
