<?php declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use OpenApi\Tools\Docs\Reference\AttributeGenerator;
use OpenApi\Tools\Docs\Reference\AugmenterGenerator;
use OpenApi\Tools\Docs\Reference\ExampleGenerator;
use OpenApi\Tools\Docs\Reference\ExtensionPointGenerator;
use OpenApi\Tools\Docs\Reference\MergerGenerator;
use OpenApi\Tools\Docs\Reference\ProcessorGenerator;
use OpenApi\Tools\Docs\Reference\SpecAttributeGenerator;

$projectRoot = __DIR__ . '/../';

$generators = [
    'ref' => new AttributeGenerator($projectRoot),
    'spec' => new SpecAttributeGenerator($projectRoot),
    'proc' => new ProcessorGenerator($projectRoot),
    'aug' => new AugmenterGenerator($projectRoot),
    'example' => new ExampleGenerator($projectRoot),
    'ext' => new ExtensionPointGenerator($projectRoot),
    'merge' => new MergerGenerator($projectRoot),
];

$requested = array_slice($argv ?? [], 1);
if ($requested !== []) {
    $generators = array_intersect_key($generators, array_flip($requested));
}

$outputMap = [
    'annotations' => 'reference/annotations.md',
    'attributes' => 'reference/attributes.md',
    'spec-attributes' => 'reference/spec-attributes.md',
    'processors' => 'reference/processors.md',
    'augmenters' => 'reference/augmenters.md',
    'extension-points' => 'reference/extension-points.md',
    'mergers' => 'reference/mergers.md',
    'examples' => 'guide/examples.md',
];

foreach ($generators as $name => $generator) {
    echo "Running {$name} generator...\n";

    foreach ($generator->generate() as $key => $content) {
        if (!isset($outputMap[$key])) {
            echo "  Warning: unknown output key '{$key}'\n";
            continue;
        }

        $path = $generator->docPath($outputMap[$key]);
        file_put_contents($path, $content);
        echo "  Wrote $outputMap[$key]\n";
    }
}

echo "Done.\n";
