<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib;

/**
 * Tracks the progress of an S3 multipart upload.
 *
 * @internal
 *
 * @phpstan-type Callback callable(int, int): void
 */
class S3MultipartProgress
{
    private int $bytes;
    private int $total;
    /** @var Callback */
    private $callback;

    /**
     * @param $total Size of the complete file in bytes.
     * @param Callback $callback. This function is called for the upload
     * of each chunk. The callback parameters are the total size and the number
     * of bytes uploaded so far.
     */
    public function __construct(int $total, callable $callback)
    {
        $this->bytes = 0;
        $this->total = $total;
        $this->callback = $callback;
    }

    /**
     * Use this function as the parameter for before_upload.
     *
     * @param \Aws\Command<string, mixed> $command
     * @param $chunk_number
     */
    public function beforeUpload(\Aws\Command $command, int $chunk_number): void
    {
        $chunk_size = filterInt($command['ContentLength']);
        $this->bytes += $chunk_size;
        ($this->callback)($this->total, $this->bytes);
        \gc_collect_cycles();
    }
}
