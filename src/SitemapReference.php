<?php

declare(strict_types=1);

namespace Atldays\Sitemap;

use DateTimeImmutable;

final readonly class SitemapReference
{
    public function __construct(public string $loc, public ?DateTimeImmutable $lastModified = null) {}
}
