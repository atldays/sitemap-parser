<?php

declare(strict_types=1);

namespace Atldays\Sitemap;

enum DocumentType: string
{
    case Index = 'sitemapindex';
    case UrlSet = 'urlset';
}
