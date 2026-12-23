<?php

declare(strict_types=1);

namespace Atldays\Sitemap\Internal;

use Atldays\Sitemap\Exceptions\{InvalidSitemap, LimitExceeded, TransferException};
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** @internal */
final class Input
{
    /** @return resource */
    public static function spool(StreamInterface $body, int $limit)
    {
        $file = tmpfile();
        if (!$file) {
            throw new TransferException('Cannot open temporary storage for the sitemap.');
        }

        $prefix = '';
        $decoder = null;
        $bytes = $decoded = 0;

        while (true) {
            try {
                $chunk = $body->read(4096);
            } catch (RuntimeException $error) {
                throw new TransferException('Failed to read the sitemap stream.', previous: $error);
            }
            if ($chunk === '') {
                if (!$body->eof()) {
                    throw new TransferException('The sitemap stream stopped responding.');
                }
                break;
            }

            $bytes += strlen($chunk);
            if ($bytes > $limit) {
                throw new LimitExceeded('The sitemap exceeds the input byte limit.');
            }
            if ($decoder === null) {
                $prefix .= $chunk;
                if (strlen($prefix) < 2) {
                    continue;
                }
                $chunk = $prefix;
                $decoder = false;
                if (str_starts_with($prefix, "\x1f\x8b")) {
                    $decoder = inflate_init(ZLIB_ENCODING_GZIP) ?: throw new InvalidSitemap('Cannot initialize gzip.');
                }
            }

            if ($decoder !== false) {
                $chunk = @inflate_add($decoder, $chunk);
                if ($chunk === false || inflate_get_read_len($decoder) !== $bytes) {
                    throw new InvalidSitemap('Invalid gzip data.');
                }
            }

            $decoded += strlen($chunk);
            if ($decoded > $limit) {
                throw new LimitExceeded('The sitemap exceeds the decompressed byte limit.');
            }
            if (fwrite($file, $chunk) !== strlen($chunk)) {
                throw new TransferException('Failed to store the sitemap.');
            }
        }

        if ($decoder && inflate_get_status($decoder) !== ZLIB_STREAM_END) {
            throw new InvalidSitemap('Incomplete gzip data.');
        }
        if ($decoded === 0) {
            throw new InvalidSitemap('Empty response body.');
        }
        rewind($file);

        return $file;
    }
}
