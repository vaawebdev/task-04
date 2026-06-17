<?php

declare(strict_types=1);

namespace Psl\IO;

use Override;
use Psl\Async\CancellationTokenInterface;
use Psl\Async\NullCancellationToken;

/**
 * Joins a separate reader and writer into a single read-write handle.
 *
 * Read operations delegate to the underlying {@see ReadHandleInterface} and
 * write operations to the underlying {@see WriteHandleInterface}; the two keep
 * independent positions. Convenience methods are delegated as well so each side
 * keeps any optimized implementation it provides.
 *
 * Useful for pairing independently-sourced streams, e.g. a pipe's read end with
 * a socket's write end.
 *
 * @api
 */
final class JoinedReadWriteHandle implements ReadHandleInterface, WriteHandleInterface, CloseHandleInterface
{
    private bool $closed = false;

    /**
     * @param ReadHandleInterface $reader The handle that serves read operations.
     * @param WriteHandleInterface $writer The handle that serves write operations.
     */
    public function __construct(
        private readonly ReadHandleInterface $reader,
        private readonly WriteHandleInterface $writer,
    ) {}

    /**
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function reachedEndOfDataSource(): bool
    {
        $this->assertHandleIsOpen();

        return $this->reader->reachedEndOfDataSource();
    }

    /**
     * @param null|positive-int $maxBytes
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function tryRead(null|int $maxBytes = null): string
    {
        $this->assertHandleIsOpen();

        return $this->reader->tryRead($maxBytes);
    }

    /**
     * @param null|positive-int $maxBytes
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function read(
        null|int $maxBytes = null,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): string {
        $this->assertHandleIsOpen();

        return $this->reader->read($maxBytes, $cancellation);
    }

    /**
     * @param null|positive-int $maxBytes
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function readAll(
        null|int $maxBytes = null,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): string {
        $this->assertHandleIsOpen();

        return $this->reader->readAll($maxBytes, $cancellation);
    }

    /**
     * @param positive-int $size
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function readFixedSize(
        int $size,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): string {
        $this->assertHandleIsOpen();

        return $this->reader->readFixedSize($size, $cancellation);
    }

    /**
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function tryWrite(string $bytes): int
    {
        $this->assertHandleIsOpen();

        return $this->writer->tryWrite($bytes);
    }

    /**
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function write(string $bytes, CancellationTokenInterface $cancellation = new NullCancellationToken()): int
    {
        $this->assertHandleIsOpen();

        return $this->writer->write($bytes, $cancellation);
    }

    /**
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function writeAll(
        string $bytes,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): void {
        $this->assertHandleIsOpen();

        $this->writer->writeAll($bytes, $cancellation);
    }

    /**
     * Whether the handle has been closed.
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
     * Close this handle, cascading to both the reader and the writer when closeable.
     */
    #[Override]
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        if ($this->reader instanceof CloseHandleInterface) {
            $this->reader->close();
        }

        if ($this->writer instanceof CloseHandleInterface) {
            $this->writer->close();
        }
    }

    /**
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    private function assertHandleIsOpen(): void
    {
        if ($this->closed) {
            throw new Exception\AlreadyClosedException('Handle has already been closed.');
        }
    }
}
