<?php

declare(strict_types=1);

namespace Psl\IO;

use Override;
use Psl\Async\CancellationTokenInterface;
use Psl\Async\NullCancellationToken;

/**
 * Reads two handles in sequence: the first until it reaches EOF, then the second.
 *
 * The two sources are exposed as a single sequential stream without buffering
 * their contents. EOF is reported only once both handles are exhausted.
 *
 * @api
 */
final class ConcatReadHandle implements ReadHandleInterface, CloseHandleInterface
{
    use ReadHandleConvenienceMethodsTrait;

    private bool $closed = false;
    private bool $firstEof = false;

    /**
     * @param ReadHandleInterface $first The handle read first.
     * @param ReadHandleInterface $second The handle read once $first is exhausted.
     */
    public function __construct(
        private readonly ReadHandleInterface $first,
        private readonly ReadHandleInterface $second,
    ) {}

    /**
     * Whether both underlying handles have been fully consumed.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function reachedEndOfDataSource(): bool
    {
        $this->assertHandleIsOpen();

        return $this->firstEof && $this->second->reachedEndOfDataSource();
    }

    /**
     * @param null|positive-int $maxBytes Maximum bytes to return, or null for the whole chunk.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     */
    #[Override]
    public function tryRead(null|int $maxBytes = null): string
    {
        $this->assertHandleIsOpen();

        if (!$this->firstEof) {
            $data = $this->first->tryRead($maxBytes);
            if ($data !== '') {
                return $data;
            }

            if (!$this->first->reachedEndOfDataSource()) {
                return '';
            }

            $this->firstEof = true;
        }

        return $this->second->tryRead($maxBytes);
    }

    /**
     * @param null|positive-int $maxBytes Maximum bytes to return, or null for the whole chunk.
     *
     * @throws Exception\AlreadyClosedException If the handle has been closed.
     * @throws Exception\RuntimeException If an underlying handle fails during the read.
     */
    #[Override]
    public function read(
        null|int $maxBytes = null,
        CancellationTokenInterface $cancellation = new NullCancellationToken(),
    ): string {
        $this->assertHandleIsOpen();

        if (!$this->firstEof) {
            $data = $this->first->read($maxBytes, $cancellation);
            if ($data !== '') {
                return $data;
            }

            if (!$this->first->reachedEndOfDataSource()) {
                return '';
            }

            $this->firstEof = true;
        }

        return $this->second->read($maxBytes, $cancellation);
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
     * Close this handle, cascading to both underlying handles when closeable.
     */
    #[Override]
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        if ($this->first instanceof CloseHandleInterface) {
            $this->first->close();
        }

        if ($this->second instanceof CloseHandleInterface) {
            $this->second->close();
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
