<?php

declare(strict_types=1);

namespace Nvl\Comments\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Nvl\Comments\Exceptions\CommentBatchReadException;
use Nvl\Comments\Relations\TextColumnComparison;
use Nvl\Comments\Services\CommentModelRegistry;
use Nvl\Support\Owners\OwnerBatch;
use Nvl\Support\Owners\OwnerIdentity;

/** Reloads finite owners through canonical host scopes before package SQL. */
final readonly class CommentBatchOwnerAdmission
{
    /** Canonically admit complete input with one scoped reload per concrete class. */
    public function admit(OwnerBatch $input): OwnerBatch
    {
        $groups = [];
        foreach ($input->identities() as $index => $identity) {
            $owner = $input->owners()[$index];
            $this->assertPrototype($owner);
            CommentTargetIdentifier::canonical($owner);
            $groups[$identity->model][] = $identity->id;
        }
        $loaded = [];
        foreach ($groups as $class => $ids) {
            $prototype = new $class;
            $query = $this->scope($prototype->newQuery()->useWritePdo()->withoutEagerLoads());
            $query->where(function (Builder $keys) use ($prototype, $ids): void {
                foreach ($ids as $id) {
                    $keys->orWhere(function (Builder $key) use ($prototype, $id): void {
                        if ($prototype->getKeyType() === 'int') {
                            $key->whereKey(CommentTargetIdentifier::lookupKey($prototype, $id));
                        } else {
                            self::exact($key, $prototype->getQualifiedKeyName(), $id);
                        }
                    });
                }
            });
            foreach ($query->get() as $owner) {
                $identity = OwnerIdentity::fromModel($owner);
                $loaded[$identity->type][$identity->id] = $owner;
            }
        }
        $canonical = [];
        foreach ($input->identities() as $identity) {
            $canonical[] = $loaded[$identity->type][$identity->id]
                ?? throw new CommentBatchReadException('A Comment batch owner is absent, deleted or outside the active host scope.');
        }

        return OwnerBatch::fromModels($canonical);
    }

    /** Reject declared/effective connection or table drift without resolving foreign storage. */
    public function assertPrototype(Model $owner): void
    {
        $prototype = new ($owner::class);
        $comments = CommentModelRegistry::newInstance();
        if (($prototype->getConnectionName() !== null && $owner->getConnectionName() !== $prototype->getConnectionName())
            || ($owner->getConnectionName() !== null && $owner->getConnectionName() !== $prototype->getConnection()->getName())
            || $prototype->getTable() !== $owner->getTable()
            || $prototype->getConnection() !== $comments->getConnection()
            || $owner->getConnection() !== $comments->getConnection()
            || $owner->getKeyName() !== $prototype->getKeyName()
            || $owner->isDirty($owner->getKeyName())
            || $owner->getRawOriginal($owner->getKeyName()) !== $owner->getKey()) {
            throw new CommentBatchReadException('Comment owners must retain their canonical table, connection and key.');
        }
    }

    /**
     * Retain canonical host query scoping.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public function scope(Builder $query): Builder
    {
        return $query;
    }

    /**
     * Apply byte-exact textual identity equality with bound values.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     */
    public static function exact(Builder $query, string $column, string $value): void
    {
        $connection = $query->getModel()->getConnection();
        $wrapped = TextColumnComparison::text($connection->getQueryGrammar()->wrap($column), $connection->getDriverName());
        $expression = TextColumnComparison::value($wrapped, $connection->getDriverName());
        $query->whereRaw($expression, [$value, $value]);
    }
}
