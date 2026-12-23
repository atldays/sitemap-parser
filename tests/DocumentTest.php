<?php

declare(strict_types=1);

namespace Tests;

use Atldays\Sitemap\{DocumentType, Sitemap};
use Atldays\Sitemap\Exceptions\{InvalidSitemap, LimitExceeded};
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    public function test_metadata_namespaces_and_order(): void
    {
        $xml = <<<'XML'
        <s:urlset xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="urn:images">
          <s:url>
            <image:loc>https://example.org/image</image:loc>
            <s:loc>https://example.org/b?x=2&amp;page=1</s:loc>
            <s:lastmod>2026-01-02T12:30:00+02:00</s:lastmod>
            <s:priority>0.25</s:priority>
            <s:changefreq>weekly</s:changefreq>
          </s:url>
          <s:url>
            <s:loc><![CDATA[ https://example.org/a é?p=1&q=%20 ]]></s:loc>
            <s:lastmod>2026-02-31</s:lastmod>
            <s:priority>1.1</s:priority>
            <s:changefreq>later</s:changefreq>
          </s:url>
          <s:url><s:loc>https://example.org/b?x=2&amp;page=1</s:loc></s:url>
        </s:urlset>
        XML;

        $document = Sitemap::create()->parseXml($xml);
        self::assertSame(DocumentType::UrlSet, $document->type);
        self::assertSame([], $document->sitemaps());
        self::assertCount(2, $document->urls());
        [$first, $second] = $document->urls();
        self::assertSame('https://example.org/b?x=2&page=1', $first->loc);
        self::assertSame('2026-01-02T12:30:00+02:00', $first->lastModified?->format('c'));
        self::assertSame('weekly', $first->changeFrequency);
        self::assertSame(0.25, $first->priority);
        self::assertSame('https://example.org/a%20%C3%A9?p=1&q=%20', $second->loc);
        self::assertNull($second->changeFrequency);
        self::assertNull($second->priority);
        self::assertNull($second->lastModified);
    }

    public function test_index_from_gzip_stream_retains_the_first_reference(): void
    {
        $stream = fopen('php://temp', 'w+b');
        $xml = '<sitemapindex><sitemap><loc>https://example.org/1</loc><lastmod>2025-11-24</lastmod></sitemap><sitemap><loc>https://example.org/1</loc></sitemap></sitemapindex>';
        fwrite($stream, gzencode($xml));
        rewind($stream);
        $document = Sitemap::create()->parseStream($stream);
        self::assertIsResource($stream);
        fclose($stream);
        self::assertSame(DocumentType::Index, $document->type);
        self::assertSame([], $document->urls());
        self::assertCount(1, $document->sitemaps());
        self::assertSame('https://example.org/1', $document->sitemaps()[0]->loc);
        self::assertSame('2025-11-24T00:00:00+00:00', $document->sitemaps()[0]->lastModified?->format('c'));
    }

    public function test_reads_multiple_compressed_chunks(): void
    {
        $xml = '<urlset>';
        for ($i = 0; $i < 2000; $i++) {
            $xml .= "<url><loc>https://example.org/$i</loc></url>";
        }
        $compressed = gzencode($xml . '</urlset>');
        self::assertGreaterThan(4096, strlen($compressed));
        self::assertCount(2000, Sitemap::create()->parseXml($compressed)->urls());
    }

    public function test_missing_unsafe_and_unrelated_locations_are_ignored(): void
    {
        $xml = <<<'XML'
        <urlset>
          <url/><url><loc>relative</loc></url>
          <url><loc>file:///map.xml</loc></url>
          <url><loc>https://user@example.org/a</loc></url>
          <url><loc>ftp://example.org/a</loc></url>
          <url><item><loc>https://example.org/ignore</loc></item></url>
          <sitemap><loc>https://example.org/ignore</loc></sitemap>
        </urlset>
        XML;
        self::assertSame([], Sitemap::create()->parseXml($xml)->urls());
        self::assertSame([], Sitemap::create()->parseXml('<urlset/>')->urls());
    }

    public static function invalidData(): iterable
    {
        yield 'empty' => [''];
        yield 'html' => ['<html/>'];
        yield 'foreign namespace' => ['<urlset xmlns="urn:other"/>'];
        yield 'malformed after a valid record' => ['<urlset><url><loc>https://example.org/a</loc></url>'];
        yield 'doctype' => ['<!DOCTYPE urlset><urlset/>'];
        yield 'entity' => ['<!DOCTYPE urlset [<!ENTITY e "example">]><urlset><url><loc>&e;</loc></url></urlset>'];
        yield 'truncated gzip' => [substr(gzencode('<urlset/>'), 0, -4)];
        yield 'bad gzip' => ["\x1f\x8bnotgzip"];
        yield 'trailing data' => [gzencode('<urlset/>') . 'junk'];
    }

    #[DataProvider('invalidData')]
    public function test_invalid_documents_do_not_look_empty(string $xml): void
    {
        $previous = libxml_use_internal_errors(false);
        try {
            $this->expectException(InvalidSitemap::class);
            Sitemap::create()->parseXml($xml);
        } finally {
            self::assertFalse(libxml_use_internal_errors());
            libxml_use_internal_errors($previous);
        }
    }

    public function test_entry_limit_counts_even_skipped_entries(): void
    {
        $this->expectException(LimitExceeded::class);
        Sitemap::create()->withMaxEntries(1)->parseXml('<urlset><url/><url/></urlset>');
    }

    public function test_input_limit_is_inclusive_and_configuration_is_immutable(): void
    {
        $xml = '<urlset/>';
        $parser = Sitemap::create();
        $small = $parser->withMaxBytes(8);
        self::assertSame([], $parser->withMaxBytes(9)->parseXml($xml)->urls());
        $this->expectException(LimitExceeded::class);
        $small->parseXml($xml);
    }

    public function test_decompressed_byte_limit(): void
    {
        $this->expectException(LimitExceeded::class);
        Sitemap::create()->withMaxBytes(1024)->parseXml(gzencode('<urlset>' . str_repeat(' ', 65536) . '</urlset>'));
    }

    public function test_invalid_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Sitemap::create()->withMaxUrls(0);
    }

    public function test_negative_depth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Sitemap::create()->withMaxDepth(-1);
    }
}
