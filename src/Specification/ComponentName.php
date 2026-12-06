<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Specification;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;

/**
 * The name a component is filed under in its bucket.
 *
 * The compiler and `ComponentIndex` both need this, and used to answer it separately. Their
 * answers had drifted apart: a link with no `link` compiled under its `operationId` while the
 * index recorded no name at all, so the component shipped under a name no `$ref` could reach.
 * Asking one place makes "compiled as X" and "resolvable as X" the same statement.
 *
 * Each component type belongs to exactly one bucket, so the type is enough to identify the
 * field — no bucket has to be passed in and mismatched.
 */
class ComponentName
{
    /**
     * Every `components` bucket, named as both the `Specification` property holding it and the
     * segment a `$ref` to it carries.
     *
     * `pathItems` doubles as the `paths` source: a `PathItem` without a name is path-bound and is
     * not a component.
     */
    public const BUCKETS = ['schemas', 'responses', 'parameters', 'requestBodies', 'headers', 'securitySchemes', 'links', 'examples', 'pathItems', 'mediaTypes', 'callbacks'];

    /**
     * Every component type, and the bucket it is filed under.
     *
     * In the order of `BUCKETS`, which lists the same buckets for callers that only want the names.
     *
     * @var array<class-string<AttributeInterface>, string>
     */
    public const TYPES = [
        OA\Schema::class => 'schemas',
        OA\Response::class => 'responses',
        OA\Parameter::class => 'parameters',
        OA\RequestBody::class => 'requestBodies',
        OA\Header::class => 'headers',
        OA\Security\Scheme::class => 'securitySchemes',
        OA\Link::class => 'links',
        OA\Example::class => 'examples',
        OA\PathItem::class => 'pathItems',
        OA\MediaType::class => 'mediaTypes',
        OA\Callback::class => 'callbacks',
    ];

    /**
     * The name, or null when the component has none and cannot be referenced.
     *
     * One field on every type, `component`. The historic per-type spellings — `schema`,
     * `parameter`, `request`, `securityScheme` — alias onto it in their constructors, and are
     * read as a fallback for a value set after construction, which the constructor never sees. The
     * ones that are also a nesting key — `response`, `header`, `link`, `example` — cannot:
     * the object does not know at construction whether it is nested. This is only ever asked
     * of an item in a root bucket, where it is not nested, so here the historic field *is* the
     * component name and is read as a fallback. `normalise()` writes the same answer into
     * `component` once per build, which is where the spelling is reported as deprecated.
     */
    public static function of(AttributeInterface $item): ?string
    {
        if (!self::isComponentType($item)) {
            return null;
        }

        return $item->component ?? self::inferred($item)[1];
    }

    /**
     * The constructor field a missing name is reported against, for diagnostics.
     */
    public static function keyField(AttributeInterface $item): ?string
    {
        return self::of($item) === null && !self::isComponentType($item) ? null : 'component';
    }

    /**
     * The bucket a component of this type is filed under, or null when the type is not a component.
     */
    public static function bucketOf(AttributeInterface $item): ?string
    {
        foreach (self::TYPES as $class => $bucket) {
            if ($item instanceof $class) {
                return $bucket;
            }
        }

        return null;
    }

    /**
     * Whether the type can carry a component name at all.
     */
    public static function isComponentType(AttributeInterface $item): bool
    {
        return self::bucketOf($item) !== null;
    }

    /**
     * Fill `component` on every root component that still spells its name the historic way.
     *
     * `response`, `header`, `link` and `example` are the nesting key when the attribute is
     * nested and the component name when it is not, and the object cannot tell the two apart
     * at construction — nesting is structural, and a nested attribute never reaches a root
     * slot. Here it has: anything in a root bucket is a component, so its historic field is the
     * component name and aliases across. The one inference that reads a value field —
     * `Parameter::$name` — lives here for the same reason. So do the constructor-aliased
     * spellings, for a value assigned after construction.
     *
     * Runs before the resolver builds the first `ComponentIndex`, and again after the hybrid
     * bridge adds classic-derived attributes; only the first pass reports the spelling as
     * deprecated, since the bridge's callers never wrote it. A `Specification` that never
     * passes through here — hand-built and compiled directly — still keys correctly, because
     * `of()` reads the same fallback; it only misses the deprecation notice.
     */
    public static function normalise(Specification $specification, bool $deprecate): void
    {
        foreach (self::BUCKETS as $bucket) {
            foreach ($specification->{$bucket} as $item) {
                if (!self::isComponentType($item) || $item->component !== null) {
                    continue;
                }

                [$field, $value] = self::inferred($item);
                if ($value === null) {
                    continue;
                }

                if ($field !== null && $deprecate) {
                    trigger_deprecation('zircote/swagger-php', '6.12', '`%s` is deprecated as the component name of %s and will be removed in 8.0; use `component`', $field, $item::class);
                }

                $item->component = $value;
            }
        }
    }

    /**
     * What `component` falls back to: the historic spelling, or a parameter's `name`.
     *
     * The parameter's `name` is the one inference that reads a value field. The constructors alias the
     * spellings that can only be the name, so those are only found here when assigned later. The
     * field name is reported when the spelling is deprecated, and is null for the inference,
     * which is not. A schema used to fall back to its title; nothing relied on it, and an
     * unnamed schema is better reported than silently named.
     *
     * @return array{string|null, string|null} [field, value]
     */
    protected static function inferred(AttributeInterface $item): array
    {
        return match (true) {
            $item instanceof OA\Response => ['response', $item->response === null ? null : (string) $item->response],
            $item instanceof OA\Header => ['header', $item->header],
            $item instanceof OA\Link => ['link', $item->link],
            $item instanceof OA\Example => ['example', $item->example],
            $item instanceof OA\Schema => ['schema', $item->schema],
            $item instanceof OA\RequestBody => ['request', $item->request],
            $item instanceof OA\Security\Scheme => ['securityScheme', $item->securityScheme],
            $item instanceof OA\Parameter => $item->parameter !== null ? ['parameter', $item->parameter] : [null, $item->name],
            default => [null, null],
        };
    }
}
