<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Specification;
use OpenApi\Specification\ComponentKey;
use OpenApi\Specification\ComponentName;
use OpenApi\Utils\PipeInterface;

/**
 * Keys the named components beside a class's own, so the class name means its own one.
 *
 * A class declaring several components in one bucket, one without a name and the others named, is
 * described once as itself and once per name. The one without a name keeps the class as its key,
 * so a class-name `$ref` or a property typed with the class reaches it. Each named one is keyed by
 * the class and its name, and is reached by name. Where none or several are without a name, the
 * class still names several components.
 *
 * A component declared on a method is keyed by its class where the class declares no component of
 * its own and no other on a method.
 *
 * @implements PipeInterface<Specification>
 */
class ComponentKeys implements PipeInterface
{
    public function __invoke(mixed $payload): mixed
    {
        foreach (ComponentName::BUCKETS as $bucket) {
            foreach ($this->byClass($payload->{$bucket}) as $components) {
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

            $this->keyMethodComponents($payload->{$bucket});
        }

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Resolve;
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
}
