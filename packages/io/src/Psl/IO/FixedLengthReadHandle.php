<?php

declare(strict_types=1);

namespace Psl\IO;

use Override;
use Psl\Async\CancellationTokenInterface;
use Psl\Async\NullCancellationToken;

use function min;
use function strlen;

/**
 * Wraps a {@see ReadHandleInterface} and exposes exactly a fixed number of bytes.
 *
 * The handle reports EOF only after the full length has been produced. If the
 * underlying handle reaches its own EOF before that, a premature-EOF
 * {@see Exception\RuntimeException} is thrown, guaranteeing the consumer either
 * receives exactly the declared amount of data or an explicit error.
 *
 * @api
 */
final class FixedLengthReadHandle implements ReadHandleInterface, CloseHandleInterface
{
    use ReadHandleConvenienceMethodsTrait;

    /** @var non-negative-int */
    private int $remaining;

    private bool $closed = false;

    /**
     * @param ReadHandleInterface $handle The underlying handle to read from.
     * @param non-negative-int $length The exact number of bytes expected.
     */
    public function __construct(
        private readonly ReadHandleInterface $handle,
        private readonly int $length,
    ) {
        $this->remaining = $length;
    }

    /**
     * Whether all expected bytes have been consumed.
     *
     * Unlike the underlying handle's EOF, this never reflects a premature EOF:
     * a short underlying stream surfaces as a {@see Exception\RuntimeException}
     * from {@see read()}/{@see tryRead()} instead.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function reachedEndOfDataSource(): bool
    {
        $this->assertHandleIsOpen();

        return $this->remaining === 0;
    }

    /**
     * @param null|positive-int $maxBytes Maximum bytes to return, or null for up to the remaining count.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     * @throws Exception\RuntimeException If the underlying handle ends before all expected bytes are read.
     */
    #[Override]
    public function tryRead(null|int $maxBytes = null): string
    {
        $this->assertHandleIsOpen();

        if ($this->remaining === 0) {
            return '';
        }

        return $this->consume($this->handle->tryRead($this->cap($maxBytes)));
    }

    /**
     * @param null|positive-int $maxBytes Maximum bytes to return, or null for up to the remaining count.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     * @throws Exception\RuntimeException If the underlying handle ends before all expected bytes are read.
     */
    #[Override]
    public function read(
        null|int $maxBytes = null,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): string {
        $this->assertHandleIsOpen();

        if ($this->remaining === 0) {
            return '';
        }

        return $this->consume($this->handle->read($this->cap($maxBytes), $cancellation));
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
        /** @var positive-int */
        return $maxBytes === null ? $this->remaining : min($maxBytes, $this->remaining);
    }

    /**
     * Account for read bytes, raising premature EOF when the source runs short.
     *
     * An empty read while the underlying handle is not yet at EOF is not an
     * error — the source is simply not ready to provide data right now.
     *
     * @throws Exception\RuntimeException If the underlying handle is at EOF with bytes still expected.
     */
    private function consume(string $data): string
    {
        if ($data === '' && $this->handle->reachedEndOfDataSource()) {
            $consumed = $this->length - $this->remaining;

            throw new Exception\RuntimeException(
                'Expected ' . $this->length . ' bytes, but only ' . $consumed . ' were available (premature EOF)',
            );
        }

        /** @var non-negative-int $remaining */
        $remaining = $this->remaining - strlen($data);
        $this->remaining = $remaining;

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
