<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Loggers;

/**
 * Logger decorator that renders and collects entries while forwarding to a wrapped logger.
 *
 * An entry whose level and rendered message match one already passed on since the last `drain()`
 * is dropped: the message ends in its location, so a repeat says nothing new. Entries collected so
 * far are kept when `setLogger()` changes where they are forwarded.
 */
class CollectingLogger extends RenderingLogger
{
    /** @var list<array{level: string, message: string}> */
    protected array $entries = [];

    /** @var array<string, true> the entries passed on since the last `drain()`, by level and message */
    protected array $seen = [];

    /**
     * @return list<array{level: string, message: string}>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * The entries collected so far, which are then cleared, and a repeat of one is passed on again.
     *
     * @return list<array{level: string, message: string}>
     */
    public function drain(): array
    {
        $entries = $this->entries;
        $this->entries = [];
        $this->seen = [];

        return $entries;
    }

    protected function emit(string $level, string $message, array $context): void
    {
        $key = $level . ' ' . $message;
        if (isset($this->seen[$key])) {
            return;
        }
        $this->seen[$key] = true;

        $this->entries[] = ['level' => $level, 'message' => $message];

        parent::emit($level, $message, $context);
    }
}
