<?php

namespace Tabula17\Satelles\Utilis\File;

use Generator;
use InvalidArgumentException;
use RuntimeException;

/**
 * Block-oriented file operations. Paths refer to local filesystem files.
 */
class FileStreams
{
    private function __construct()
    {
    }

    /**
     * Lazily read binary chunks. The file is opened on iteration and closed when
     * iteration finishes or the generator is destroyed.
     *
     * @return Generator<int, string>
     * @throws InvalidArgumentException if the chunk size is not positive.
     * @throws RuntimeException if opening or reading fails.
     */
    public static function readChunks(string $path, int $chunkSize = 8192): Generator
    {
        self::validateChunkSize($chunkSize);
        $stream = self::open($path, 'rb');
        try {
            while (!feof($stream)) {
                $chunk = @fread($stream, $chunkSize);
                if ($chunk === false || ($chunk === '' && !feof($stream))) {
                    throw new RuntimeException("Unable to read file: $path");
                }
                if ($chunk !== '') {
                    yield $chunk;
                }
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * Replace a file with the supplied binary strings, returning bytes written.
     * A failure can leave a partially written destination.
     *
     * @param iterable<string> $chunks
     * @throws InvalidArgumentException if a chunk is not a string.
     * @throws RuntimeException if opening, writing, flushing or closing fails.
     */
    public static function writeChunks(string $path, iterable $chunks): int
    {
        $stream = self::open($path, 'wb');
        try {
            $bytes = self::writeToStream($stream, $chunks, $path);
            self::flushAndClose($stream, $path);
            return $bytes;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Copy a file in bounded chunks, returning bytes copied. Source and
     * destination must not identify the same file, including hard links.
     * A failure can leave a partially written destination.
     *
     * @throws InvalidArgumentException if the chunk size is invalid or paths identify the same file.
     * @throws RuntimeException if an I/O operation fails.
     */
    public static function copy(string $source, string $destination, int $chunkSize = 8192): int
    {
        self::validateChunkSize($chunkSize);
        $input = self::open($source, 'rb');
        try {
            $output = self::open($destination, 'c+b');
            try {
                $sourceStat = fstat($input);
                $destinationStat = fstat($output);
                if ($sourceStat === false || $destinationStat === false) {
                    throw new RuntimeException('Unable to inspect copy streams');
                }
                if ($sourceStat['dev'] === $destinationStat['dev'] && $sourceStat['ino'] === $destinationStat['ino']) {
                    throw new InvalidArgumentException('Source and destination are the same file');
                }
                if (!@ftruncate($output, 0)) {
                    throw new RuntimeException("Unable to truncate file: $destination");
                }
                $bytes = 0;
                while (!feof($input)) {
                    $chunk = @fread($input, $chunkSize);
                    if ($chunk === false || ($chunk === '' && !feof($input))) {
                        throw new RuntimeException("Unable to read file: $source");
                    }
                    $bytes += self::writeToStream($output, [$chunk], $destination);
                }
                self::flushAndClose($output, $destination);
            } finally {
                if (is_resource($output)) {
                    fclose($output);
                }
            }
        } finally {
            fclose($input);
        }
        return $bytes;
    }

    /**
     * Write to a temporary file in the destination directory and rename it over
     * the destination only after successful writing and closing. Returns bytes
     * written. A failed operation leaves an existing destination unchanged and
     * attempts to remove the temporary file. Rename atomicity depends on the
     * filesystem; this does not guarantee crash durability or preserve metadata.
     *
     * @param iterable<string> $chunks
     * @throws InvalidArgumentException if a chunk is not a string.
     * @throws RuntimeException if an I/O operation fails.
     */
    public static function writeAtomic(string $path, iterable $chunks): int
    {
        self::validatePath($path);
        $directory = dirname($path);
        $directoryReal = realpath($directory);
        if ($directoryReal === false || !is_dir($directoryReal)) {
            throw new RuntimeException("Destination directory does not exist: $directory");
        }
        $temporary = @tempnam($directoryReal, '.filestreams-');
        if ($temporary === false) {
            throw new RuntimeException("Unable to create temporary file in: $directory");
        }
        try {
            if (realpath(dirname($temporary)) !== $directoryReal) {
                throw new RuntimeException("Temporary file was created outside destination directory: $directory");
            }
            $bytes = self::writeChunks($temporary, $chunks);
            if (!@rename($temporary, $path)) {
                throw new RuntimeException("Unable to replace file: $path");
            }
            return $bytes;
        } finally {
            if (file_exists($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private static function validateChunkSize(int $chunkSize): void
    {
        if ($chunkSize <= 0) {
            throw new InvalidArgumentException('Chunk size must be positive');
        }
    }

    private static function validatePath(string $path): void
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '://')) {
            throw new InvalidArgumentException('Path must be a non-empty local filesystem path');
        }
    }

    /** @return resource */
    private static function open(string $path, string $mode)
    {
        self::validatePath($path);
        $stream = @fopen($path, $mode);
        if ($stream === false) {
            throw new RuntimeException("Unable to open file: $path");
        }
        return $stream;
    }

    /** @param resource $stream @param iterable<string> $chunks */
    private static function writeToStream($stream, iterable $chunks, string $path): int
    {
        $total = 0;
        foreach ($chunks as $chunk) {
            if (!is_string($chunk)) {
                throw new InvalidArgumentException('Each chunk must be a string');
            }
            $length = strlen($chunk);
            for ($offset = 0; $offset < $length; $offset += $written) {
                $written = @fwrite($stream, substr($chunk, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException("Unable to write file: $path");
                }
                $total += $written;
            }
        }
        return $total;
    }

    /** @param resource $stream */
    private static function flushAndClose($stream, string $path): void
    {
        if (!@fflush($stream)) {
            throw new RuntimeException("Unable to flush file: $path");
        }
        if (!@fclose($stream)) {
            throw new RuntimeException("Unable to close file: $path");
        }
    }
}