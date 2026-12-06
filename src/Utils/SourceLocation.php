<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Utils;

readonly class SourceLocation implements \Stringable
{
    public function __construct(
        public ?string $filename = null,
        public ?int $line = null,
        public ?string $namespace = null,
        public ?string $class = null,
        public ?string $method = null,
        public ?string $property = null,
        public ?string $parameter = null,
        public ?string $constant = null,
    ) {
    }

    public function __toString(): string
    {
        $parts = [];

        if ($this->class !== null) {
            $parts[] = $this->class;
        }

        if ($this->method !== null) {
            $parts[] = ($parts !== [] ? '::' : '') . $this->method . '()';
        }

        if ($this->property !== null) {
            $parts[] = ($parts !== [] ? '::$' : '$') . $this->property;
        }

        if ($this->parameter !== null) {
            $parts[] = ($parts !== [] ? ' $' : '$') . $this->parameter;
        }

        if ($this->constant !== null) {
            $parts[] = ($parts !== [] ? '::' : '') . $this->constant;
        }

        $location = implode('', $parts);

        if ($this->filename !== null) {
            $file = $this->filename;
            if ($this->line !== null) {
                $file .= ':' . $this->line;
            }
            $location = $location ? "{$location} in {$file}" : $file;
        }

        return $location ?: 'unknown';
    }

    /**
     * The method this location is in as `Class::method`, or null outside a method.
     *
     * The class is the one declaring the method, so a method a subclass inherits names its
     * parent. That makes the string the same wherever the method is reached from, which is what
     * an operation id or a route pairing needs from it.
     */
    public function qualifiedMethod(): ?string
    {
        return $this->class !== null && $this->method !== null
            ? $this->class . '::' . $this->method
            : null;
    }

    public static function fromReflector(\Reflector $reflector): self
    {
        $class = ClassReflector::classOf($reflector);
        $method = null;
        $property = null;
        $parameter = null;
        $constant = null;
        $filename = $class?->getFileName() ?: null;
        $line = null;

        if ($reflector instanceof \ReflectionClass) {
            $line = $reflector->getStartLine() ?: null;
        } elseif ($reflector instanceof \ReflectionMethod) {
            $method = $reflector->getName();
            $filename = $reflector->getFileName() ?: null;
            $line = $reflector->getStartLine() ?: null;
        } elseif ($reflector instanceof \ReflectionProperty) {
            $property = $reflector->getName();
        } elseif ($reflector instanceof \ReflectionParameter) {
            $function = $reflector->getDeclaringFunction();
            $parameter = $reflector->getName();
            $method = $function instanceof \ReflectionMethod ? $function->getName() : null;
            $filename = $function->getFileName() ?: null;
            $line = $function->getStartLine() ?: null;
        } elseif ($reflector instanceof \ReflectionClassConstant) {
            $constant = $reflector->getName();
        }

        return new self(
            filename: $filename,
            line: $line,
            namespace: $class?->getNamespaceName() ?: null,
            class: $class?->getName(),
            method: $method,
            property: $property,
            parameter: $parameter,
            constant: $constant,
        );
    }
}
