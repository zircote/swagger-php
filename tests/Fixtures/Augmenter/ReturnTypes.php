<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Augmenter;

use OpenApi\Tests\Fixtures\Generics\Customer;
use OpenApi\Tests\Fixtures\Generics\Envelope;

/**
 * Methods whose return types are written as type expressions.
 */
class ReturnTypes
{
    /**
     * @return list<Customer>
     */
    public function customers(): array
    {
        return [];
    }

    public function customer(): ?Customer
    {
        return null;
    }

    /**
     * @return non-empty-string
     */
    public function label(): string
    {
        return 'label';
    }

    /**
     * @return Envelope<Customer>
     */
    public function envelope(): ?Envelope
    {
        return null;
    }

    /**
     * @return array{target: RefTarget, status: BackedStringEnum}
     */
    public function shape(): array
    {
        return [];
    }

    /**
     * @return class-string<Customer>
     */
    public function customerClass(): string
    {
        return Customer::class;
    }

    public function untyped()
    {
        return null;
    }
}
