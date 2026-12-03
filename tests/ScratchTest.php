<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests;

use OpenApi\Augmenter\Cleanup;
use OpenApi\Builder;
use OpenApi\Generator;
use OpenApi\Tests\Concerns\GeneratesTestMatrix;
use OpenApi\Utils\Pipeline;
use PHPUnit\Framework\Attributes\DataProvider;

final class ScratchTest extends OpenApiTestCase
{
    use GeneratesTestMatrix;

    /**
     * @return iterable<mixed>
     */
    public static function scratchTestCases(): iterable
    {
        $basePath = self::fixture('Scratch');
        $phpVersion = self::phpVersion();

        // one per alias; classic maps them without a word
        $typeAliases = array_map(
            static fn (string $alias): string => "Schema type \"{$alias}\" is a classic alias",
            ['long', 'int', 'bool', 'float', 'double', 'date', 'DateTime'],
        );

        // a property typed with a class that is no component is left untyped, with a word
        $classRef = static fn (string $suffix): array => array_map(
            static fn (string $property): string => "Type \"OpenApi\\Tests\\Fixtures\\Scratch\\ClassRefPlain{$suffix}\" matches no schema, omitted"
                . ($property === 'plainUnion' ? ' with the rest of its union' : '')
                . " in OpenApi\\Tests\\Fixtures\\Scratch\\ClassRefHolder{$suffix}::\${$property}",
            ['plain', 'nullablePlain', 'plainList', 'plainMap', 'plainShape', 'plainUnion'],
        );

        // the 2020-12 keywords 3.0 has no place for
        $schemaKeywords30 = array_map(
            static fn (string $keyword): string => "uses {$keyword}, not supported in OpenAPI 3.0, omitted",
            ['if', 'then', 'else', 'contains', 'minContains', 'maxContains', 'prefixItems', 'unevaluatedItems', 'unevaluatedProperties', 'dependentRequired', 'dependentSchemas', 'contentSchema', 'contentSchema'],
        );

        // the 3.2 tag fields, left out before 3.2
        $tags = static fn (string $version): array => [
            "OA\\Tag(name: \"nested\") uses summary, not supported in OpenAPI {$version}, omitted",
            "OA\\Tag(name: \"nested\") uses parent, not supported in OpenAPI {$version}, omitted",
            "OA\\Tag(name: \"invalidparent\") uses parent, not supported in OpenAPI {$version}, omitted",
        ];

        // the 3.2 XML node types, written in the older fields where they can be, left out otherwise
        $xmlNodeTypes = static fn (string $version): array => [
            "OA\\Xml uses nodeType \"attribute\", not supported in OpenAPI {$version}, written as attribute",
            "OA\\Xml uses nodeType \"attribute\", not supported in OpenAPI {$version}, written as attribute",
            "OA\\Xml uses nodeType \"element\", not supported in OpenAPI {$version}, written as wrapped",
            "OA\\Xml uses nodeType \"cdata\", not supported in OpenAPI {$version}, omitted",
            "OA\\Xml uses nodeType \"text\", not supported in OpenAPI {$version}, omitted",
        ];

        // Keyed `{fixture}-{version}`, applying to every mode, or `{fixture}-{version}-{mode}`
        // for a diagnostic only one mode raises. Both keys contribute when both are present.
        $expectedLogs = [
            'Auth-3.0.0-classic' => ['mutualTLS security schemes are not supported in OpenAPI 3.0 and will be omitted'],
            'Auth-3.0.0-spec' => ['Security schemes of type mutualTLS are not supported in OpenAPI 3.0, omitted'],
            'Auth-3.0.0-hybrid' => ['Security schemes of type mutualTLS are not supported in OpenAPI 3.0, omitted'],
            'SchemaKeywords-3.0.0-classic' => [
                'prefixItems is not supported in OpenAPI 3.0',
                'unevaluatedProperties is not supported in OpenAPI 3.0',
                'unevaluatedItems is not supported in OpenAPI 3.0',
                'if/then/else is not supported in OpenAPI 3.0',
                '@OA\Items() is required when @OA\Schema() has type "array"',
            ],
            'SchemaKeywords-3.0.0-spec' => [
                'has type "array" but no items',
                'OA\Schema(component: "envelope") uses contentEncoding/contentMediaType, not supported in OpenAPI 3.0, omitted',
                ...$schemaKeywords30,
            ],
            'SchemaKeywords-3.0.0-hybrid' => [
                'has type "array" but no items',
                'OA\Schema(component: "envelope") uses contentEncoding/contentMediaType, not supported in OpenAPI 3.0, omitted',
                ...$schemaKeywords30,
            ],
            'InfoObject-3.0.0-spec' => ['Info uses summary, not supported in OpenAPI 3.0, omitted'],
            'InfoObject-3.0.0-hybrid' => ['Info uses summary, not supported in OpenAPI 3.0, omitted'],
            'Tags-3.0.0-spec' => $tags('3.0'),
            'Tags-3.0.0-hybrid' => $tags('3.0'),
            'Tags-3.1.0-spec' => $tags('3.1'),
            'Tags-3.1.0-hybrid' => $tags('3.1'),
            'Examples-3.0.0-classic' => ['@OA\Schema::examples is only allowed as of 3.1.0'],
            'Examples-3.0.0-spec' => ['uses an examples array, not supported in OpenAPI 3.0'],
            'Examples-3.0.0-hybrid' => ['uses an examples array, not supported in OpenAPI 3.0'],
            'NullRef-3.0.0-classic' => [
                '@OA\Property::examples is only allowed as of 3.1.0',
                '@OA\Property::examples is only allowed as of 3.1.0',
            ],
            'NullRef-3.0.0-spec' => [
                'uses an examples array, not supported in OpenAPI 3.0, using the first value as example',
                'sets examples beside $ref "#/components/schemas/repository", not supported in OpenAPI 3.0, omitted',
                'sets title, description, example, deprecated, readOnly, default beside $ref "#/components/schemas/repository", omitted',
                'sets writeOnly beside $ref "#/components/schemas/repository", omitted',
            ],
            'NullRef-3.0.0-hybrid' => [
                'uses an examples array, not supported in OpenAPI 3.0, using the first value as example',
                'sets examples beside $ref "#/components/schemas/repository", not supported in OpenAPI 3.0, omitted',
                'sets title, description, example, deprecated, readOnly, default beside $ref "#/components/schemas/repository", omitted',
                'sets writeOnly beside $ref "#/components/schemas/repository", omitted',
            ],
            'CustomAttributes-3.0.0-spec' => ['sets title beside $ref "#/components/schemas/CAItemModel", omitted'],
            'CustomAttributes-3.0.0-hybrid' => ['sets title beside $ref "#/components/schemas/CAItemModel", omitted'],
            'NestedSchema-3.0.0-spec' => [
                'sets description beside $ref "#/components/schemas/NestedSchemaTwo", omitted',
                'sets description beside $ref "#/components/schemas/MultipleOneOf", omitted',
            ],
            'NestedSchema-3.0.0-hybrid' => [
                'sets description beside $ref "#/components/schemas/NestedSchemaTwo", omitted',
                'sets description beside $ref "#/components/schemas/MultipleOneOf", omitted',
            ],
            'Docblocks-3.0.0-spec' => ['uses const, not supported in OpenAPI 3.0'],
            'Docblocks-3.0.0-hybrid' => ['uses const, not supported in OpenAPI 3.0'],
            'ServerVariableEnumClassString-3.0.0' => ['ServerVariable(secure): enum values must be strings, dropping true', 'ServerVariable(secure): enum values must be strings, dropping false'],
            'SecurityShapes-3.0.0-hybrid' => ['Security requirement "bearer" is a bare scheme name'],
            'SecurityShapes-3.1.0-hybrid' => ['Security requirement "bearer" is a bare scheme name'],
            'SecurityShapes-3.2.0-hybrid' => ['Security requirement "bearer" is a bare scheme name'],
            'ServerVariableEnumClassString-3.1.0' => ['ServerVariable(secure): enum values must be strings, dropping true', 'ServerVariable(secure): enum values must be strings, dropping false'],
            'ServerVariableEnumClassString-3.2.0' => ['ServerVariable(secure): enum values must be strings, dropping true', 'ServerVariable(secure): enum values must be strings, dropping false'],
            'Spec32-3.0.0-spec' => [
                'OA\Response(component: "NotFound") summary is written only beside $ref',
                'OA\Response(response: 200) summary is written only beside $ref',
                'OA\Response(response: 404) sets summary beside $ref "#/components/responses/NotFound", not supported in OpenAPI 3.0, omitted',
                'OA\Operation\Query(operationId: "searchPets") uses method "query", not supported in OpenAPI 3.0, omitted',
                'OpenApi uses self, not supported in OpenAPI 3.0, omitted',
                'OA\Server(url: "https://api.acme.dev") uses name, not supported in OpenAPI 3.0, omitted',
                'OA\Example(example: "serialized") uses dataValue, not supported in OpenAPI 3.0, written as value',
                'OA\Example(example: "nullData") uses dataValue, not supported in OpenAPI 3.0, written as value',
                'OA\Example(example: "serialized") uses serializedValue, not supported in OpenAPI 3.0, omitted',
                'Discriminator uses defaultMapping, not supported in OpenAPI 3.0, omitted',
                'OA\Security\Scheme\OAuth2(component: "oauth2") uses deprecated, not supported in OpenAPI 3.0, omitted',
                'OA\Security\Scheme\OAuth2(component: "oauth2") uses oauth2MetadataUrl, not supported in OpenAPI 3.0, omitted',
                'OA\Security\Scheme(component: "bearerAuth") uses deprecated, not supported in OpenAPI 3.0, omitted',
                'OA\Security\Scheme(component: "bearerAuth") uses oauth2MetadataUrl, not supported in OpenAPI 3.0, omitted',
            ],
            'Spec32-3.1.0-spec' => [
                'OA\Response(component: "NotFound") summary is written only beside $ref',
                'OA\Response(response: 200) summary is written only beside $ref',
                'OA\Operation\Query(operationId: "searchPets") uses method "query", not supported in OpenAPI 3.1, omitted',
                'OpenApi uses self, not supported in OpenAPI 3.1, omitted',
                'OA\Server(url: "https://api.acme.dev") uses name, not supported in OpenAPI 3.1, omitted',
                'OA\Example(example: "serialized") uses dataValue, not supported in OpenAPI 3.1, written as value',
                'OA\Example(example: "nullData") uses dataValue, not supported in OpenAPI 3.1, written as value',
                'OA\Example(example: "serialized") uses serializedValue, not supported in OpenAPI 3.1, omitted',
                'Discriminator uses defaultMapping, not supported in OpenAPI 3.1, omitted',
                'OA\Security\Scheme\OAuth2(component: "oauth2") uses deprecated, not supported in OpenAPI 3.1, omitted',
                'OA\Security\Scheme\OAuth2(component: "oauth2") uses oauth2MetadataUrl, not supported in OpenAPI 3.1, omitted',
                'OA\Security\Scheme(component: "bearerAuth") uses deprecated, not supported in OpenAPI 3.1, omitted',
                'OA\Security\Scheme(component: "bearerAuth") uses oauth2MetadataUrl, not supported in OpenAPI 3.1, omitted',
            ],
            'Spec32-3.2.0-spec' => ['OA\Security\Scheme(component: "bearerAuth") uses oauth2MetadataUrl, which only an oauth2 scheme takes, omitted'],
            'AdditionalOperations-3.0.0-spec' => [
                'uses method "copy", not supported in OpenAPI 3.0, omitted',
                'uses method "lock", not supported in OpenAPI 3.0, omitted',
            ],
            'AdditionalOperations-3.1.0-spec' => [
                'uses method "copy", not supported in OpenAPI 3.1, omitted',
                'uses method "lock", not supported in OpenAPI 3.1, omitted',
            ],
            'XmlNodeTypes-3.0.0-spec' => $xmlNodeTypes('3.0'),
            'XmlNodeTypes-3.1.0-spec' => $xmlNodeTypes('3.1'),
            'Tags-3.2.0-spec' => ['which does not exist'],
            'TypeAliases-3.0.0-spec' => $typeAliases,
            'TypeAliases-3.0.0-hybrid' => $typeAliases,
            'TypeAliases-3.1.0-spec' => $typeAliases,
            'TypeAliases-3.1.0-hybrid' => $typeAliases,
            'TypeAliases-3.2.0-spec' => $typeAliases,
            'TypeAliases-3.2.0-hybrid' => $typeAliases,
            'Tags-3.2.0-hybrid' => ['which does not exist'],
            'ClassRef-3.0.0-spec' => $classRef('Spec'),
            'ClassRef-3.0.0-hybrid' => $classRef(''),
            'ClassRef-3.1.0-spec' => $classRef('Spec'),
            'ClassRef-3.1.0-hybrid' => $classRef(''),
            'ClassRef-3.2.0-spec' => $classRef('Spec'),
            'ClassRef-3.2.0-hybrid' => $classRef(''),
        ];

        foreach (self::discoverFixtures("{$basePath}/*.php") as $scratchName => $scratch) {
            if (str_contains($scratchName, '-spec')) {
                continue;
            }

            foreach (self::matrixCombinations(
                [
                    'version' => self::versions(),
                    'mode' => [Builder\Mode::CLASSIC, Builder\Mode::HYBRID, Builder\Mode::SPEC],
                ],
            ) as $combo) {
                $source = $scratch;
                if ($combo['mode'] === Builder\Mode::SPEC) {
                    $source = str_replace('.php', '-spec.php', $scratch);
                    if (!file_exists($source)) {
                        continue;
                    }
                }

                // Hybrid bridges the classic annotations into the spec compilers, so it is held
                // to the spec expectation where the fixture has a spec pair, and to classic's
                // otherwise. A `-hybrid` file overrides both, for the few documents the two
                // pipelines render differently. A PHP version narrows a mode's file as it does
                // the shared one.
                $spec = self::mostSpecific([
                    "{$basePath}/{$scratchName}{$combo['version']}-{$phpVersion}-{$combo['mode']->value}.yaml",
                    "{$basePath}/{$scratchName}{$combo['version']}-{$combo['mode']->value}.yaml",
                    ...$combo['mode'] === Builder\Mode::HYBRID ? [
                        "{$basePath}/{$scratchName}{$combo['version']}-{$phpVersion}-spec.yaml",
                        "{$basePath}/{$scratchName}{$combo['version']}-spec.yaml",
                    ] : [],
                    "{$basePath}/{$scratchName}{$combo['version']}-{$phpVersion}.yaml",
                    "{$basePath}/{$scratchName}{$combo['version']}.yaml",
                ]);

                if ($spec === null) {
                    continue;
                }

                // a fixture with neither a classic nor a hybrid document is spec-only, and has
                // no classic annotations for hybrid to bridge
                if ($combo['mode'] === Builder\Mode::HYBRID && self::mostSpecific([
                    "{$basePath}/{$scratchName}{$combo['version']}-{$phpVersion}-hybrid.yaml",
                    "{$basePath}/{$scratchName}{$combo['version']}-hybrid.yaml",
                    "{$basePath}/{$scratchName}{$combo['version']}-{$phpVersion}.yaml",
                    "{$basePath}/{$scratchName}{$combo['version']}.yaml",
                ]) === null) {
                    continue;
                }

                $key = self::matrixKey([$scratchName, $combo['version'], $phpVersion, $combo['mode']->value]);
                $logKey = "{$scratchName}-{$combo['version']}";

                yield $key => [
                    $source,
                    $combo['mode'],
                    $spec,
                    $combo['version'],
                    array_merge($expectedLogs[$logKey] ?? [], $expectedLogs["{$logKey}-{$combo['mode']->value}"] ?? []),
                ];
            }
        }
    }

    /**
     * @param array<mixed> $expectedLogs
     */
    #[DataProvider('scratchTestCases')]
    public function testScratch(string $scratch, Builder\Mode $mode, string $spec, string $version, array $expectedLogs): void
    {
        foreach ($expectedLogs as $logLine) {
            $this->expectLogEntry($logLine);
        }

        require_once $scratch;

        $result = (new Builder())
            ->setMode($mode)
            ->addSource($scratch)
            ->setVersion($version)
            ->setLogger($this->trackingLogger())
            ->withAugmenters(function (Pipeline $pipeline): void {
                $pipeline->get(Cleanup::class)->setEnabled(false);
            })
            ->withGenerator(fn (Generator $generator): Generator => $generator
                ->setTypeResolver($this->getTypeResolver())
                ->setConfig(['mergeIntoOpenApi' => ['mergeComponents' => true]]))
            ->build();

        // file_put_contents($spec, $result->toYaml());
        $this->assertSpecEquals($result->toYaml(), file_get_contents($spec));
    }
}
