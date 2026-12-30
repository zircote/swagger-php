<?php declare(strict_types=1);

use Rector\CodeQuality\Rector\BooleanAnd\RepeatedAndNotEqualToNotInArrayRector;
use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\AddSeeTestAnnotationRector;
use Rector\Privatization\Rector\ClassConst\PrivatizeFinalClassConstantRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
        __DIR__ . '/docs/examples',
        __DIR__ . '/rector',
        __DIR__ . '/tools',
    ])
    ->withCache(cacheDirectory: __DIR__ . '/.cache/rector', containerCacheDirectory: __DIR__ . '/vendor')
    ->withSkipPath(__DIR__ . '/tests/Fixtures')
    // Rector fails on the constants with unpacked `...self::STYLES` there
    ->withSkipPath(__DIR__ . '/rector/tests/ClassicToSpecArgumentsTest.php')
    ->withSkip([
        StringClassNameToClassConstantRector::class => [
            __DIR__ . '/tests/AnalysisTest.php',
            __DIR__ . '/tests/ContextTest.php',
            // the migration rules match class names, some of them removed in 8.0
            __DIR__ . '/rector/src',
            // provider keys are names the scanner reads out of a file, not classes this
            // test loads — `::class` would imply a link that is not there
            __DIR__ . '/tests/Utils/TokenScannerTest.php',
        ],
        ClassPropertyAssignToConstructorPromotionRector::class => [
            // classic, removed in 8.0
            __DIR__ . '/src/Analysers',
            __DIR__ . '/src/Processors',
            __DIR__ . '/src/Analysis.php',
            __DIR__ . '/src/Context.php',
            // the anonymous schema sets its property before the parent constructor on purpose
            __DIR__ . '/tests/CompilerTest.php',
        ],
        // the scanner looks for a `[ClassLoader, method]` array among the autoload functions
        ArrayToFirstClassCallableRector::class => [
            __DIR__ . '/tests/Analysers/ComposerAutoloaderScannerTest.php',
        ],
        // runs for every attribute constructed; `in_array()` there is measurably slower
        RepeatedAndNotEqualToNotInArrayRector::class => [
            __DIR__ . '/src/Spec/AbstractAttribute.php',
        ],
        // documentation examples stay as written
        ReadOnlyPropertyRector::class => [
            __DIR__ . '/docs/examples',
        ],
        PrivatizeFinalClassConstantRector::class => [
            __DIR__ . '/docs/examples',
        ],
        AddSeeTestAnnotationRector::class,
    ])
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        typeDeclarationDocblocks: true,
        privatization: true,
        phpunitCodeQuality: true,
        phpunitNarrowAsserts: true,
        phpunitMockToStub: true,
        rectorPreset: true,
    )
    ->withComposerBased()
    ->withPhpSets();
