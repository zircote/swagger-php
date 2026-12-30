<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Builder;

use OpenApi\Spec as OA;

#[OA\Info(title: 'Schema shortcut', version: '1.0')]
#[OA\Schema]
class SchemaShortcut
{
    #[OA\Property(schema: OA\Type::Integer)]
    public ?int $typeShort;

    #[OA\Property(schema: new OA\Schema(type: 'integer'))]
    public ?int $typeLong;

    #[OA\Property(schema: OA\Format::Int64)]
    public ?int $formatShort;

    #[OA\Property(schema: new OA\Schema(type: 'integer', format: 'int64'))]
    public ?int $formatLong;

    #[OA\Property]
    #[OA\Schema(format: OA\Format::Int64)]
    public ?int $formatOnly;

    #[OA\Operation\Get(path: '/shortcut')]
    #[OA\Response(response: 200, description: 'Keeps the schema in use')]
    #[OA\MediaType\Json(ref: self::class)]
    public function show(): void
    {
    }
}
