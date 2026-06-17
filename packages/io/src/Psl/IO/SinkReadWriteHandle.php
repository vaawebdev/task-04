<?php

declare(strict_types=1);

namespace Psl\IO;

use Override;
use Psl\Async\CancellationTokenInterface;
use Psl\Async\NullCancellationToken;

use function strlen;

/**
 * A read-write handle that always reads as empty/EOF and discards every write.
 *
 * Combines `/dev/null` semantics for both directions: reads return an empty
 * string and signal EOF, writes succeed immediately and drop their data. Useful
 * when an API requires both {@see ReadHandleInterface} and
 * {@see WriteHandleInterface} but neither side carries real data.
 *
 * @api
 */
final class SinkReadWriteHandle implements ReadHandleInterface, WriteHandleInterface, CloseHandleInterface
{
    use ReadHandleConvenienceMethodsTrait;
    use WriteHandleConvenienceMethodsTrait;

    private bool $closed = false;

    /**
     * Always {@see true}: this handle has no data source.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function reachedEndOfDataSource(): bool
    {
        $this->assertHandleIsOpen();

        return true;
    }

    /**
     * Always returns an empty string.
     *
     * @param null|positive-int $maxBytes Ignored.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function tryRead(null|int $maxBytes = null): string
    {
        $this->assertHandleIsOpen();

        return '';
    }

    /**
     * Always returns an empty string.
     *
     * @param null|positive-int $maxBytes Ignored.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function read(
        null|int $maxBytes = null,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): string {
        return $this->tryRead($maxBytes);
    }

    /**
     * Accepts all bytes and discards them.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     *
     * @return int<0, max> The number of bytes accepted (the full input length).
     */
    #[Override]
    public function tryWrite(string $bytes): int
    {
        $this->assertHandleIsOpen();

        return strlen($bytes);
    }

    /**
     * Accepts all bytes and discards them.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     *
     * @return int<0, max> The number of bytes accepted (the full input length).
     */
    #[Override]
    public function write(string $bytes, CancellationTokenInterface $cancellation = new NullCancellationToken()): int
    {
        return $this->tryWrite($bytes);
    }

    /**
     * Whether the handle has been closed.
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * @codeCoverageIgnore
     */
    public function __destruct()
    {
        $this->close();
    }

    /**
     * Close the handle.
     *
     * @psalm-external-mutation-free
     */
    #[Override]
    public function close(): void
    {
        $this->closed = true;
    }

    /**
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     *
     * @psalm-mutation-free
     */
    private function assertHandleIsOpen(): void
    {
        if ($this->closed) {
            throw new Exception\AlreadyClosedException('Handle has already been closed.');
        }
    }
}
