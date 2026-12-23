<?php

declare(strict_types=1);

namespace Atldays\Sitemap;

use Atldays\Sitemap\Exceptions\LimitExceeded;
use Atldays\Sitemap\Internal\{Http, Location, Reader};
use Generator;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use Psr\Http\Client\ClientInterface;

final class Sitemap
{
    private int $maxDepth = 5;

    private int $maxDocuments = 1000;

    private int $maxUrls = 100000;

    private int $maxBytes = 52428800;

    private int $maxEntries = 50000;

    private function __construct(private ClientInterface $client) {}

    public static function create(): self
    {
        return new self(new Client([
            'connect_timeout' => 5,
            'timeout' => 20,
            'stream' => true,
            'decode_content' => false,
            'allow_redirects' => false,
        ]));
    }

    public function withHttpClient(ClientInterface $client): self
    {
        $copy = clone $this;
        $copy->client = $client;

        return $copy;
    }

    public function withMaxBytes(int $bytes): self
    {
        $copy = clone $this;
        $copy->maxBytes = self::positive($bytes);

        return $copy;
    }

    public function withMaxEntries(int $entries): self
    {
        $copy = clone $this;
        $copy->maxEntries = self::positive($entries);

        return $copy;
    }

    public function withMaxDepth(int $depth): self
    {
        if ($depth < 0) {
            throw new InvalidArgumentException('Depth cannot be negative.');
        }
        $copy = clone $this;
        $copy->maxDepth = $depth;

        return $copy;
    }

    public function withMaxDocuments(int $documents): self
    {
        $copy = clone $this;
        $copy->maxDocuments = self::positive($documents);

        return $copy;
    }

    public function withMaxUrls(int $urls): self
    {
        $copy = clone $this;
        $copy->maxUrls = self::positive($urls);

        return $copy;
    }

    public function parse(string $url): Document
    {
        return (new Http($this->client, $this->reader()))->fetch(Location::request($url));
    }

    public function parseXml(string $xml): Document
    {
        return $this->reader()->read(Utils::streamFor($xml));
    }

    /** @param resource $stream */
    public function parseStream($stream): Document
    {
        if (!is_resource($stream) || get_resource_type($stream) !== 'stream') {
            throw new InvalidArgumentException('Expected an open stream.');
        }
        $body = Utils::streamFor($stream);
        try {
            return $this->reader()->read($body);
        } finally {
            $body->detach();
        }
    }

    /** @return Generator<int, Url> */
    public function urls(string $url): Generator
    {
        $root = Location::request($url);
        $origin = Location::origin($root);
        $pending = [[$root, 0]];
        $visited = [$root => true];
        $count = 0;
        while ($pending) {
            [$current, $depth] = array_pop($pending);
            $document = $this->parse($current);
            foreach ($document->urls() as $entry) {
                if (++$count > $this->maxUrls) {
                    throw new LimitExceeded('Too many URLs across all documents.');
                }
                yield $entry;
            }

            $children = [];
            foreach ($document->sitemaps() as $reference) {
                $next = Location::request($reference->loc, $origin);
                if (isset($visited[$next])) {
                    continue;
                }
                if ($depth >= $this->maxDepth || count($visited) >= $this->maxDocuments) {
                    throw new LimitExceeded('Sitemap depth or document limit exceeded.');
                }
                $visited[$next] = true;
                $children[] = [$next, $depth + 1];
            }
            unset($document);
            foreach (array_reverse($children) as $child) {
                $pending[] = $child;
            }
        }
    }

    private function reader(): Reader
    {
        return new Reader($this->maxBytes, $this->maxEntries);
    }

    private static function positive(int $value): int
    {
        if ($value < 1) {
            throw new InvalidArgumentException('Limits must be positive.');
        }

        return $value;
    }
}
