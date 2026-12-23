<?php

declare(strict_types=1);

namespace Tests;

use Atldays\Sitemap\Exceptions\{DisallowedUrl, LimitExceeded, TransferException};
use Atldays\Sitemap\Sitemap;
use GuzzleHttp\{Client, HandlerStack, Middleware};
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\{PumpStream, Request, Response};
use PHPUnit\Framework\TestCase;

final class TraversalTest extends TestCase
{
    private const ROOT = 'https://example.org/root';

    private const LEAF = '<urlset><url><loc>https://example.org/item</loc></url></urlset>';

    private array $history = [];

    private function parser(Response|ConnectException ...$queue): Sitemap
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));

        return Sitemap::create()->withHttpClient(new Client(['handler' => $stack]));
    }

    private function index(string ...$urls): Response
    {
        $xml = '<sitemapindex>';
        foreach ($urls as $url) {
            $xml .= "<sitemap><loc>$url</loc></sitemap>";
        }

        return new Response(200, [], $xml . '</sitemapindex>');
    }

    public function test_parse_never_requests_children(): void
    {
        $parser = $this->parser($this->index('https://example.org/child'));
        self::assertCount(1, $parser->parse(self::ROOT)->sitemaps());
        self::assertCount(1, $this->history);
    }

    public function test_lazy_depth_first_traversal_skips_cycles_and_repeated_references(): void
    {
        $parser = $this->parser(
            $this->index('https://example.org/one', 'https://example.org/two', 'https://example.org/one#fragment'),
            $this->index(self::ROOT, 'https://example.org/three'),
            new Response(200, [], gzencode(self::LEAF)),
            new Response(200, [], str_replace('item', 'second', self::LEAF)),
        );
        $urls = $parser->urls(self::ROOT);
        self::assertCount(0, $this->history);
        self::assertSame('https://example.org/item', $urls->current()->loc);
        self::assertCount(3, $this->history);
        $urls->next();
        self::assertSame('https://example.org/second', $urls->current()->loc);
        $urls->next();
        self::assertFalse($urls->valid());
        self::assertCount(4, $this->history);
    }

    public function test_url_limit_spans_documents(): void
    {
        $parser = $this->parser($this->index('https://example.org/1', 'https://example.org/2'), new Response(200, [], self::LEAF), new Response(200, [], self::LEAF));
        $this->expectException(LimitExceeded::class);
        iterator_to_array($parser->withMaxUrls(1)->urls(self::ROOT));
    }

    public function test_document_limit_includes_the_root(): void
    {
        $this->expectException(LimitExceeded::class);
        iterator_to_array($this->parser($this->index('https://example.org/child'))->withMaxDocuments(1)->urls(self::ROOT));
    }

    public function test_depth_limit(): void
    {
        $this->expectException(LimitExceeded::class);
        iterator_to_array($this->parser($this->index('https://example.org/child'))->withMaxDepth(0)->urls(self::ROOT));
    }

    public function test_relative_redirect_within_the_same_origin(): void
    {
        $parser = $this->parser(new Response(302, ['Location' => '/moved']), new Response(200, [], self::LEAF));
        self::assertCount(1, $parser->parse(self::ROOT)->urls());
        self::assertSame('https://example.org/moved', (string)$this->history[1]['request']->getUri());
    }

    public function test_redirect_loop_is_bounded(): void
    {
        $parser = $this->parser(...array_fill(0, 4, new Response(301, ['Location' => '/loop'])));
        $this->expectException(TransferException::class);
        $parser->parse(self::ROOT);
    }

    public function test_cross_origin_redirect_is_rejected(): void
    {
        $this->expectException(DisallowedUrl::class);
        $this->parser(new Response(302, ['Location' => '//other.example.org/map.xml']))->parse(self::ROOT);
    }

    public function test_cross_origin_sitemap_is_never_requested(): void
    {
        $this->expectException(DisallowedUrl::class);
        iterator_to_array($this->parser($this->index('http://example.org/child'))->urls(self::ROOT));
    }

    public function test_invalid_starting_url(): void
    {
        $this->expectException(DisallowedUrl::class);
        $this->parser()->parse('file:///tmp/map.xml');
    }

    public function test_http_errors_do_not_include_query_parameters(): void
    {
        $this->expectException(TransferException::class);
        $this->expectExceptionCode(503);
        $this->expectExceptionMessageMatches('/^Unexpected sitemap HTTP status 503\.$/');
        $this->parser(new Response(503))->parse(self::ROOT . '?key=private');
    }

    public function test_connection_failure_preserves_the_previous_exception(): void
    {
        $error = new ConnectException('offline', new Request('GET', self::ROOT));
        try {
            $this->parser($error)->parse(self::ROOT);
            self::fail('Expected a transfer exception.');
        } catch (TransferException $exception) {
            self::assertSame($error, $exception->getPrevious());
        }
    }

    public function test_non_seekable_stream_with_split_gzip_header(): void
    {
        $bytes = str_split(gzencode(self::LEAF));
        $body = new PumpStream(static function () use (&$bytes) {
            return array_shift($bytes) ?? false;
        });
        self::assertCount(1, $this->parser(new Response(200, [], $body))->parse(self::ROOT)->urls());
    }
}
