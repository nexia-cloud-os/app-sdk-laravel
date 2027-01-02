<?php

declare(strict_types=1);

namespace Nexia\ResourceImport\Analysis;

use Nexia\ResourceImport\Contracts\ImportAnalysisRows;
use RuntimeException;
use Traversable;

/** Re-iterable JSON-lines scratch storage shared by all import analyzers. */
final class ImportRowSpool implements ImportAnalysisRows
{
    /** @var resource|null */
    private mixed $writer;

    private string $pending = '';

    private int $records = 0;

    private ?int $sealedBytes = null;

    private function __construct(private readonly string $path, mixed $writer)
    {
        $this->writer = $writer;
    }

    public static function create(): self
    {
        $path = tempnam(sys_get_temp_dir(), 'nexia-import-rows-');
        if ($path === false) {
            throw new RuntimeException('Unable to allocate an import row spool.');
        }

        $writer = @fopen($path, 'wb');
        if ($writer === false) {
            @unlink($path);

            throw new RuntimeException('Unable to open an import row spool.');
        }

        return new self($path, $writer);
    }

    /** @param array<string, mixed> $record */
    public function append(array $record): void
    {
        if (! is_resource($this->writer)) {
            throw new RuntimeException('Cannot append to a sealed import row spool.');
        }

        $this->pending .= json_encode(
            $record,
            JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION,
        );
        $this->pending .= "\n";
        if (strlen($this->pending) >= 65536) {
            $this->flushPending();
        }
        $this->records++;
    }

    private function flushPending(): void
    {
        $bytes = $this->pending;
        try {
            while ($bytes !== '') {
                $written = fwrite($this->writer, $bytes);
                if (! is_int($written) || $written < 1) {
                    throw new RuntimeException('Unable to write an import row spool.');
                }
                $bytes = substr($bytes, $written);
            }
        } catch (\Throwable $error) {
            // A warning converted to an exception can follow a partial write.
            // Never retry the original buffer against that file.
            $writer = $this->writer;
            $this->writer = null;
            fclose($writer);
            throw $error;
        }
        $this->pending = '';
    }

    public function seal(): void
    {
        if ($this->sealedBytes !== null) {
            return;
        }

        if (! is_resource($this->writer)) {
            throw new RuntimeException('Import row spool is unavailable.');
        }
        $this->flushPending();
        $writer = $this->writer;
        $this->writer = null;
        try {
            $flushed = fflush($writer);
            $size = ftell($writer);
        } finally {
            $closed = fclose($writer);
        }
        if (! $flushed || ! $closed || $size === false) {
            throw new RuntimeException('Unable to seal an import row spool.');
        }
        $this->sealedBytes = $size;
    }

    public function count(): int
    {
        return $this->records;
    }

    public function getIterator(): Traversable
    {
        $this->seal();
        $reader = @fopen($this->path, 'rb');
        if ($reader === false) {
            throw new RuntimeException('Unable to read an import row spool.');
        }

        $seen = 0;
        try {
            // A consumer may stop after the first chunk. Reject a resized
            // snapshot before exposing any rows, even on a partial read.
            if ((fstat($reader)['size'] ?? null) !== $this->sealedBytes) {
                throw new RuntimeException('Incomplete import row spool.');
            }
            while (($line = fgets($reader)) !== false) {
                $record = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($record) || ! str_ends_with($line, "\n") || ++$seen > $this->records) {
                    throw new RuntimeException('Invalid import row spool record.');
                }
                yield $record;
            }
            if (! feof($reader) || $seen !== $this->records) {
                throw new RuntimeException('Incomplete import row spool.');
            }
        } finally {
            fclose($reader);
        }
    }

    public function __destruct()
    {
        if (is_resource($this->writer)) {
            fclose($this->writer);
        }

        @unlink($this->path);
    }
}
