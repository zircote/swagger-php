<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentIndex;
use OpenApi\Specification\PathItemHierarchy;
use OpenApi\Utils\PipeInterface;

/**
 * Resolves PathItem prefixes, copies metadata to operations, sets path-level output, and marks
 * path parameters required.
 *
 * Composes path prefixes from the PathItems governing each operation's class, prepends them
 * to operation paths, adds tags, security and responses to each operation, and marks
 * PathItems that have spec-level output (parameters, summary, description, servers) with
 * their resolved path. A PathItem governing several paths is written once per path.
 *
 * An operation keeps its own tags, security requirements and response codes, and gets the
 * PathItems' others beside them. Two security requirements match when they name the same
 * schemes. An operation with `security: []` gets no security.
 *
 * Security requirements, responses and the per-path PathItems are deep copies, so a change
 * made through one operation or path stays there.
 *
 * The ancestor walk and the prefix composition belong to `Specification\PathItemHierarchy`.
 *
 * OpenAPI requires `required: true` on a parameter `in: path`. `OA\Parameter\Path` defaults to
 * it, and this gives a plain `OA\Parameter(in: 'path')` the same, whatever its PHP type or
 * default, the copies made for each path included. An explicit `required` is left
 * alone, and the compiler warns about one that is not `true`.
 *
 * @implements PipeInterface<Specification>
 */
class PathItems implements PipeInterface
{
    public function __invoke(mixed $payload): mixed
    {
        $this->resolvePathItems($payload);
        // last, so the copies a path item makes for each of its paths are marked too
        $this->requirePathParameters($payload);

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Resolve;
    }

    protected function resolvePathItems(Specification $specification): void
    {
        $hierarchy = $specification->buildPathItemHierarchy();

        if ($hierarchy->classes() === []) {
            return;
        }

        foreach ($specification->operations as $operation) {
            $chain = $hierarchy->forOperation($operation);
            if ($chain === []) {
                continue;
            }

            $operation->path = $hierarchy->pathFor($operation);

            $this->cloneMetadata($chain, $operation);
        }

        $this->resolvePathItemPaths($specification, $hierarchy);
    }

    /**
     * Marks every path parameter that does not say otherwise as required.
     */
    protected function requirePathParameters(Specification $specification): void
    {
        $specification->getWalker()->visit(OA\Parameter::class, function (OA\Parameter $parameter): void {
            if ($parameter->in === OA\ParameterIn::Path->value && $parameter->ref === null) {
                $parameter->required ??= true;
            }
        });
    }

    /**
     * @param list<OA\PathItem> $chain
     */
    protected function cloneMetadata(array $chain, OA\Operation $operation): void
    {
        $merged = $this->collectMergedMetadata($chain);

        if ($merged['tags'] !== null) {
            $operation->tags = array_values(array_unique([...$operation->tags ?? [], ...$merged['tags']]));
        }

        if ($merged['security'] !== null && $operation->security !== []) {
            $existing = [];
            foreach ($operation->security ?? [] as $requirement) {
                $existing[$this->requirementKey($requirement)] = true;
            }
            foreach ($merged['security'] as $requirement) {
                $key = $this->requirementKey($requirement);
                if (!isset($existing[$key])) {
                    $existing[$key] = true;
                    $operation->security ??= [];
                    $operation->security[] = $requirement->copy();
                }
            }
        }

        if ($merged['responses'] !== null) {
            $existingCodes = [];
            foreach ($operation->responses ?? [] as $response) {
                if ($response->response !== null) {
                    $existingCodes[(string) $response->response] = true;
                }
            }

            foreach ($merged['responses'] as $response) {
                if ($response->response !== null && !isset($existingCodes[(string) $response->response])) {
                    $operation->responses ??= [];
                    $operation->responses[] = $response->copy();
                }
            }
        }
    }

    /**
     * The scheme names a requirement asks for, sorted, so that two requirements naming the same
     * schemes match whatever their scopes.
     */
    protected function requirementKey(OA\Security\Requirement $requirement): string
    {
        $schemes = array_map(strval(...), array_keys($requirement->toArray()));
        sort($schemes);

        return implode("\n", $schemes);
    }

    /**
     * Collect merged metadata across a chain.
     *
     * All collections merge additively: tags, security and responses accumulate from all ancestors.
     *
     * @param  list<OA\PathItem>                                                                                               $chain
     * @return array{tags: list<string>|null, security: list<OA\Security\Requirement>|null, responses: list<OA\Response>|null}
     */
    protected function collectMergedMetadata(array $chain): array
    {
        $tags = [];
        $security = [];
        $responses = [];

        foreach ($chain as $pathItem) {
            if ($pathItem->tags !== null) {
                array_push($tags, ...$pathItem->tags);
            }
            if ($pathItem->security !== null) {
                array_push($security, ...$pathItem->security);
            }
            if ($pathItem->responses !== null) {
                array_push($responses, ...$pathItem->responses);
            }
        }

        return [
            'tags' => $tags !== [] ? array_values(array_unique($tags)) : null,
            'security' => $security !== [] ? $security : null,
            'responses' => $responses !== [] ? $responses : null,
        ];
    }

    protected function resolvePathItemPaths(Specification $specification, PathItemHierarchy $hierarchy): void
    {
        $pathsByPathItem = $this->collectOperationPaths($specification, $hierarchy);
        $index = $specification->buildComponentIndex();

        foreach ($specification->pathItems as $pathItem) {
            if ($pathItem->component !== null) {
                continue;
            }

            $this->mergeAncestorParameters($pathItem, $hierarchy, $index);

            if (!$this->hasSpecProperties($pathItem)) {
                continue;
            }

            foreach ($pathsByPathItem[spl_object_id($pathItem)] ?? [] as $path) {
                if ($pathItem->path === null) {
                    $pathItem->path = $path;
                } elseif ($pathItem->path !== $path) {
                    $copy = $pathItem->copy();
                    $copy->path = $path;
                    $specification->pathItems[] = $copy;
                }
            }
        }
    }

    /**
     * The operation paths each PathItem governs, collected in one pass over the operations.
     *
     * @return array<int, list<string>> keyed by `spl_object_id()` of the governing PathItem
     */
    protected function collectOperationPaths(Specification $specification, PathItemHierarchy $hierarchy): array
    {
        $paths = [];

        foreach ($specification->operations as $operation) {
            if ($operation->path === null) {
                continue;
            }

            $chain = $hierarchy->forOperation($operation);
            if ($chain === []) {
                continue;
            }

            $governing = spl_object_id($chain[count($chain) - 1]);
            if (!in_array($operation->path, $paths[$governing] ?? [], true)) {
                $paths[$governing][] = $operation->path;
            }
        }

        return $paths;
    }

    /**
     * Adds the parameters of a PathItem's ancestors that it does not declare itself, the nearest
     * ancestor's first.
     *
     * Parameters match by location and name. A parameter that is only a `ref` takes both from its
     * component, and one with neither cannot match anything, so it is added.
     */
    protected function mergeAncestorParameters(OA\PathItem $pathItem, PathItemHierarchy $hierarchy, ComponentIndex $index): void
    {
        $reflector = $pathItem->getClassReflector();
        if (!$reflector instanceof \ReflectionClass) {
            return;
        }

        // the item's own parameters are what the ancestors merge into, so its own entry drops out
        $ancestors = array_slice($hierarchy->chainFor($reflector), 0, -1);

        foreach (array_reverse($ancestors) as $ancestorPathItem) {
            if ($ancestorPathItem->parameters === null) {
                continue;
            }

            $existingKeys = [];
            foreach ($pathItem->parameters ?? [] as $parameter) {
                $key = $index->parameterKey($parameter);
                if ($key !== null) {
                    $existingKeys[$key] = true;
                }
            }

            foreach ($ancestorPathItem->parameters as $parameter) {
                $key = $index->parameterKey($parameter);
                if ($key === null || !isset($existingKeys[$key])) {
                    $pathItem->parameters ??= [];
                    $pathItem->parameters[] = $parameter;
                }
            }
        }
    }

    protected function hasSpecProperties(OA\PathItem $pathItem): bool
    {
        return $pathItem->parameters !== null
            || $pathItem->summary !== null
            || $pathItem->description !== null
            || $pathItem->servers !== null;
    }
}
