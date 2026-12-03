<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Contracts\RefInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentIndex;
use OpenApi\Specification\ComponentKey;
use OpenApi\Specification\ComponentName;
use OpenApi\Specification\LocatedHolders;
use OpenApi\Utils\JsonPointer;
use OpenApi\Utils\PipeInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;

/**
 * Resolves FQCN-based $ref values to JSON Reference paths.
 *
 * A $ref that looks like a FQCN is looked up by its `ComponentKey`, in the bucket the ref points
 * into, and rewritten into the proper #/components/... path. A `Schema\Ref` adds its qualifiers
 * to the key. A ref that is neither a known class nor a pointer to an existing component is
 * reported, and so is one whose key names more than one component, once per place it is written.
 * A ref to another document, such as a URL or a file, is left as it is.
 *
 * @implements PipeInterface<Specification>
 */
class Refs implements PipeInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __invoke(mixed $payload): mixed
    {
        $classSchemas = array_filter($payload->schemas, static fn (OA\Schema $schema): bool => $schema->getClassReflector() instanceof \ReflectionClass);
        foreach ($classSchemas as $schema) {
            $this->mergeAllOf($schema);
        }

        $index = $payload->buildComponentIndex();

        // keys first: a qualified Schema\Ref loses its qualifiers when collapsed into its string
        $this->resolveFQCNRefs($payload, $index);
        $this->resolveRefRefs($payload);

        // deduplicate once every ref carries its final value: a FQCN and the component
        // pointer added by Augmenter\Inheritance name the same schema but differ as strings
        foreach ($classSchemas as $schema) {
            $this->dedupAllOfRefs($schema);
        }

        $this->resolveDiscriminatorMappings($payload, $index);
        $this->resolveAllOfPropertyRefs($payload);

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Resolve;
    }

    protected function resolveRefRefs(Specification $specification): void
    {
        $specification->getWalker()->eachRef(function (RefInterface $attribute): void {
            $attribute->setRef($attribute->getRefValue());
        });
    }

    protected function resolveFQCNRefs(Specification $specification, ComponentIndex $index): void
    {
        /** @var list<array{AttributeInterface, string, array<string, string>}> $reports the attribute the ref is written on, the message and its context */
        $reports = [];

        $specification->getWalker()->eachRef(function (RefInterface $attribute, AttributeInterface $writtenOn) use ($index, &$reports): void {
            $ref = $attribute->getRefValue();
            if (!is_string($ref)) {
                return;
            }

            if (str_starts_with($ref, '#/')) {
                if ($this->isDangling($ref, $index)) {
                    $reports[] = [$writtenOn, 'Reference "{ref}" points to no component', ['ref' => $ref]];
                }

                return;
            }

            $key = $attribute->getRefKey();
            if (!$key instanceof ComponentKey) {
                return;
            }

            $bucket = $this->bucketFor($attribute);

            $pointer = $this->pointerForKey($key, $bucket, $index);
            if ($pointer !== null) {
                $attribute->setRef($pointer);

                return;
            }

            $matches = $index->findAllByKey($key, $bucket);
            if (count($matches) > 1) {
                $names = array_map(static fn (AttributeInterface $component): string => ComponentName::of($component) ?? '(unnamed)', $matches);
                $reports[] = [$writtenOn, 'Reference "{ref}" is ambiguous, it names several {bucket} ({names})', [
                    'ref' => (string) $key,
                    'bucket' => $bucket,
                    'names' => implode(', ', $names),
                    'hint' => 'reference one by name',
                ]];

                return;
            }

            $named = $this->pointerFor((string) $key, $index);
            $reports[] = [$writtenOn, 'Reference "{ref}" matches no component', [
                'ref' => (string) $key,
                ...($named !== null ? ['hint' => "a component of that name exists, use \"{$named}\""] : []),
            ]];
        });

        if ($reports === []) {
            return;
        }

        // a ref copied with its holder is reported once per place it was written
        $holders = new LocatedHolders($specification);
        $reported = [];
        foreach ($reports as [$writtenOn, $message, $context]) {
            $at = $holders->locatedFor($writtenOn);
            $key = $message . json_encode($context) . $holders->location($writtenOn);
            if (!isset($reported[$key])) {
                $reported[$key] = true;
                $this->logger?->error($message, [...$context, 'at' => $at]);
            }
        }
    }

    /**
     * A pointer into a component bucket whose component does not exist.
     *
     * Pointers anywhere else are not checked, and neither are security schemes: the walker makes a
     * pointer for each scheme a requirement names.
     */
    protected function isDangling(string $ref, ComponentIndex $index): bool
    {
        $segments = explode('/', $ref);
        if (count($segments) < 4 || $segments[1] !== 'components' || $segments[2] === 'securitySchemes'
            || !in_array($segments[2], ComponentName::BUCKETS, true)) {
            return false;
        }

        return !$index->find(JsonPointer::ref('components', $segments[2], JsonPointer::decode($segments[3]))) instanceof AttributeInterface;
    }

    /**
     * The bucket a ref on this attribute points into.
     *
     * A media type shortcut's ref is its schema's.
     */
    protected function bucketFor(AttributeInterface $attribute): string
    {
        return match (true) {
            $attribute instanceof OA\Response => 'responses',
            $attribute instanceof OA\Parameter => 'parameters',
            $attribute instanceof OA\RequestBody => 'requestBodies',
            $attribute instanceof OA\Header => 'headers',
            $attribute instanceof OA\Link => 'links',
            $attribute instanceof OA\Example => 'examples',
            $attribute instanceof OA\PathItem => 'pathItems',
            $attribute instanceof OA\Callback => 'callbacks',
            $attribute instanceof OA\Security\Scheme => 'securitySchemes',
            default => 'schemas',
        };
    }

    /**
     * The pointer to the one named component a key names in a bucket, if there is one.
     */
    protected function pointerForKey(ComponentKey $key, string $bucket, ComponentIndex $index): ?string
    {
        $component = $index->findByKey($key, $bucket);
        $name = $component instanceof AttributeInterface ? ComponentName::of($component) : null;

        return $name !== null ? JsonPointer::ref('components', $bucket, $name) : null;
    }

    /**
     * The pointer to the component a bare name matches, if there is one.
     */
    protected function pointerFor(string $name, ComponentIndex $index): ?string
    {
        foreach (ComponentName::BUCKETS as $bucket) {
            $pointer = JsonPointer::ref('components', $bucket, $name);
            if ($index->find($pointer) instanceof AttributeInterface) {
                return $pointer;
            }
        }

        return null;
    }

    protected function resolveDiscriminatorMappings(Specification $specification, ComponentIndex $index): void
    {
        $specification->getWalker()->eachSchema(function (OA\Schema $schema) use ($index): void {
            if (!$schema->discriminator instanceof OA\Discriminator || $schema->discriminator->mapping === null) {
                return;
            }

            foreach ($schema->discriminator->mapping as $value => $type) {
                if (str_starts_with($type, '#/')) {
                    continue;
                }
                $pointer = $this->pointerForKey(new ComponentKey($type), 'schemas', $index);
                if ($pointer !== null) {
                    $schema->discriminator->mapping[$value] = $pointer;
                }
            }
        });
    }

    /**
     * Adjust refs pointing to schema properties that got merged into `allOf` during inheritance processing.
     */
    protected function resolveAllOfPropertyRefs(Specification $specification): void
    {
        $candidates = [];

        $specification->getWalker()->visit(OA\Schema::class, function (OA\Schema $schema) use (&$candidates): void {
            if ($schema->allOf !== null && $schema->properties === null) {
                foreach ($schema->allOf as $index => $allOf) {
                    if ($allOf instanceof OA\Schema && $allOf->properties !== null) {
                        $name = ComponentName::of($schema);
                        if ($name !== null) {
                            $candidates[$name] = $index;
                        }
                    }
                }
            }
        });

        $specification->getWalker()->eachRef(static function (RefInterface $attribute) use ($candidates): void {
            preg_match('/#\/components\/schemas\/([^\/]+)\/(properties\/.+)/', (string) $attribute->getRefValue(), $matches);

            if (count($matches) !== 3) {
                return;
            }

            // the captured name is escaped, `$candidates` is keyed by the raw one
            $name = JsonPointer::decode($matches[1]);
            $path = $matches[2];
            if (array_key_exists($name, $candidates)) {
                $index = $candidates[$name];
                // `$path` is copied through as captured — it is already-escaped tokens plus separators
                $attribute->setRef(JsonPointer::ref('components', 'schemas', $name, 'allOf', (string) $index) . '/' . $path);
            }
        });
    }

    /**
     * Wraps a schema's own properties in an `allOf` entry of their own, where it has `allOf` refs.
     *
     * The output is then a pure `allOf` composition.
     */
    protected function mergeAllOf(OA\Schema $schema): void
    {
        if ($schema->allOf === null || !$schema->properties) {
            return;
        }

        $schema->allOf[] = new OA\Schema(type: 'object', properties: $schema->properties);
        $schema->properties = null;
    }

    protected function dedupAllOfRefs(OA\Schema $schema): void
    {
        if (!$schema->allOf) {
            return;
        }

        $unique = [];
        foreach ($schema->allOf as $ii => $allOf) {
            $ref = $allOf->getRefValue();
            if (is_string($ref)) {
                if (isset($unique[$ref])) {
                    continue;
                }
                $unique[$ref] = $allOf;
            } else {
                $unique[$ii] = $allOf;
            }
        }
        $schema->allOf = array_values($unique);
    }
}
