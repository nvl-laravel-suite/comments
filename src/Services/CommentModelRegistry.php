<?php

declare(strict_types=1);

namespace Nvl\Comments\Services;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Nvl\Comments\Exceptions\InvalidCommentMutationException;
use Nvl\Comments\Models\Comment;
use Nvl\Support\Models\ConfiguredModelResolver;
use Nvl\Support\OwnerRegistry;
use ReflectionClass;
use ReflectionMethod;

/**
 * Resolves the one configured Comment extension through the shared native model identity.
 *
 * @api
 */
final class CommentModelRegistry
{
    /** @var class-string<Comment>|null */
    private ?string $definition = null;

    private bool $validated = false;

    /** Retain deployment configuration and the shared identity registry. */
    public function __construct(
        private readonly Repository $configuration,
        private readonly OwnerRegistry $identities,
    ) {}

    /**
     * Resolve and freeze the concrete Comment class.
     *
     * @internal
     *
     * @return class-string<Comment>
     */
    public function prepare(): string
    {
        if ($this->definition !== null) {
            return $this->definition;
        }
        $configured = $this->configuration->get('nvl-comments.models.comment', Comment::class);
        if (! is_string($configured) || ! is_a($configured, Model::class, true) || ! is_a($configured, Comment::class, true)
            || ! (new ReflectionClass($configured))->isInstantiable()) {
            throw new InvalidArgumentException('Comment model configuration must name a concrete Comment subclass.');
        }
        $class = (new ConfiguredModelResolver)->resolve($configured, Comment::class);
        $this->identities->registerReplacement('comments.comments', Comment::class, $class);

        return $this->definition = $class;
    }

    /** Validate native capabilities after Laravel installs Eloquent's dispatcher.
     * @return class-string<Comment>
     */
    public function commentClass(): string
    {
        $class = $this->prepare();
        if (! $this->validated) {
            $this->assertCapabilities(new $class, new Comment);
            $this->validated = true;
        }

        return $class;
    }

    /**
     * Resolve the immutable model from native framework entry points.
     *
     * @internal
     *
     * @return class-string<Comment>
     */
    public static function modelClass(): string
    {
        return Container::getInstance()->make(self::class)->commentClass();
    }

    /**
     * Construct the exact configured class without retaining a request-scoped model.
     *
     * @internal
     */
    public static function newInstance(): Comment
    {
        $class = Container::getInstance()->make(self::class)->commentClass();

        return new $class;
    }

    /**
     * Persist a package-authored attribute map under the exact source assignment.
     *
     * @internal
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function create(array $attributes): Comment
    {
        $model = self::newInstance();
        if (! $model->forceFill($attributes)->save()) {
            throw new InvalidCommentMutationException('The comment could not be created.');
        }

        return $model;
    }

    /**
     * Create the canonical configured query.
     *
     * @internal
     *
     * @return Builder<Comment>
     */
    public static function query(): Builder
    {
        return self::newInstance()->newQuery();
    }

    /** Validate required casts, canonical query hooks, and native UUID identity. */
    private function assertCapabilities(Comment $configured, Comment $base): void
    {
        foreach ($base->getCasts() as $attribute => $cast) {
            if (($configured->getCasts()[$attribute] ?? null) !== $cast) {
                throw new InvalidArgumentException('Configured models must retain required package casts.');
            }
        }
        foreach (['save', 'delete', 'increment', 'decrement', 'incrementQuietly', 'decrementQuietly', 'incrementOrDecrement', 'incrementEach', 'decrementEach', 'incrementEachQuietly', 'decrementEachQuietly', 'incrementOrDecrementEach', 'newQueryForRestoration', 'newQuery', 'newModelQuery', 'registerGlobalScopes', 'newEloquentBuilder', 'newInstance', 'newFromBuilder', 'getConnection'] as $method) {
            if ((new ReflectionMethod($configured, $method))->getDeclaringClass()->getName()
                !== (new ReflectionMethod($base, $method))->getDeclaringClass()->getName()) {
                throw new InvalidArgumentException('Configured models must retain canonical query and persistence hooks.');
            }
        }
        if ($configured->getKeyName() !== $base->getKeyName() || $configured->getKeyType() !== 'string' || $configured->getIncrementing()) {
            throw new InvalidArgumentException('Configured models must retain native UUID identity.');
        }
    }
}
