<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Annotations;

use OpenApi\Annotations as OA;
use OpenApi\Tests\OpenApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class AbstractAnnotationTest extends OpenApiTestCase
{
    public function testVendorFields(): void
    {
        $annotations = $this->annotationsFromDocBlockParser('@OA\Get(x={"internal-id": 123})');
        $output = $annotations[0]->jsonSerialize();
        $prefixedProperty = 'x-internal-id';
        $this->assertSame(123, $output->$prefixedProperty);
    }

    public function testUmergedAnnotation(): void
    {
        $openapi = $this->createOpenApiWithInfo();
        $openapi->merge($this->annotationsFromDocBlockParser('@OA\Items()'));
        $this->expectLogEntry('Unexpected @OA\Items(), expected to be inside @OA\\');
        $openapi->validate();
    }

    public function testConflictedNesting(): void
    {
        $comment = <<<END
@OA\Info(
    title="Info only has one contact field..",
    version="test",
    @OA\Contact(name="first"),
    @OA\Contact(name="second")
)
END;
        $annotations = $this->annotationsFromDocBlockParser($comment);
        $this->expectLogEntry('Only one @OA\Contact() allowed for @OA\Info() multiple found in:');
        $annotations[0]->validate();
    }

    public function testKey(): void
    {
        $comment = <<<END
@OA\Response(
    @OA\Header(header="X-CSRF-Token",description="Token to prevent Cross Site Request Forgery")
)
END;
        $annotations = $this->annotationsFromDocBlockParser($comment);
        $this->assertSame('{"headers":{"X-CSRF-Token":{"description":"Token to prevent Cross Site Request Forgery"}}}', json_encode($annotations[0]));
    }

    public function testConflictingKey(): void
    {
        $comment = <<<END
@OA\Response(
    description="The headers in response must have unique header values",
    @OA\Header(header="X-CSRF-Token", @OA\Schema(type="string"), description="first"),
    @OA\Header(header="X-CSRF-Token", @OA\Schema(type="string"), description="second")
)
END;
        $annotations = $this->annotationsFromDocBlockParser($comment);
        $this->expectLogEntry('Multiple @OA\Header() with the same header="X-CSRF-Token":');
        $annotations[0]->validate();
    }

    public function testRequiredFields(): void
    {
        $annotations = $this->annotationsFromDocBlockParser('@OA\Info()');
        $info = $annotations[0];
        $this->expectLogEntry('Missing required field "title" for @OA\Info() in ');
        $this->expectLogEntry('Missing required field "version" for @OA\Info() in ');
        $info->validate();
    }

    #[DataProvider('multipleOfCases')]
    public function testMultipleOfAcceptsNumbers(string $multipleOf): void
    {
        $annotations = $this->annotationsFromDocBlockParser('@OA\Schema(type="number", multipleOf=' . $multipleOf . ')');

        $this->assertTrue($annotations[0]->validate());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function multipleOfCases(): iterable
    {
        yield 'integer' => ['5'];
        yield 'fraction' => ['0.01'];
    }

    public function testTypeValidation(): void
    {
        $comment = <<<END
@OA\Parameter(
    name=123,
    in="dunno",
    required="maybe",
    @OA\Schema(
      type="strig",
    )
)
END;
        $annotations = $this->annotationsFromDocBlockParser($comment);
        $parameter = $annotations[0];
        $this->expectLogEntry('@OA\Parameter(name=123,in="dunno")->name is a "integer", expecting a "string" in ');
        $this->expectLogEntry('@OA\Parameter(name=123,in="dunno")->in "dunno" is invalid, expecting "query", "header", "path", "cookie" in ');
        $this->expectLogEntry('@OA\Parameter(name=123,in="dunno")->required is a "string", expecting a "boolean" in ');
        $parameter->validate();
    }

    public static function nestedMatches(): \Iterator
    {
        $parameterMatch = (object) ['key' => OA\Parameter::class, 'value' => ['parameters']];

        yield 'simple-match' => [OA\Parameter::class, $parameterMatch];
        yield 'invalid-annotation' => [OA\Schema::class, null];
        yield 'sub-annotation' => [SubParameter::class, $parameterMatch];
        yield 'sub-sub-annotation' => [SubSubParameter::class, $parameterMatch];
        yield 'sub-invalid' => [SubSchema::class, null];
    }

    /**
     * @param class-string<OA\AbstractAnnotation> $class
     * @param mixed                               $expected
     */
    #[DataProvider('nestedMatches')]
    public function testMatchNested(string $class, $expected): void
    {
        $this->assertEquals($expected, (new OA\Get([]))->matchNested(new $class([])));
    }

    public function testDuplicateOperationIdValidation(): void
    {
        $analysis = $this->analysisFromFixtures([
                'DuplicateOperationId.php',
            ], $this->processorPipeline());

        $this->expectLogEntry('operationId must be unique. Duplicate value found: "getItem"');
        $this->assertFalse($analysis->validate());
    }

    public function testIsRoot(): void
    {
        $this->assertTrue((new OA\AdditionalProperties([]))->isRoot(OA\AdditionalProperties::class));
        $this->assertFalse((new OA\AdditionalProperties([]))->isRoot(OA\Schema::class));
        $this->assertTrue((new SubSchema([]))->isRoot(OA\Schema::class));
    }

    public function testValidateExamples(): void
    {
        $analysis = $this->analysisFromFixtures([
            'BadExampleParameter.php',
        ], $this->processorPipeline());

        $this->expectLogEntry('Required @OA\Info() not found');
        $this->expectLogEntry('Required @OA\PathItem() not found');
        $this->expectLogEntry('"example" and "examples" are mutually exclusive');

        $analysis->validate();
    }

    /**
     * @return iterable<mixed>
     */
    public static function identityCases(): iterable
    {
        yield 'default' => [new OA\Response(['response' => 200]), null, '@OA\Response(response=200)'];
        yield '[]' => [new OA\Response(['response' => 200]), [], '@OA\Response()'];
        yield 'custom' => [new OA\Response(['response' => 200]), ['response'], '@OA\Response(response=200)'];
    }

    /**
     * @param array<mixed> $identityArgs
     */
    #[DataProvider('identityCases')]
    public function testIdentity(OA\AbstractAnnotation $annotation, ?array $identityArgs, string $expected): void
    {
        $this->assertSame($expected, $annotation->identity($identityArgs));
    }

    public function testNullKeyFieldSerialize(): void
    {
        $response = new OA\Response([
            'response' => 200,
            'description' => 'Success',
            'headers' => [
                new OA\Header(['header' => null, '_context' => $this->getContext()]),
                new OA\Header(['header' => 'X-Token', '_context' => $this->getContext()]),
            ],
            '_context' => $this->getContext(),
        ]);

        $json = $response->jsonSerialize();
        $this->assertObjectHasProperty('headers', $json);
        $this->assertObjectHasProperty('X-Token', $json->headers);
    }

    public function testNullKeyFieldValidate(): void
    {
        $response = new OA\Response([
            'response' => 200,
            'description' => 'Success',
            'headers' => [
                new OA\Header(['header' => null, '_context' => $this->getContext()]),
            ],
            '_context' => $this->getContext(),
        ]);

        $this->expectLogEntry('is missing key-field: "header"');
        $response->validate();
    }
}

class SubSchema extends OA\Schema
{
}

class SubParameter extends OA\Parameter
{
}

class SubSubParameter extends SubParameter
{
}
