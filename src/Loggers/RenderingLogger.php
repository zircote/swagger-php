<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Loggers;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Specification;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;

/**
 * Logger decorator that renders a message from its context before forwarding it to a wrapped logger.
 *
 * - `{key}` placeholders take the context value of that key: an attribute named by
 *   `AttributeLabel`, a boolean as `true` or `false`, an exception by its message, anything else by
 *   its string form. A placeholder without a value, or with a `null` one, is kept.
 * - `hint` is appended as `; <hint>`, rendered as a placeholder value is.
 * - `attribute` appends ` in <location>` where it is an attribute with a location. Anything else
 *   under that key, a `Specification` among them, is left out of the message and the context.
 *
 * `hint` and `attribute` are reserved: they are never filled in as placeholders. A message without
 * context is forwarded as it is.
 *
 * The context is forwarded with each top-level attribute replaced by its name, and `attribute` by
 * its location or left out where it has none. Attributes nested in a context value, such as in an
 * array, are forwarded as they are. Other values, an
 * `exception` among them, are forwarded as they are. Another `RenderingLogger`
 * gets the rendered message without rendering it again.
 */
class RenderingLogger extends AbstractLogger implements LoggerAwareInterface
{
    protected const RESERVED = ['hint', 'attribute'];

    public function __construct(protected ?LoggerInterface $delegate = null)
    {
    }

    /**
     * Forwards from here on to the given logger.
     */
    public function setLogger(LoggerInterface $logger): void
    {
        $this->delegate = $logger;
    }

    public function getDelegate(): ?LoggerInterface
    {
        return $this->delegate;
    }

    /**
     * @param string|\Stringable $message
     */
    public function log($level, $message, array $context = []): void
    {
        $message = (string) $message;
        if ($context === []) {
            $this->emit((string) $level, $message, $context);

            return;
        }

        $replace = [];
        foreach ($context as $key => $value) {
            if (in_array($key, static::RESERVED, true)) {
                continue;
            }
            $placeholder = '{' . $key . '}';
            $attribute = $value instanceof AttributeInterface || $value instanceof Specification;
            if (!$attribute && !str_contains($message, $placeholder)) {
                continue;
            }
            $text = $this->text($value);
            if ($text !== null) {
                $replace[$placeholder] = $text;
            }
            if ($attribute) {
                $context[$key] = $text;
            }
        }
        $message = strtr($message, $replace);

        $hint = array_key_exists('hint', $context) ? $this->text($context['hint']) : null;
        if ($hint !== null) {
            $context['hint'] = $hint;
            $message .= '; ' . $hint;
        }

        if (array_key_exists('attribute', $context)) {
            $attribute = $context['attribute'];
            if ($attribute instanceof AttributeInterface && $attribute->getReflector() instanceof \Reflector) {
                $context['attribute'] = (string) $attribute->getSourceLocation();
                $message .= ' in ' . $context['attribute'];
            } else {
                unset($context['attribute']);
            }
        }

        $this->emit((string) $level, $message, $context);
    }

    /**
     * A context value as a message shows it, or null where it has no text.
     */
    protected function text(mixed $value): ?string
    {
        return match (true) {
            $value instanceof AttributeInterface, $value instanceof Specification => AttributeLabel::of($value),
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof \Throwable => $value->getMessage(),
            is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => null,
        };
    }

    /**
     * Pass on a message that is rendered already.
     *
     * The method to override for filtering or tagging messages: it sees every message, rendered,
     * whether it was logged here or passed on by another `RenderingLogger`. That one calls this
     * method rather than `log()`, so that the message is not rendered twice.
     *
     * @param array<array-key, mixed> $context
     */
    protected function emit(string $level, string $message, array $context): void
    {
        if ($this->delegate instanceof self) {
            $this->delegate->emit($level, $message, $context);
        } else {
            $this->delegate?->log($level, $message, $context);
        }
    }
}
