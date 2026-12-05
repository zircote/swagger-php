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
 * Expands the placeholders in an explicit operationId, and generates one where none is set.
 *
 * In an explicit id, `{method}` is replaced by the operation's method, as stored, in lowercase. Any
 * other `{...}` is left as written. The template is the author's, so it is expanded even where
 * generated ids are turned off.
 *
 * A generated id is derived from method, path and the declaring method, function or class. An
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
        #[Config('If set to <code>false</code> operations without an explicit id get none. Placeholders in an explicit id are still expanded.')]
        protected bool $generate = true,
    ) {
    }

    public function __invoke(mixed $payload): mixed
    {
        $this->expandTemplates($payload);

        if (!$this->generate) {
            return null;
        }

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

    public function setGenerate(bool $generate): static
    {
        $this->generate = $generate;

        return $this;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Augment;
    }

    protected function expandTemplates(Specification $specification): void
    {
        foreach ($specification->operations as $operation) {
            if ($operation->operationId !== null) {
                $operation->operationId = $this->expand($operation->operationId, $operation);
            }
        }
    }

    protected function expand(string $operationId, OA\Operation $operation): string
    {
        $placeholders = array_filter([
            '{method}' => $operation->method,
        ], static fn (?string $value): bool => $value !== null);

        return strtr($operationId, $placeholders);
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
