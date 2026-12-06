<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Type;

use Psr\Log\LoggerInterface;

/**
 * Implements `TypeResolverAwareInterface` and `LoggerAwareInterface` for a class whose type
 * resolver reports to the class's logger.
 *
 * The using class declares `$typeResolver`, as a `TypeResolver` or a nullable one.
 */
trait TypeResolverAwareTrait
{
    protected ?LoggerInterface $logger = null;

    public function setTypeResolver(TypeResolver $typeResolver): static
    {
        $this->typeResolver = $typeResolver;
        if ($this->logger instanceof LoggerInterface) {
            $typeResolver->setLogger($this->logger);
        }

        return $this;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
        // nullable in a class that makes its type resolver on first use
        /* @phpstan-ignore nullsafe.neverNull */
        $this->typeResolver?->setLogger($logger);
    }
}
