<?php declare(strict_types=1);

namespace OpenApi\Snippets\Guide\ExtensionPoints;

use OpenApi\Builder;
use OpenApi\Builder\Mode;
use OpenApi\Builder\Result;
use OpenApi\Resolver;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Utils\TypedList;

/**
 * @template T
 */
#[OA\Schema]
final class Page
{
    /** @var list<T> */
    #[OA\Property]
    public array $items;

    #[OA\Property]
    public int $total;
}

#[OA\Schema]
final class Customer
{
    #[OA\Property]
    public string $name;
}

#[OA\Schema]
final class Order
{
    #[OA\Property]
    public int $number;
}

#[OA\Schema]
final class Overview
{
    /** @var Page<Customer> */
    #[OA\Property]
    public Page $customers;

    /** @var Page<Order> */
    #[OA\Property]
    public Page $orders;
}

/**
 * `Page` used with two type arguments, each getting a copy of its own.
 */
function buildWithGenerics(): Result
{
    return (new Builder())
        ->setMode(Mode::SPEC)
        ->addSource(new \ReflectionClass(Overview::class))
        ->withResolver(fn (Resolver $resolver): Resolver => $resolver->withResolvers(
            fn (TypedList $resolvers): TypedList => $resolvers->add(new Resolver\Generics()),
        ))
        ->withSpecification(function (Specification $specification): void {
            $specification->add(
                new OA\Info(title: 'Shop', version: '1.0.0'),
                new OA\Operation\Get(path: '/overview', responses: [
                    new OA\Response(response: 200, description: 'OK', content: [
                        new OA\MediaType\Json(schema: new OA\Schema(ref: Overview::class)),
                    ]),
                ]),
            );
        })
        ->build();
}
