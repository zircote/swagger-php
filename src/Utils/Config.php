<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Utils;

/**
 * Declares a pipe constructor parameter as a configurable setting.
 *
 * `Pipeline::getConfig()` reports the current value of any parameter carrying this
 * attribute (via its matching `set*()` method) under `-D`/`-c` and the CLI config file;
 * the description is what the generated reference docs show for it.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
class Config
{
    public function __construct(
        public string $description,
    ) {
    }

    /**
     * This attribute's instances on $rc's constructor parameters, keyed by parameter name.
     *
     * @param \ReflectionClass<object> $rc
     *
     * @return array<string,self>
     */
    public static function forConstructor(\ReflectionClass $rc): array
    {
        if (!$rc->hasMethod('__construct')) {
            return [];
        }

        $found = [];
        foreach ($rc->getMethod('__construct')->getParameters() as $parameter) {
            $attributes = $parameter->getAttributes(self::class);
            if ($attributes !== []) {
                $found[$parameter->getName()] = $attributes[0]->newInstance();
            }
        }

        return $found;
    }

    /**
     * Config as written on the command line or in a config array, nested by pipe and option.
     *
     * Accepts `'pipe.option' => value` and `'pipe.option=value'` entries, the value being everything
     * after the first `=`, reads `'true'` and `'false'` as booleans, and appends to a list for a key
     * ending in `[]`. A key without a dot is kept at the top level.
     *
     * @param array<int|string, mixed> $config
     *
     * @return array<int|string, mixed>
     */
    public static function normalise(array $config): array
    {
        $normalised = [];
        foreach ($config as $key => $value) {
            if (is_numeric($key)) {
                $assignment = explode('=', (string) $value, 2);
                if (2 === count($assignment)) {
                    // 'operationId.hash=false'
                    [$key, $value] = $assignment;
                }
            }

            if (in_array($value, ['true', 'false'])) {
                $value = 'true' == $value;
            }

            $isList = str_ends_with((string) $key, '[]');
            if ($isList) {
                $key = substr((string) $key, 0, -2);
            }

            $path = explode('.', (string) $key);
            if (2 === count($path)) {
                // 'operationId.hash' => false: pipe and option
                if ($isList) {
                    $normalised[$path[0]][$path[1]][] = $value;
                } else {
                    $normalised[$path[0]][$path[1]] = $value;
                }
            } elseif ($isList) {
                $normalised[$key][] = $value;
            } else {
                $normalised[$key] = $value;
            }
        }

        return $normalised;
    }
}
