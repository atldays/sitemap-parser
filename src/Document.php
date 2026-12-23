<?php

declare(strict_types=1);

namespace Atldays\Sitemap;

final readonly class Document
{
    /**
     * @param list<Url> $urls
     * @param list<SitemapReference> $sitemaps
     */
    public function __construct(
        public DocumentType $type,
        private array $urls,
        private array $sitemaps,
    ) {}

    /** @return list<Url> */
    public function urls(): array
    {
        return $this->urls;
    }

    /** @return list<SitemapReference> */
    public function sitemaps(): array
    {
        return $this->sitemaps;
    }
}
