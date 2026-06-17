<?php

declare(strict_types=1);

namespace Psl\IO;

use Override;
use Psl\Async\CancellationTokenInterface;
use Psl\Async\NullCancellationToken;

use function substr;

/**
 * Duplicates every write to two underlying write handles, like the Unix `tee`.
 *
 * Callers see a single {@see WriteHandleInterface} while data is replicated to
 * both targets. Because the two handles may accept data at different rates, the
 * bytes accepted by {@see $first} but not yet by {@see $second} are held in an
 * internal pending buffer. This buffer is drained before any new bytes are
 * accepted, and {@see tryWrite()} applies backpressure (returns 0) while it
 * cannot be cleared, keeping the two targets consistent.
 *
 * @api
 */
final class TeeWriteHandle implements WriteHandleInterface, CloseHandleInterface
{
    use WriteHandleConvenienceMethodsTrait;

    /**
     * Bytes accepted by {@see $first} but not yet handed to {@see $second}.
     */
    private string $pendingForSecond = '';

    private bool $closed = false;

    /**
     * @param WriteHandleInterface $first The primary target.
     * @param WriteHandleInterface $second The secondary target that mirrors $first.
     */
    public function __construct(
        private readonly WriteHandleInterface $first,
        private readonly WriteHandleInterface $second,
    ) {}

    /**
     * Mirror a non-blocking write to both targets.
     *
     * Any pending bytes are drained to {@see $second} first; while they cannot
     * be fully drained, 0 is returned as backpressure. Otherwise the bytes are
     * offered to {@see $first}, and the accepted slice is offered to
     * {@see $second}; whatever {@see $second} cannot take yet is buffered.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     *
     * @return int<0, max> Bytes newly accepted by {@see $first}, or 0 under backpressure.
     */
    #[Override]
    public function tryWrite(string $bytes): int
    {
        $this->assertHandleIsOpen();

        if (!$this->drainPending()) {
            return 0;
        }

        $accepted = $this->first->tryWrite($bytes);
        if ($accepted === 0) {
            return 0;
        }

        $slice = substr($bytes, 0, $accepted);
        $mirrored = $this->second->tryWrite($slice);
        $this->pendingForSecond = substr($slice, $mirrored);

        return $accepted;
    }

    /**
     * Mirror a blocking write to both targets, keeping them in sync.
     *
     * Drains any pending bytes to {@see $second} (blocking), writes to
     * {@see $first}, then writes the accepted bytes to {@see $second} in full.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     * @throws Exception\RuntimeException If an error occurred during the operation.
     *
     * @return int<0, max> Bytes written to {@see $first}.
     */
    #[Override]
    public function write(string $bytes, CancellationTokenInterface $cancellation = new NullCancellationToken()): int
    {
        $this->assertHandleIsOpen();

        if ($this->pendingForSecond !== '') {
            $this->second->writeAll($this->pendingForSecond, $cancellation);
            $this->pendingForSecond = '';
        }

        $accepted = $this->first->write($bytes, $cancellation);
        if ($accepted > 0) {
            $this->second->writeAll(substr($bytes, 0, $accepted), $cancellation);
        }

        return $accepted;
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
     * Close this handle, cascading to both targets and dropping the pending buffer.
     */
    #[Override]
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        $this->pendingForSecond = '';

        if ($this->first instanceof CloseHandleInterface) {
            $this->first->close();
        }

        if ($this->second instanceof CloseHandleInterface) {
            $this->second->close();
        }
    }

    /**
     * Attempt to flush the pending buffer to {@see $second} without blocking.
     *
     * @return bool True if nothing remains pending, false if backpressure persists.
     */
    private function drainPending(): bool
    {
        if ($this->pendingForSecond === '') {
            return true;
        }

        $drained = $this->second->tryWrite($this->pendingForSecond);
        if ($drained > 0) {
            $this->pendingForSecond = substr($this->pendingForSecond, $drained);
        }

        return $this->pendingForSecond === '';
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
