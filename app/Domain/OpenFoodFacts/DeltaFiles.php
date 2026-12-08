<?php

namespace App\Domain\OpenFoodFacts;

use Carbon\CarbonImmutable;
use Generator;
use RuntimeException;
use Throwable;

/**
 * Helpers for the daily delta files of Open Food Facts (`openfoodfacts_products_<start>_<end>.json.gz`,
 * one JSON product per line, UNIX instants).
 */
class DeltaFiles
{
    private const CHUNK = 65536;

    /**
     * @return array{starts_at: CarbonImmutable, ends_at: CarbonImmutable}|null Null when the name is not a delta file.
     */
    public static function parseName(string $file): ?array
    {
        if (preg_match('/^openfoodfacts_products_(\d{1,12})_(\d{1,12})\.json\.gz$/D', $file, $match) !== 1) {
            return null;
        }

        if ((int) $match[2] < (int) $match[1]) {
            return null;
        }

        return [
            'starts_at' => CarbonImmutable::createFromTimestampUTC((int) $match[1]),
            'ends_at' => CarbonImmutable::createFromTimestampUTC((int) $match[2]),
        ];
    }

    /**
     * The non-empty lines of a gzip file, read in streaming, every member of it; a line has no
     * length limit.
     *
     * @return Generator<int, string>
     *
     * @throws RuntimeException When the file is not a complete gzip stream.
     */
    public static function lines(string $gzPath): Generator
    {
        $handle = @fopen($gzPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Cannot open {$gzPath}.");
        }

        try {
            // Without this check a plain text file would be read as it is.
            if (fread($handle, 2) !== "\x1f\x8b") {
                throw new RuntimeException('Not a gzip file.');
            }
            rewind($handle);

            $context = inflate_init(ZLIB_ENCODING_GZIP);
            // Offset in the file where the gzip member being read starts.
            $member = 0;
            $buffer = '';

            while (true) {
                $chunk = fread($handle, self::CHUNK);
                if ($chunk === false || $chunk === '') {
                    break;
                }

                try {
                    $buffer .= @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);
                } catch (Throwable $e) {
                    throw new RuntimeException('Broken gzip stream: '.$e->getMessage(), 0, $e);
                }

                $start = 0;
                while (($end = strpos($buffer, "\n", $start)) !== false) {
                    $line = rtrim(substr($buffer, $start, $end - $start), "\r");
                    $start = $end + 1;

                    if ($line !== '') {
                        yield $line;
                    }
                }
                $buffer = (string) substr($buffer, $start);

                // A gzip file may hold several members one after the other: each is read with
                // a new context, from the byte after the end of the previous one. Bytes that do
                // not start a member are ignored, as gzip does with trailing data.
                if (inflate_get_status($context) === ZLIB_STREAM_END) {
                    $member += inflate_get_read_len($context);
                    fseek($handle, $member);
                    if (fread($handle, 2) !== "\x1f\x8b") {
                        break;
                    }

                    fseek($handle, $member);
                    $context = inflate_init(ZLIB_ENCODING_GZIP);
                }
            }

            if (inflate_get_status($context) !== ZLIB_STREAM_END) {
                throw new RuntimeException('Truncated gzip stream.');
            }

            $last = rtrim($buffer, "\r\n");
            if ($last !== '') {
                yield $last;
            }
        } finally {
            fclose($handle);
        }
    }
}
