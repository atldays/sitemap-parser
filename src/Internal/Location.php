<?php

declare(strict_types=1);

namespace Atldays\Sitemap\Internal;

use Atldays\Sitemap\Exceptions\DisallowedUrl;
use GuzzleHttp\Psr7\Uri;

/** @internal */
final class Location
{
    public static function normalize(string $value): ?string
    {
        $location = preg_replace_callback(
            '/[^a-zA-Z0-9\-._~:\/?#\[\]@!$&\'()*+,;=%]/',
            static fn (array $match): string => rawurlencode($match[0]),
            trim($value),
        );

        if ($location === null || !filter_var($location, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($location);

        if (!$parts || !isset($parts['host'], $parts['scheme']) || isset($parts['user']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        return $location;
    }

    public static function request(string $url, ?string $origin = null): string
    {
        $safe = self::normalize($url) ?? throw new DisallowedUrl('Expected an absolute HTTP(S) sitemap URL without credentials.');
        $uri = (new Uri($safe))->withFragment('');
        if ($origin !== null && self::origin((string)$uri) !== $origin) {
            throw new DisallowedUrl('A sitemap points outside the trusted origin.');
        }

        return (string)$uri;
    }

    public static function origin(string $url): string
    {
        $uri = new Uri($url);

        return $uri->getScheme() . '://' . $uri->getAuthority();
    }
}
