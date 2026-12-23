<?php

declare(strict_types=1);

namespace Atldays\Sitemap;

use DateTimeImmutable;

final readonly class Url
{
    public function __construct(
        public string $loc,
        public ?DateTimeImmutable $lastModified = null,
        public ?string $changeFrequency = null,
        public ?float $priority = null,
    ) {}
}
