<?php

declare(strict_types=1);

namespace Psl\IO;

use Override;
use Psl\Async\CancellationTokenInterface;
use Psl\Async\NullCancellationToken;

use function min;
use function strlen;

/**
 * Wraps a {@see ReadHandleInterface} and exposes at most a fixed number of bytes.
 *
 * Once the limit is reached the handle reports EOF and returns nothing, even if
 * the underlying handle still has data. The remainder of the underlying stream
 * is neither consumed nor validated.
 *
 * For a variant that treats excess data as an error, see {@see BoundedReadHandle}.
 *
 * @api
 */
final class TruncatedReadHandle implements ReadHandleInterface, CloseHandleInterface
{
    use ReadHandleConvenienceMethodsTrait;

    private bool $closed = false;
    private int $bytesRead = 0;

    /**
     * @param ReadHandleInterface $handle The underlying handle to read from.
     * @param int $limit Maximum total number of bytes to expose from the underlying handle.
     */
    public function __construct(
        private readonly ReadHandleInterface $handle,
        private readonly int $limit,
    ) {}

    /**
     * Whether the limit has been reached or the underlying handle is exhausted.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function reachedEndOfDataSource(): bool
    {
        $this->assertHandleIsOpen();

        return $this->bytesRead >= $this->limit || $this->handle->reachedEndOfDataSource();
    }

    /**
     * @param null|positive-int $maxBytes Maximum bytes to return, or null for the full remaining allowance.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function tryRead(null|int $maxBytes = null): string
    {
        $this->assertHandleIsOpen();

        if ($this->bytesRead >= $this->limit) {
            return '';
        }

        return $this->track($this->handle->tryRead($this->cap($maxBytes)));
    }

    /**
     * @param null|positive-int $maxBytes Maximum bytes to return, or null for the full remaining allowance.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function read(
        null|int $maxBytes = null,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): string {
        $this->assertHandleIsOpen();

        if ($this->bytesRead >= $this->limit) {
            return '';
        }

        return $this->track($this->handle->read($this->cap($maxBytes), $cancellation));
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
     * Close this handle, cascading to the underlying handle when closeable.
     */
    #[Override]
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        if ($this->handle instanceof CloseHandleInterface) {
            $this->handle->close();
        }
    }

    /**
     * @param null|positive-int $maxBytes
     *
     * @return positive-int
     */
    private function cap(null|int $maxBytes): int
    {
        $remaining = $this->limit - $this->bytesRead;

        /** @var positive-int */
        return $maxBytes === null ? $remaining : min($maxBytes, $remaining);
    }

    private function track(string $data): string
    {
        $this->bytesRead += strlen($data);

        return $data;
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
