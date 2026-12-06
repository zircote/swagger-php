<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Specification;

use OpenApi\Augmenter;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentName;
use OpenApi\Tests\Concerns\AssemblesSpecification;
use OpenApi\Tests\Fixtures\Augmenter\TypeSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One field, `component`, is the key on every reusable type. The historic per-type spellings
 * alias onto it — in the constructor where the field can only mean the key, in `normalise()`
 * where it is also a nesting key — and each is reported as deprecated exactly once.
 */
final class ComponentNameTest extends TestCase
{
    use AssemblesSpecification;

    /** @var list<string> */
    private array $deprecations = [];

    protected function setUp(): void
    {
        $this->deprecations = [];
        set_error_handler(function (int $errno, string $message): bool {
            if ($errno === E_USER_DEPRECATED) {
                $this->deprecations[] = $message;
            }

            return true;
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
    }

    /**
     * @return iterable<string, array{callable(): OA\AbstractAttribute, string}>
     */
    public static function constructorAliases(): iterable
    {
        yield 'schema' => [static fn (): OA\AbstractAttribute => new OA\Schema(schema: 'Pet'), 'schema'];
        yield 'parameter' => [static fn (): OA\AbstractAttribute => new OA\Parameter(parameter: 'page', name: 'page'), 'parameter'];
        yield 'request' => [static fn (): OA\AbstractAttribute => new OA\RequestBody(request: 'Body'), 'request'];
        yield 'securityScheme' => [static fn (): OA\AbstractAttribute => new OA\Security\Scheme(securityScheme: 'api', type: 'apiKey'), 'securityScheme'];
    }

    #[DataProvider('constructorAliases')]
    public function testASpellingThatCanOnlyBeTheKeyAliasesInTheConstructor(callable $build, string $field): void
    {
        $attribute = $build();

        $this->assertSame($attribute->{$field}, $attribute->component);
        $this->assertCount(1, $this->deprecations);
        $this->assertStringContainsString("`{$field}` is deprecated as the component name", $this->deprecations[0]);
    }

    public function testComponentWinsOverTheSpellingAndIsNotReported(): void
    {
        $schema = new OA\Schema(schema: 'Old', component: 'New');

        $this->assertSame('New', $schema->component);
        $this->assertSame('Old', $schema->schema, 'the historic field is left as written');
        $this->assertSame([], $this->deprecations);
    }

    /**
     * @return iterable<string, array{callable(): OA\AbstractAttribute, string, string}>
     */
    public static function assignedSpellings(): iterable
    {
        yield 'schema' => [static function (): OA\AbstractAttribute {
            $schema = new OA\Schema();
            $schema->schema = 'Pet';

            return $schema;
        }, 'schema', 'schemas'];
        yield 'parameter' => [static function (): OA\AbstractAttribute {
            $parameter = new OA\Parameter(name: 'page');
            $parameter->parameter = 'Page';

            return $parameter;
        }, 'parameter', 'parameters'];
        yield 'request' => [static function (): OA\AbstractAttribute {
            $body = new OA\RequestBody();
            $body->request = 'Body';

            return $body;
        }, 'request', 'requestBodies'];
        yield 'securityScheme' => [static function (): OA\AbstractAttribute {
            $scheme = new OA\Security\Scheme(type: 'apiKey');
            $scheme->securityScheme = 'api';

            return $scheme;
        }, 'securityScheme', 'securitySchemes'];
    }

    #[DataProvider('assignedSpellings')]
    public function testASpellingAssignedAfterConstructionIsStillTheKey(callable $build, string $field, string $bucket): void
    {
        $attribute = $build();
        $this->assertNull($attribute->component, 'the constructor never saw it');
        $this->assertSame($attribute->{$field}, ComponentName::of($attribute));

        $spec = new Specification();
        $spec->{$bucket}[] = $attribute;
        ComponentName::normalise($spec, deprecate: true);

        $this->assertSame($attribute->{$field}, $attribute->component);
        $this->assertCount(1, $this->deprecations);
        $this->assertStringContainsString("`{$field}` is deprecated as the component name", $this->deprecations[0]);
    }

    /**
     * @return iterable<string, array{OA\AbstractAttribute, string|null}>
     */
    public static function keysRead(): iterable
    {
        yield 'response by component' => [new OA\Response(response: 404, component: 'NotFound'), 'NotFound'];
        yield 'response by spelling' => [new OA\Response(response: 'NotFound'), 'NotFound'];
        yield 'response code as spelling' => [new OA\Response(response: 200), '200'];
        yield 'header by spelling' => [new OA\Header(header: 'RateLimit'), 'RateLimit'];
        yield 'link by spelling' => [new OA\Link(link: 'Self'), 'Self'];
        yield 'example by spelling' => [new OA\Example(example: 'Minimal'), 'Minimal'];
        yield 'parameter by name' => [new OA\Parameter(name: 'page'), 'page'];
        yield 'schema, title is not a key' => [new OA\Schema(title: 'A title'), null];
        yield 'path item by component' => [new OA\PathItem(component: 'Paged'), 'Paged'];
        yield 'path item, path-bound' => [new OA\PathItem(prefix: '/api'), null];
        yield 'media type by component' => [new OA\MediaType(mediaType: 'application/json-patch+json', component: 'Patch'), 'Patch'];
        yield 'media type inline' => [new OA\MediaType(mediaType: 'application/json'), null];
        yield 'not a component type' => [new OA\Tag(name: 'pets'), null];
    }

    #[DataProvider('keysRead')]
    public function testOfReadsComponentAndFallsBackToTheSpellingWhereItIsUnambiguous(OA\AbstractAttribute $attribute, ?string $expected): void
    {
        $this->assertSame($expected, ComponentName::of($attribute));
        $this->assertSame([], $this->deprecations, 'reading is never what reports the spelling');
    }

    public function testNormalizeWritesTheKeyAndReportsEachSpellingOnce(): void
    {
        $spec = new Specification();
        $spec->responses[] = $response = new OA\Response(response: 'NotFound');
        $spec->headers[] = $header = new OA\Header(header: 'RateLimit');
        $spec->links[] = $link = new OA\Link(link: 'Self');
        $spec->examples[] = $example = new OA\Example(example: 'Minimal');
        $spec->parameters[] = $parameter = new OA\Parameter(name: 'page');

        ComponentName::normalise($spec, deprecate: true);

        $this->assertSame('NotFound', $response->component);
        $this->assertSame('RateLimit', $header->component);
        $this->assertSame('Self', $link->component);
        $this->assertSame('Minimal', $example->component);
        $this->assertSame('page', $parameter->component, 'a parameter is keyed by its name');

        $fields = array_map(fn (string $m): string => explode('`', $m)[1], $this->deprecations);
        $this->assertSame(['response', 'header', 'link', 'example'], $fields, 'the inferences are not spellings and are not reported');

        $this->deprecations = [];
        ComponentName::normalise($spec, deprecate: true);
        $this->assertSame([], $this->deprecations, 'once written, there is nothing left to report');
    }

    public function testNormalizeDoesNotReportWhatItDidNotAuthor(): void
    {
        $spec = new Specification();
        $spec->responses[] = $response = new OA\Response(response: 'NotFound');

        ComponentName::normalise($spec, deprecate: false);

        $this->assertSame('NotFound', $response->component);
        $this->assertSame([], $this->deprecations);
    }

    public function testATitleNeverBecomesAKey(): void
    {
        $spec = $this->assemble(TypeSchema::class);
        $schema = $spec->schemas[0];
        $schema->component = null;
        $schema->title = 'A title, not a name';

        ComponentName::normalise($spec, deprecate: true);
        $this->assertNull($schema->component);

        (new Augmenter\Names())($spec);
        $this->assertSame('TypeSchema', $schema->component, 'the class names it, as before');
    }

    /**
     * @return iterable<string, array{OA\AbstractAttribute, bool}>
     */
    public static function rootness(): iterable
    {
        yield 'header, unnamed' => [new OA\Header(description: 'inline'), false];
        yield 'header, named' => [new OA\Header(component: 'RateLimit'), true];
        yield 'header, nesting key only' => [new OA\Header(header: 'X-Rate-Limit'), false];
        yield 'example, named' => [new OA\Example(component: 'Minimal'), true];
        yield 'example, nesting key only' => [new OA\Example(example: 'minimal'), false];
        yield 'media type, named' => [new OA\MediaType(component: 'Patch'), true];
        yield 'media type, inline' => [new OA\MediaType(mediaType: 'application/json'), false];
        yield 'response, named' => [new OA\Response(component: 'NotFound'), true];
        yield 'response, keyed with ref' => [new OA\Response(ref: '#/components/responses/NotFound', component: 'Alias'), false];
        yield 'response, code with ref' => [new OA\Response(response: 404, ref: '#/components/responses/NotFound'), false];
        yield 'response, historic spelling' => [new OA\Response(response: 'NotFound'), true];
        yield 'link, historic spelling' => [new OA\Link(link: 'Self'), true];
        yield 'link, keyed with ref' => [new OA\Link(ref: '#/components/links/Other', component: 'Self'), false];
        yield 'request body, named' => [new OA\RequestBody(component: 'Body'), true];
        yield 'request body, keyed with ref' => [new OA\RequestBody(ref: '#/components/requestBodies/Body', component: 'Alias'), true];
        yield 'parameter, named' => [new OA\Parameter(name: 'page', component: 'page'), true];
        yield 'parameter, name only' => [new OA\Parameter(name: 'page'), false];
        yield 'path item, named' => [new OA\PathItem(component: 'Paged'), true];
        yield 'path item, path-bound' => [new OA\PathItem(prefix: '/api'), true];
    }

    #[DataProvider('rootness')]
    public function testIsRootFollowsComponent(OA\AbstractAttribute $attribute, bool $root): void
    {
        $this->assertSame($root, $attribute->isRoot());
    }

    public function testTheTypeTableListsTheBucketsInOrder(): void
    {
        $this->assertSame(ComponentName::BUCKETS, array_values(ComponentName::TYPES));
    }

    public function testEachTypeIsFiledInASpecificationPropertyAndMatchesOnlyItself(): void
    {
        foreach (ComponentName::TYPES as $class => $bucket) {
            $this->assertTrue(property_exists(Specification::class, $bucket), "{$bucket} is a property");

            foreach (array_keys(ComponentName::TYPES) as $other) {
                $this->assertFalse($other !== $class && is_a($class, $other, true), "{$class} is not a {$other}, so the order of the table does not matter");
            }
        }
    }

    /**
     * @return iterable<string, array{OA\AbstractAttribute, string|null}>
     */
    public static function buckets(): iterable
    {
        yield 'schema' => [new OA\Schema(), 'schemas'];
        yield 'schema subclass' => [new OA\Schema\Items(), 'schemas'];
        yield 'parameter subclass' => [new OA\Parameter\Query(name: 'page'), 'parameters'];
        yield 'header parameter is a parameter' => [new OA\Parameter\Header(name: 'X-Id'), 'parameters'];
        yield 'header' => [new OA\Header(), 'headers'];
        yield 'security scheme' => [new OA\Security\Scheme(type: 'apiKey'), 'securitySchemes'];
        yield 'path item' => [new OA\PathItem(), 'pathItems'];
        yield 'media type shortcut' => [new OA\MediaType\Json(), 'mediaTypes'];
        yield 'callback' => [new OA\Callback(), 'callbacks'];
        yield 'operation' => [new OA\Operation\Get(path: '/'), null];
        yield 'tag' => [new OA\Tag(name: 'pets'), null];
    }

    #[DataProvider('buckets')]
    public function testBucketOfFilesEachTypeWhereSpecificationAddPutsIt(OA\AbstractAttribute $attribute, ?string $bucket): void
    {
        $this->assertSame($bucket, ComponentName::bucketOf($attribute));
        $this->assertSame($bucket !== null, ComponentName::isComponentType($attribute));

        if ($bucket !== null) {
            $spec = (new Specification())->add($attribute);
            $this->assertSame([$attribute], $spec->{$bucket});
        }
    }
}
