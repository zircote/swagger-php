<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

/*
 * Compares two phpbench dumps of the same benchmarks, a base and a head, and prints the result
 * as a Markdown table.
 *
 *   php tests/Benchmarks/compare.php <base.xml> <head.xml> [time limit] [memory limit]
 *
 * A dump comes from `phpbench run --dump-file=<file>`. Each variant compares the mode of its
 * time and the highest peak memory of its iterations. It exits with 1 where a variant of the
 * head takes more than the time limit (default 1.20) or the memory limit (default 1.10) times
 * the base, and with 2 where a dump cannot be read.
 */

$baseFile = $argv[1] ?? null;
$headFile = $argv[2] ?? null;
$timeLimit = (float) ($argv[3] ?? 1.20);
$memoryLimit = (float) ($argv[4] ?? 1.10);

/**
 * @return array<string, array{time: float, memory: int}> by benchmark, subject and parameter set
 */
$read = static function (?string $file): array {
    if ($file === null || !is_file($file) || ($xml = simplexml_load_file($file)) === false) {
        fwrite(STDERR, sprintf("Cannot read the phpbench dump \"%s\".\n", $file));
        exit(2);
    }

    $variants = [];
    foreach ($xml->xpath('//benchmark') ?: [] as $benchmark) {
        $class = substr((string) strrchr((string) $benchmark['class'], '\\'), 1);
        foreach ($benchmark->subject as $subject) {
            foreach ($subject->variant as $variant) {
                $memory = 0;
                foreach ($variant->iteration as $iteration) {
                    $memory = max($memory, (int) $iteration['mem-peak']);
                }

                $key = sprintf('%s::%s %s', $class, $subject['name'], $variant->{'parameter-set'}['name']);
                $variants[$key] = ['time' => (float) $variant->stats['mode'], 'memory' => $memory];
            }
        }
    }

    return $variants;
};

$base = $read($baseFile);
$head = $read($headFile);

$rows = [];
$regressions = 0;
foreach ($head as $key => $measured) {
    if (!isset($base[$key])) {
        $rows[] = sprintf('| %s | - | %.1f ms | | - | %.1f MB | | new |', $key, $measured['time'] / 1000, $measured['memory'] / 1048576);
        continue;
    }

    $time = $measured['time'] / max($base[$key]['time'], 1);
    $memory = $measured['memory'] / max($base[$key]['memory'], 1);
    $regressed = $time > $timeLimit || $memory > $memoryLimit;
    $regressions += (int) $regressed;

    $rows[] = sprintf(
        '| %s | %.1f ms | %.1f ms | %.2fx | %.1f MB | %.1f MB | %.2fx | %s |',
        $key,
        $base[$key]['time'] / 1000,
        $measured['time'] / 1000,
        $time,
        $base[$key]['memory'] / 1048576,
        $measured['memory'] / 1048576,
        $memory,
        $regressed ? '**regressed**' : '',
    );
}

printf("Limits: %.2fx time, %.2fx memory. %d of %d variants regressed.\n\n", $timeLimit, $memoryLimit, $regressions, count($head));
echo "| variant | base time | head time | ratio | base memory | head memory | ratio | |\n";
echo "|---|---|---|---|---|---|---|---|\n";
echo implode("\n", $rows), "\n";

exit($regressions > 0 ? 1 : 0);
