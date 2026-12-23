# Sitemap Parser

[![Latest Version on Packagist](https://img.shields.io/packagist/v/atldays/sitemap-parser.svg?logo=packagist&style=for-the-badge)](https://packagist.org/packages/atldays/sitemap-parser)
[![Total Downloads](https://img.shields.io/packagist/dt/atldays/sitemap-parser.svg?style=for-the-badge&color=blue)](https://packagist.org/packages/atldays/sitemap-parser/stats)
[![CI](https://img.shields.io/github/actions/workflow/status/atldays/sitemap-parser/ci.yml?style=for-the-badge&label=CI)](https://github.com/atldays/sitemap-parser/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg?style=for-the-badge)](LICENSE.md)

`atldays/sitemap-parser` is a PHP library for reading XML sitemaps, nested sitemap indexes and gzip-compressed `.xml.gz` files. Pass an HTTP URL, an XML string or a PHP stream to extract page URLs, last modification dates, change frequencies and priorities.

Use `parse()` when you want to choose individual files from an index. Use `urls()` to walk nested sitemaps and receive typed URL records in document order.

## Installation

Requires PHP 8.2 or newer with libxml, XMLReader and zlib. Composer installs Guzzle as the default HTTP client.

Install the stable package from [Packagist](https://packagist.org/packages/atldays/sitemap-parser).

```bash
composer require atldays/sitemap-parser:^1.0
```

## Quick Start

```php
use Atldays\Sitemap\Sitemap;

$parser = Sitemap::create()
    ->withMaxDepth(3)
    ->withMaxDocuments(200)
    ->withMaxUrls(100_000);

foreach ($parser->urls('https://example.com/sitemap.xml') as $url) {
    echo $url->loc, PHP_EOL;
    echo $url->lastModified?->format('Y-m-d'), PHP_EOL;
}
```

Each `Url` has a string `loc`, an optional `DateTimeImmutable` in `lastModified`, a nullable `changeFrequency` and a nullable float `priority`. Date-only values use midnight UTC. Missing or invalid optional fields become `null`.

## Reading a Single Document

```php
use Atldays\Sitemap\DocumentType;

$document = $parser->parse('https://example.com/sitemap.xml');

if ($document->type === DocumentType::Index) {
    foreach ($document->sitemaps() as $reference) {
        echo $reference->loc, PHP_EOL;
    }
} else {
    foreach ($document->urls() as $url) {
        echo $url->loc, PHP_EOL;
    }
}
```

A `SitemapReference` contains `loc` and `lastModified`. Reading an index does not fetch its children. Validate any references yourself before using them as new starting URLs.

## Local XML and Streams

```php
$document = $parser->parseXml('<urlset><url><loc>https://example.com/</loc></url></urlset>');

$stream = fopen('sitemap.xml.gz', 'rb');
try {
    $document = $parser->parseStream($stream);
} finally {
    fclose($stream);
}
```

The parser reads from the current stream position and leaves your stream open. It detects gzip from the bytes, independently of the filename. Both the standard sitemap namespace and unqualified XML are supported. Extension fields such as image locations are ignored.

## HTTP Client

Pass a PSR-18 client to configure proxies, timeouts and transport middleware.

```php
use GuzzleHttp\Client;

$client = new Client([
    'connect_timeout' => 3,
    'timeout' => 15,
    'allow_redirects' => false,
    'decode_content' => false,
]);

$parser = Sitemap::create()->withHttpClient($client);
```

Use a trusted starting URL. Automatic traversal requests only HTTP(S) documents on the same origin as the root. Redirects are limited to three hops on that origin. A custom client must return redirect responses without following them. Apply your own network policy, timeouts and response size limits if a client buffers responses before returning them. No page listed in a URL set is fetched.

## Limits and Ordering

| Method | Default | Scope |
| --- | ---: | --- |
| `withMaxBytes()` | 52,428,800 | Each input and its decompressed XML |
| `withMaxEntries()` | 50,000 | Records per document, including duplicates and invalid entries |
| `withMaxDepth()` | 5 | Nested indexes and URL sets, with the root at depth 0 |
| `withMaxDocuments()` | 1,000 | Distinct sitemap URLs including the root |
| `withMaxUrls()` | 100,000 | Total records yielded by one traversal |

Each configuration method returns a new parser. Depth, document and total URL limits apply to `urls()`. Byte and entry limits apply to all inputs.

The parser reads in chunks, uses temporary disk space for XML and validates one complete document with XMLReader before returning its records. Allow memory for one document and the list of known sitemap URLs. Traversal is lazy between documents. Stopping iteration prevents further requests.

Within a document, the first occurrence of each location wins. Missing, non-HTTP(S) and credential-bearing locations are skipped. URLs appearing in separate files are returned separately. Repeated sitemap references and cycles are skipped.

## Handling Errors

All parser errors extend `Atldays\Sitemap\Exceptions\SitemapException`.

- `InvalidSitemap` covers malformed XML, unsupported roots, DTDs and invalid gzip.
- `TransferException` covers network, stream and HTTP status failures.
- `DisallowedUrl` indicates an unsafe request or a change of origin.
- `LimitExceeded` stops processing when a configured limit is crossed.

An empty `<urlset/>` is valid. An empty response is an error. A traversal can yield records from earlier documents before a later request fails. Stage results until iteration finishes if you need an atomic import.

## Testing

```bash
composer check
```

## Contributing

See [CONTRIBUTING](CONTRIBUTING.md) for local setup and code style.

## Security

Please follow the [security policy](SECURITY.md) to report a vulnerability.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
