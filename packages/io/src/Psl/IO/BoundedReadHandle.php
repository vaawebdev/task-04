<?php

declare(strict_types=1);

namespace Psl\IO;

use Override;
use Psl\Async\CancellationTokenInterface;
use Psl\Async\NullCancellationToken;

use function min;
use function strlen;

/**
 * Wraps a {@see ReadHandleInterface} and enforces a hard maximum byte count.
 *
 * Reads are capped to the remaining allowance. Once the limit is reached, the
 * handle peeks a single byte from the underlying handle to tell two cases apart:
 * the data fits exactly (clean EOF) or there is more data than allowed
 * (a {@see Exception\RuntimeException} is thrown).
 *
 * For a variant that silently stops at the limit instead of throwing, see
 * {@see TruncatedReadHandle}.
 *
 * @api
 */
final class BoundedReadHandle implements ReadHandleInterface, CloseHandleInterface
{
    use ReadHandleConvenienceMethodsTrait;

    private bool $closed = false;
    private int $bytesRead = 0;
    private bool $limitReached = false;

    /**
     * @param ReadHandleInterface $handle The underlying handle to read from.
     * @param int $limit Maximum total number of bytes allowed before an overflow is reported.
     */
    public function __construct(
        private readonly ReadHandleInterface $handle,
        private readonly int $limit,
    ) {}

    /**
     * Whether the limit was reached cleanly or the underlying handle is exhausted.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function reachedEndOfDataSource(): bool
    {
        $this->assertHandleIsOpen();

        return $this->limitReached || $this->handle->reachedEndOfDataSource();
    }

    /**
     * @param null|positive-int $maxBytes Maximum bytes to return, or null for the full remaining allowance.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     * @throws Exception\RuntimeException If the underlying handle holds more data than the limit allows.
     */
    #[Override]
    public function tryRead(null|int $maxBytes = null): string
    {
        $this->assertHandleIsOpen();

        if ($this->bytesRead >= $this->limit) {
            return $this->resolveLimit();
        }

        return $this->track($this->handle->tryRead($this->cap($maxBytes)));
    }

    /**
     * @param null|positive-int $maxBytes Maximum bytes to return, or null for the full remaining allowance.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     * @throws Exception\RuntimeException If the underlying handle holds more data than the limit allows.
     */
    #[Override]
    public function read(
        null|int $maxBytes = null,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): string {
        $this->assertHandleIsOpen();

        if ($this->bytesRead >= $this->limit) {
            return $this->resolveLimit();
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
     * Cap a requested read size to what the remaining allowance permits.
     *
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

    /**
     * Account for freshly read bytes and return them unchanged.
     */
    private function track(string $data): string
    {
        $this->bytesRead += strlen($data);

        return $data;
    }

    /**
     * Decide what to return once the allowance is spent: clean EOF or overflow.
     *
     * @throws Exception\RuntimeException If the underlying handle still has data beyond the limit.
     */
    private function resolveLimit(): string
    {
        if ($this->limitReached || $this->handle->reachedEndOfDataSource() || $this->handle->tryRead(1) === '') {
            $this->limitReached = true;

            return '';
        }

        throw new Exception\RuntimeException(
            'Read exceeded the configured limit of ' . $this->limit . ' bytes.',
        );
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
