<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec\Concerns;

/**
 * Implements `TypeExpressionInterface`.
 */
trait TypeExpressionTrait
{
    protected ?string $typeExpression = null;

    /** @var array<string, scalar|list<scalar>> */
    protected array $typeQualifiers = [];

    public function getTypeExpression(): ?string
    {
        return $this->typeExpression;
    }

    public function getTypeQualifiers(): array
    {
        return $this->typeQualifiers;
    }

    public function setTypeExpression(?string $typeExpression, array $qualifiers = []): static
    {
        $this->typeExpression = $typeExpression;
        $this->typeQualifiers = $typeExpression === null ? [] : $qualifiers;

        return $this;
    }
}
