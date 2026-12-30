<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Processors;

use OpenApi\Annotations\Operation;
use OpenApi\Annotations\Parameter;
use OpenApi\Annotations\PathItem;
use OpenApi\Builder;
use OpenApi\Builder\Mode;
use OpenApi\Generator;
use OpenApi\Processors\AugmentParameters;
use OpenApi\Processors\BuildPaths;
use OpenApi\Processors\Concerns\DocblockTrait;
use OpenApi\Processors\MergeIntoComponents;
use OpenApi\Processors\MergeIntoOpenApi;
use OpenApi\Tests\OpenApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class AugmentParametersTest extends OpenApiTestCase
{
    use DocblockTrait;

    public function testAugmentParameter(): void
    {
        $result = (new Builder())
            ->setMode(Mode::CLASSIC)
            ->addSource($this->fixture('UsingRefs.php'))
            ->withGenerator(fn (Generator $generator): Generator => $generator
                ->setAnalyser($this->getAnalyzer())
                ->setTypeResolver($this->getTypeResolver()))
            ->build();
        $openapi = $result->openApi();
        $this->assertIsArray($openapi->components->parameters);
        $this->assertCount(1, $openapi->components->parameters, 'OpenApi contains 1 reusable parameter specification');
        $this->assertEquals('ItemName', $openapi->components->parameters[0]->parameter, 'When no @OA\Parameter()->parameter is specified, use @OA\Parameter()->name');
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function tagCases(): iterable
    {
        yield 'complete' => [
            '@param string $foo The foo parameter.',
            ['param' => ['foo' => ['type' => 'string', 'description' => 'The foo parameter.']]],
        ];

        yield 'no-description' => [
            '@param string $foo',
            ['param' => ['foo' => ['type' => 'string', 'description' => null]]],
        ];

        yield 'no-type' => [
            '@param $foo The description',
            ['param' => ['foo' => ['type' => null, 'description' => 'The description']]],
        ];

        yield 'no-var' => [
            '@param foo The description',
            ['param' => []],
        ];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('tagCases')]
    public function testParseTags(string $params, array $expected): void
    {
        $mixed = $this->getContext(['comment' => "/**\n{$params}\n  *"]);
        $tags = [];
        $this->parseDocblock($mixed->comment, $tags);
        $this->assertEquals($expected, $tags);
    }

    public function testParameterNativeType(): void
    {
        $analysis = $this->analysisFromFixtures([
            'RequestUsingAttribute.php',
        ], $this->processorPipeline([
            new MergeIntoOpenApi(),
            new MergeIntoComponents(),
            new BuildPaths(),
            new AugmentParameters(),
        ]));

        $findPathItemByPath = function (string $path) use ($analysis): PathItem {
            foreach ($analysis->openapi->paths as $pathItem) {
                if ($pathItem->path === $path) {
                    return $pathItem;
                }
            }
            throw new \InvalidArgumentException('Not found');
        };
        $findParameterByName = function (string $name, Operation $operation): Parameter {
            if (is_array($operation->parameters)) {
                foreach ($operation->parameters as $parameter) {
                    if ($parameter->name === $name) {
                        return $parameter;
                    }
                }
            }
            throw new \InvalidArgumentException('Not found');
        };

        $pathItem = $findPathItemByPath('/get/{id}');
        $parameter = $findParameterByName('id', $pathItem->get);

        $this->assertEquals('integer', $parameter->schema->type);
    }
}
