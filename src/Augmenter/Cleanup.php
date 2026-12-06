<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Contracts\RefInterface;
use OpenApi\Resolver;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentName;
use OpenApi\Utils\Config;
use OpenApi\Utils\JsonPointer;
use OpenApi\Utils\PipeInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;

/**
 * Removes unreferenced components from the specification.
 *
 * Iterates multiple times to catch nested dependencies (a schema only
 * referenced by another unused schema should also be removed).
 *
 * A component whose meta value under the configured `metaKey` is `false` is kept, referenced or
 * not, and so is what it references. Setting the value back to `true`
 * makes it a candidate for removal again.
 *
 * Removal is reported once per run, as a notice with the count and the switch that turns it
 * off; the components themselves are listed at debug level. A response component named by a
 * status code is also reported on its own, as a warning, because it is a response that was
 * meant to nest into an operation.
 *
 * A component the `Resolver` added, marked `true` under `Resolver::class` in its meta, was not
 * declared by anyone: the resolver asked for it ahead of knowing whether the document would use it.
 * It counts as referenced only when something else reaches it, directly or through other such
 * components, so two that reference only each other go too, and so does one that references
 * itself. One that is not reached is removed even with removal disabled, and listed at debug
 * level only. Marked `false` under `metaKey`, it is kept like any other.
 *
 * @implements PipeInterface<Specification>
 */
class Cleanup implements PipeInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    protected const MAX_ITERATIONS = 10;

    /** @var list<AttributeInterface> the components removed so far, in removal order */
    protected array $removed = [];

    /** @var list<AttributeInterface> the components the resolver added that were removed so far, in removal order */
    protected array $dropped = [];

    public function __construct(
        #[Config('Enables/disables removal of unreferenced components.')]
        protected bool $enabled = true,
        #[Config('The meta key that keeps a component: one whose meta value under it is <code>false</code> is not removed.')]
        protected string $metaKey = self::class,
    ) {
    }

    public function __invoke(mixed $payload): mixed
    {
        $settled = false;
        try {
            for ($pass = 0; $pass < self::MAX_ITERATIONS && !$settled; ++$pass) {
                $settled = !$this->cleanup($payload);
            }
        } finally {
            // taken and cleared, so the next build starts empty, also after one that threw
            [$removed, $dropped] = [$this->removed, $this->dropped];
            [$this->removed, $this->dropped] = [[], []];
        }

        foreach ($dropped as $item) {
            $this->logger?->debug('{subject} is unreferenced, removed', ['subject' => $item, 'hint' => 'only the resolver asked for it', 'at' => $item]);
        }

        if ($removed !== []) {
            $count = count($removed);
            $this->logger?->notice('{count} unreferenced {components} removed', [
                'count' => $count,
                'components' => $count === 1 ? 'component' : 'components',
                'hint' => 'set cleanup.enabled to false to keep ' . ($count === 1 ? 'it' : 'them'),
            ]);
            foreach ($removed as $item) {
                $this->logger?->debug('{subject} is unreferenced, removed', ['subject' => $item, 'at' => $item]);
            }
        }

        if (!$settled) {
            $this->logger?->warning('Components cleanup stopped after {passes} passes, some unused components may remain', ['passes' => self::MAX_ITERATIONS]);
        }

        return null;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function setMetaKey(string $metaKey): static
    {
        $this->metaKey = $metaKey;

        return $this;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Reduce;
    }

    /**
     * A ref counts when something other than a component the resolver added holds it. A component
     * the resolver added counts only once it is referenced that way, directly or through others
     * like it, so two that reference only each other, or one that references itself, still go.
     */
    protected function cleanup(Specification $specification): bool
    {
        // what the resolver added, by ref; kept or unnamed ones are references like any other
        $added = [];
        foreach (ComponentName::BUCKETS as $bucket) {
            foreach ($specification->{$bucket} as $item) {
                $name = ComponentName::of($item);
                if ($name !== null && $item->getMeta(Resolver::class) === true && $item->getMeta($this->metaKey) !== false) {
                    $added[JsonPointer::ref('components', $bucket, $name)][] = $item;
                }
            }
        }

        if (!$this->enabled && $added === []) {
            return false;
        }

        $usedRefs = [];
        $collect = static function (RefInterface $attribute) use (&$usedRefs): void {
            $ref = $attribute->getRefValue();
            if ($ref !== null) {
                $usedRefs[$ref] = true;
            }
        };

        $walker = $specification->getWalker();
        $walker->eachRefOutside(array_merge(...array_values($added)), $collect);

        $reached = [];
        do {
            $next = array_diff_key(array_intersect_key($added, $usedRefs), $reached);
            foreach ($next as $ref => $items) {
                $reached[$ref] = true;
                foreach ($items as $item) {
                    $walker->eachRefIn($item, $collect);
                }
            }
        } while ($next !== []);

        $removed = false;
        foreach (ComponentName::BUCKETS as $bucket) {
            if ($this->removeUnused($specification, $bucket, $usedRefs)) {
                $removed = true;
            }
        }

        return $removed;
    }

    /**
     * A component with no name is left alone: nothing can reference it, so "unreferenced"
     * says nothing about whether it is wanted. The compiler reports it instead. A component
     * marked to be kept is left alone too. With removal disabled, only what the resolver added goes.
     *
     * @param array<string, true> $usedRefs
     */
    protected function removeUnused(Specification $specification, string $bucket, array $usedRefs): bool
    {
        $removed = false;
        foreach ($specification->{$bucket} as $index => $item) {
            $name = ComponentName::of($item);
            $ref = $name !== null ? JsonPointer::ref('components', $bucket, $name) : null;
            if ($ref === null || isset($usedRefs[$ref]) || $item->getMeta($this->metaKey) === false) {
                continue;
            }

            if ($item->getMeta(Resolver::class) === true) {
                $this->dropped[] = $item;
                unset($specification->{$bucket}[$index]);
                $removed = true;
            } elseif ($this->enabled) {
                if ($item instanceof OA\Response && preg_match(OA\Response::STATUS_CODE_PATTERN, $name) === 1) {
                    // a response that failed to nest; removing it is right, but not silently
                    $this->logger?->warning('{subject} is a component named after a status code, removed', [
                        'subject' => $item,
                        'hint' => 'it was most likely meant to nest into an operation',
                        'at' => $item,
                    ]);
                }
                $this->removed[] = $item;
                unset($specification->{$bucket}[$index]);
                $removed = true;
            }
        }
        if ($removed) {
            $specification->{$bucket} = array_values($specification->{$bucket});
        }

        return $removed;
    }
}
