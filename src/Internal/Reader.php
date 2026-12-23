<?php

declare(strict_types=1);

namespace Atldays\Sitemap\Internal;

use Atldays\Sitemap\{Document, DocumentType, SitemapReference, Url};
use Atldays\Sitemap\Exceptions\{InvalidSitemap, LimitExceeded};
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\StreamInterface;
use XMLReader;

/** @internal */
final readonly class Reader
{
    public function __construct(private int $maxBytes, private int $maxEntries) {}

    public function read(StreamInterface $stream): Document
    {
        $file = Input::spool($stream, $this->maxBytes);
        $xml = new XMLReader;
        $previous = libxml_use_internal_errors(true);
        $existing = count(libxml_get_errors());

        try {
            $uri = stream_get_meta_data($file)['uri'] ?? throw new InvalidSitemap('Missing input path.');
            if (!$xml->open($uri, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
                throw new InvalidSitemap('Could not open sitemap XML.');
            }
            $xml->setParserProperty(XMLReader::LOADDTD, false);
            $xml->setParserProperty(XMLReader::SUBST_ENTITIES, false);
            $xml->setParserProperty(XMLReader::VALIDATE, false);

            $document = $this->parse($xml);
            if (count(libxml_get_errors()) > $existing) {
                throw new InvalidSitemap('Malformed sitemap XML.');
            }

            return $document;
        } finally {
            $xml->close();
            fclose($file);
            if ($existing === 0) {
                libxml_clear_errors();
            }
            libxml_use_internal_errors($previous);
        }
    }

    private function parse(XMLReader $xml): Document
    {
        $type = null;
        $namespace = '';
        $entries = 0;
        $urls = $sitemaps = [];

        while ($xml->read()) {
            if ($xml->nodeType === XMLReader::DOC_TYPE) {
                throw new InvalidSitemap('Document type declarations are forbidden.');
            }
            if ($xml->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($xml->depth === 0) {
                $type = DocumentType::tryFrom($xml->localName);
                $namespace = $xml->namespaceURI;
                if (!$type || !in_array($namespace, ['', 'http://www.sitemaps.org/schemas/sitemap/0.9'], true)) {
                    throw new InvalidSitemap('Expected a sitemap index or URL set.');
                }

                continue;
            }
            if ($xml->depth !== 1 || $xml->namespaceURI !== $namespace || $xml->localName !== ($type === DocumentType::Index ? 'sitemap' : 'url')) {
                continue;
            }
            if (++$entries > $this->maxEntries) {
                throw new LimitExceeded('Too many entries in a single sitemap.');
            }

            $fields = $this->fields($xml, $namespace);
            $loc = Location::normalize($fields['loc'] ?? '');
            if ($loc === null || isset($urls[$loc]) || isset($sitemaps[$loc])) {
                continue;
            }
            $date = $this->date($fields['lastmod'] ?? '');
            if ($type === DocumentType::Index) {
                $sitemaps[$loc] = new SitemapReference($loc, $date);

                continue;
            }

            $frequency = $fields['changefreq'] ?? '';
            $priority = $fields['priority'] ?? '';
            $urls[$loc] = new Url(
                $loc,
                $date,
                in_array($frequency, ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'], true) ? $frequency : null,
                is_numeric($priority) && $priority >= 0 && $priority <= 1 ? (float)$priority : null,
            );
        }

        return new Document($type ?? throw new InvalidSitemap('Missing sitemap root.'), array_values($urls), array_values($sitemaps));
    }

    /** @return array<string, string> */
    private function fields(XMLReader $xml, string $namespace): array
    {
        $fields = [];
        if ($xml->isEmptyElement) {
            return [];
        }
        while ($xml->read() && $xml->depth > 1) {
            if ($xml->depth === 2 && $xml->nodeType === XMLReader::ELEMENT && $xml->namespaceURI === $namespace && in_array($xml->localName, ['loc', 'lastmod', 'changefreq', 'priority'], true)) {
                $fields[$xml->localName] ??= trim($xml->readString());
            }
        }

        return $fields;
    }

    private function date(string $value): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:\d{2}))?$/D', $value)) {
            return null;
        }

        try {
            $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));

            return DateTimeImmutable::getLastErrors() === false ? $date : null;
        } catch (\Exception) {
            return null;
        }
    }
}
