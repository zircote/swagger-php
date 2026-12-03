<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Loggers;

/**
 * Logger decorator that renders and collects entries while forwarding to a wrapped logger.
 *
 * Entries collected so far are kept when `setLogger()` changes where they are forwarded.
 */
class CollectingLogger extends RenderingLogger
{
    /** @var list<array{level: string, message: string}> */
    protected array $entries = [];

    /**
     * @return list<array{level: string, message: string}>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * The entries collected so far, which are then cleared.
     *
     * @return list<array{level: string, message: string}>
     */
    public function drain(): array
    {
        $entries = $this->entries;
        $this->entries = [];

        return $entries;
    }

    protected function emit(string $level, string $message, array $context): void
    {
        $this->entries[] = ['level' => $level, 'message' => $message];

        parent::emit($level, $message, $context);
    }
}
