<?php

declare(strict_types=1);

namespace Psl\IO;

use Override;
use Psl\Async\CancellationTokenInterface;
use Psl\Async\NullCancellationToken;

use function strlen;

/**
 * A write handle that accepts and discards everything written to it.
 *
 * Behaves like `/dev/null`: every write succeeds immediately and reports the
 * full byte count, but the data is dropped. Useful when an API requires a
 * {@see WriteHandleInterface} but the output is not needed.
 *
 * @api
 */
final class SinkWriteHandle implements WriteHandleInterface, CloseHandleInterface
{
    use WriteHandleConvenienceMethodsTrait;

    private bool $closed = false;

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
