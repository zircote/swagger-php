<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\ComponentNamer;
use OpenApi\Contracts\AttributeInterface;
use OpenApi\Contracts\ComponentNamerAwareInterface;
use OpenApi\Contracts\ComponentNamerInterface;
use OpenApi\Specification;
use OpenApi\Specification\ComponentKey;
use OpenApi\Specification\ComponentName;
use OpenApi\Utils\PipeInterface;

/**
 * Gives each component its identity: the key it is filed under, then the name it is written as.
 *
 * The keys come first, from the names written by hand. A class declaring several components in one
 * bucket, one without a name and the others named, is described once as itself and once per name.
 * The one without a name keeps the class as its key, so a class-name `$ref` or a property typed
 * with the class reaches it. Each named one is keyed by the class and its name, and is reached by
 * name. Where none or several are without a name, the class still names several components. A
 * component declared on a method is keyed by its class where the class declares no component of
 * its own and no other on a method.
 *
 * Then the names a component was not given by hand are inferred from its PHP reflector.
 * The name is the one the component namer gives, or none, which leaves the component inline.
 * `ComponentNamer\ShortName`, the default, names a component declared on a class after the class,
 * and a member of an `#[OA\Components]` holder after the member.
 *
 * A parameter is named differently: its `name` is its identity in OpenAPI, so a parameter
 * component is named after it wherever it was declared, holder or not, and falls back to the
 * class name only when it has no name either.
 *
 * @implements PipeInterface<Specification>
 */
class Names implements PipeInterface, ComponentNamerAwareInterface
{
    /**
     * A security scheme is only ever declared inside `Components`, where the name is the whole
     * point, so nothing is inferred for it. A path item on a class is path-bound unless named
     * by hand, and a media type is only ever a component by hand, so neither is named after
     * the class either.
     */
    protected const SKIP_BUCKETS = ['securitySchemes', 'pathItems', 'mediaTypes'];

    public function __construct(
        protected ComponentNamerInterface $namer = new ComponentNamer\ShortName(),
    ) {
    }

    public function __invoke(mixed $payload): mixed
    {
        // keyed first: the keys tell components apart by the names written by hand
        $this->keyComponents($payload);
        $this->inferParameterNames($payload);

        foreach (array_diff(ComponentName::BUCKETS, static::SKIP_BUCKETS) as $bucket) {
            $this->inferClassNames($payload->{$bucket});
        }

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Resolve;
    }

    public function setNamer(ComponentNamerInterface $namer): static
    {
        $this->namer = $namer;

        return $this;
    }

    /**
     * Keys the named components beside a class's own, so the class name means its own one.
     */
    protected function keyComponents(Specification $specification): void
    {
        foreach (ComponentName::BUCKETS as $bucket) {
            foreach ($this->byClass($specification->{$bucket}) as $components) {
                $unnamed = array_filter($components, static fn (AttributeInterface $component): bool => ComponentName::of($component) === null);
                if (count($components) < 2 || count($unnamed) !== 1) {
                    continue;
                }

                foreach ($components as $component) {
                    $name = ComponentName::of($component);
                    if ($name !== null) {
                        $component->setComponentKey(new ComponentKey($component->getComponentKey()->class, ['component' => $name]));
                    }
                }
            }

            $this->keyMethodComponents($specification->{$bucket});
        }
    }

    /**
     * Keys a component declared on a method by its class, where the class has no component of its own.
     *
     * An array-based resource declares its component on the method that builds the array, and a
     * property typed with the resource class means that component. A class with several such
     * methods names none of them.
     *
     * @param list<AttributeInterface> $components
     */
    protected function keyMethodComponents(array $components): void
    {
        $keyed = $this->byClass($components);

        $byMethod = [];
        foreach ($components as $component) {
            $reflector = $component->getReflector();
            if ($reflector instanceof \ReflectionMethod && !$component->getComponentKey() instanceof ComponentKey) {
                $byMethod[$reflector->getDeclaringClass()->getName()][] = $component;
            }
        }

        foreach ($byMethod as $class => $declared) {
            if (count($declared) === 1 && !isset($keyed[$class])) {
                $declared[0]->setComponentKey(new ComponentKey($class));
            }
        }
    }

    /**
     * The components with a plain key, grouped by their class.
     *
     * @param list<AttributeInterface> $components
     *
     * @return array<string, list<AttributeInterface>>
     */
    protected function byClass(array $components): array
    {
        $grouped = [];
        foreach ($components as $component) {
            $key = $component->getComponentKey();
            if ($key instanceof ComponentKey && $key->isPlain()) {
                $grouped[$key->class][] = $component;
            }
        }

        return $grouped;
    }

    protected function inferParameterNames(Specification $specification): void
    {
        foreach ($specification->parameters as $parameter) {
            $parameter->component ??= $parameter->name;
        }
    }

    /**
     * @param list<AttributeInterface> $components
     */
    protected function inferClassNames(array $components): void
    {
        foreach ($components as $component) {
            $name = $this->namer->name($component);
            if ($name === null) {
                continue;
            }

            $field = ComponentName::keyField($component);
            if ($field !== null && $component->{$field} === null) {
                $component->{$field} = $name;
            }
        }
    }
}
