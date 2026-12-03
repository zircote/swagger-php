<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Loggers;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Loggers\Label;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LabelTest extends TestCase
{
    /**
     * @return iterable<string, array{AttributeInterface|Specification|\Reflector, string}>
     */
    public static function labels(): iterable
    {
        yield 'components' => [new Specification(), 'Components'];
        yield 'named schema' => [new OA\Schema(component: 'Pet'), 'OA\Schema(component: "Pet")'];
        yield 'inline schema' => [new OA\Schema(), 'OA\Schema'];
        yield 'operation' => [new OA\Operation\Get(path: '/pets'), 'OA\Operation\Get(path: "/pets")'];
        yield 'operation with an id' => [new OA\Operation\Get(path: '/pets', operationId: 'listPets'), 'OA\Operation\Get(operationId: "listPets")'];
        $generated = new OA\Operation\Get(path: '/pets');
        $generated->operationId = 'a258179ad504a1eacaafc2ef43cbd7ba';
        yield 'operation with a generated id' => [$generated, 'OA\Operation\Get(path: "/pets")'];
        yield 'anonymous subclass' => [new class (component: 'Pet') extends OA\Schema {}, 'OA\Schema(component: "Pet")'];
        yield 'callback' => [new OA\Callback(expression: '{$request.body#/url}'), 'OA\Callback(expression: "{$request.body#/url}")'];
        yield 'plain operation' => [new OA\Operation(path: '/cats', method: 'get'), 'OA\Operation(method: "get", path: "/cats")'];
        yield 'plain operation without a method' => [new OA\Operation(path: '/cats'), 'OA\Operation(path: "/cats")'];
        yield 'quote in a value' => [new OA\Tag(name: 'say "hi"'), 'OA\Tag(name: "say \\"hi\\"")'];
        yield 'webhook' => [new OA\Operation\Post(webhook: 'newPet'), 'OA\Operation\Post(webhook: "newPet")'];
        yield 'nested response' => [new OA\Response(response: 404), 'OA\Response(response: 404)'];
        yield 'response component' => [new OA\Response(component: 'NotFound'), 'OA\Response(component: "NotFound")'];
        yield 'path parameter' => [new OA\Parameter\Path(name: 'id'), 'OA\Parameter\Path(name: "id")'];
        yield 'property' => [new OA\Property(property: 'name'), 'OA\Property(property: "name")'];
        yield 'tag' => [new OA\Tag(name: 'pets'), 'OA\Tag(name: "pets")'];
        yield 'media type' => [new OA\MediaType(mediaType: 'application/json'), 'OA\MediaType(mediaType: "application/json")'];
        yield 'security scheme' => [new OA\Security\Scheme(component: 'petstore_auth'), 'OA\Security\Scheme(component: "petstore_auth")'];
        yield 'nothing to key it by' => [new OA\Property(), 'OA\Property'];
        yield 'no key field' => [new OA\Contact(), 'OA\Contact'];
        yield 'PHP class' => [new \ReflectionClass(OA\Info::class), 'Class ' . OA\Info::class];
        yield 'PHP method' => [new \ReflectionMethod(OA\Info::class, '__construct'), 'Method ' . OA\Info::class . '::__construct()'];
        yield 'PHP property' => [new \ReflectionProperty(OA\Info::class, 'title'), 'Property ' . OA\Info::class . '::$title'];
        yield 'PHP function' => [new \ReflectionFunction('strlen'), 'Function strlen()'];
        yield 'PHP function parameter' => [new \ReflectionParameter('strlen', 'string'), 'Parameter $string of strlen()'];
        yield 'PHP parameter' => [new \ReflectionParameter([OA\Info::class, '__construct'], 'title'), 'Parameter $title of ' . OA\Info::class . '::__construct()'];
    }

    public function testTheFieldsCanBeGiven(): void
    {
        $operation = new OA\Operation\Get(path: '/pets', operationId: 'listPets');

        $this->assertSame('OA\Operation\Get(path: "/pets")', Label::of($operation, 'path', 'webhook'));
        $this->assertSame('OA\Operation\Get', Label::of($operation, 'webhook'));
    }

    #[DataProvider('labels')]
    public function testLabel(AttributeInterface|Specification|\Reflector $attribute, string $label): void
    {
        $this->assertSame($label, Label::of($attribute));
    }
}
