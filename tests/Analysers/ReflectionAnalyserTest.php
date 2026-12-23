<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Analysers;

use OpenApi\Analysers\AnnotationFactoryInterface;
use OpenApi\Analysers\AttributeAnnotationFactory;
use OpenApi\Analysers\DocBlockAnnotationFactory;
use OpenApi\Analysers\ReflectionAnalyser;
use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Context;
use OpenApi\Generator;
use OpenApi\Processors\CleanUnusedComponents;
use OpenApi\Tests\Fixtures\PHP\Inheritance\ExtendsClass;
use OpenApi\Tests\Fixtures\PHP\Inheritance\ExtendsTrait;
use OpenApi\Tests\OpenApiTestCase;

final class ReflectionAnalyserTest extends OpenApiTestCase
{
    public function testClassInheritance(): void
    {
        $analyser = new ReflectionAnalyser([$annotationFactory = $this->collectingAnnotationFactory()]);
        $analyser->fromFqdn(ExtendsClass::class, new Analysis([], $this->getContext()));

        $expected = [
            ExtendsClass::class,
            'extendsClassFunc',
            'extendsClassProp',
        ];
        $this->assertSame($expected, array_keys($annotationFactory->reflectors));
    }

    public function testClassInTheGlobalNamespace(): void
    {
        require_once self::fixture('PHP/GlobalNamespaceTypes.php');

        $analysis = (new ReflectionAnalyser([$this->collectingAnnotationFactory()]))
            ->fromFqdn(\GlobalNamespaceTarget::class, new Analysis([], $this->getContext()));

        $this->assertSame(['\\GlobalNamespaceTarget'], array_keys($analysis->classes));
    }

    public function testTraitInheritance(): void
    {
        $analyser = new ReflectionAnalyser([$annotationFactory = $this->collectingAnnotationFactory()]);
        $analyser->fromFqdn(ExtendsTrait::class, new Analysis([], $this->getContext()));

        $expected = [
            ExtendsTrait::class,
            'extendsTraitFunc',
            'extendsTraitProp',
        ];
        $this->assertSame($expected, array_keys($annotationFactory->reflectors));
    }

    /**
     * @return iterable<mixed>
     */
    public static function analysers(): iterable
    {
        return [
            'docblocks-attributes' => [new ReflectionAnalyser([new DocBlockAnnotationFactory(), new AttributeAnnotationFactory()])],
            'attributes-docblocks' => [new ReflectionAnalyser([new AttributeAnnotationFactory(), new DocBlockAnnotationFactory()])],
        ];
    }

    public function testPromotedProperties(): void
    {
        $analysis = $this->analysisFromFixtures(['PHP/PromotedProperties.php']);
        $schemas = $analysis->getAnnotationsOfType(OA\Schema::class, true);

        $this->assertCount(1, $schemas);
        $this->processorPipeline(strip: [CleanUnusedComponents::class])->process($analysis);
        ;

        $properties = $analysis->getAnnotationsOfType(OA\Property::class);

        [$tags, $id, $labels] = $properties;

        $this->assertCount(3, $properties);
        $this->assertEquals('tags', $tags->property);
        $this->assertEquals('id', $id->property);
        $this->assertEquals('labels', $labels->property);

        // regression: check doc blocks
        $this->assertStringContainsString('Label List', (string) $labels->_context->comment);
        $this->assertStringContainsString('Tag List', (string) $tags->_context->comment);
        $this->assertEmpty($id->_context->comment);
    }

    /**
     * @return AnnotationFactoryInterface&object{reflectors: array<string, \Reflector>}
     */
    protected function collectingAnnotationFactory(): AnnotationFactoryInterface
    {
        return new class () implements AnnotationFactoryInterface {
            /** @var array<string, \Reflector> */
            public array $reflectors = [];

            public function build(\Reflector $reflector, Context $context): array
            {
                if (property_exists($reflector, 'name')) {
                    $this->reflectors[$reflector->name] = $reflector;
                }

                return [];
            }

            public function isSupported(): bool
            {
                return true;
            }

            public function setGenerator(Generator $generator): static
            {
                // noop
                return $this;
            }
        };
    }
}
