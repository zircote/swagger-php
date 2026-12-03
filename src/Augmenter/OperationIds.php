<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Utils\Config;
use OpenApi\Utils\PipeInterface;

/**
 * Generates operationId for operations that don't have one explicitly set.
 *
 * The id is derived from method, path and the declaring method, function or class. An
 * operation with no reflector is identified by method and path alone, and so is one reflecting
 * an anonymous function. From PHP 8.4 on its name holds the file and line it is declared at,
 * which differ between checkouts and change with every edit above it.
 *
 * @implements PipeInterface<Specification>
 */
class OperationIds implements PipeInterface
{
    public function __construct(
        #[Config('If set to <code>true</code> generate ids (md5) instead of clear text operation ids.')]
        protected bool $hash = true,
    ) {
    }

    public function __invoke(mixed $payload): mixed
    {
        foreach ($payload->operations as $operation) {
            if ($operation->operationId !== null) {
                continue;
            }

            $operationId = $this->generateId($operation);
            if ($operationId !== null) {
                $operation->operationId = $this->hash ? md5($operationId) : $operationId;
            }
        }

        return null;
    }

    public function setHash(bool $hash): static
    {
        $this->hash = $hash;

        return $this;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Augment;
    }

    protected function generateId(OA\Operation $operation): ?string
    {
        $reflector = $operation->getReflector();

        $source = match (true) {
            $reflector instanceof \ReflectionMethod => $operation->getSourceLocation()->qualifiedMethod(),
            // a first-class callable such as `strlen(...)` is a closure too, but keeps its name; an
            // anonymous one is `{closure:<file>:<line>}` from PHP 8.4 on, `<namespace>\{closure}` before
            $reflector instanceof \ReflectionFunction => str_contains($reflector->getName(), '{closure') ? null : $reflector->getName(),
            $reflector instanceof \ReflectionClass => $reflector->getName(),
            default => null,
        };

        $method = strtoupper($operation->method ?? 'GET');
        $path = $operation->path ?? '';

        if ($source === null) {
            return $path === '' ? null : $method . '::' . $path;
        }

        return $method . '::' . $path . '::' . $source;
    }
}
