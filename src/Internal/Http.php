<?php

declare(strict_types=1);

namespace Atldays\Sitemap\Internal;

use Atldays\Sitemap\Document;
use Atldays\Sitemap\Exceptions\TransferException;
use GuzzleHttp\Psr7\{Request, Uri, UriResolver};
use InvalidArgumentException;
use Psr\Http\Client\{ClientExceptionInterface, ClientInterface};
use RuntimeException;

/** @internal */
final readonly class Http
{
    public function __construct(private ClientInterface $client, private Reader $reader) {}

    public function fetch(string $url): Document
    {
        $origin = Location::origin($url);
        for ($redirects = 0; $redirects <= 3; $redirects++) {
            try {
                $response = $this->client->sendRequest(new Request('GET', $url, ['Accept' => 'application/xml, text/xml, application/gzip, */*']));
            } catch (ClientExceptionInterface|RuntimeException $error) {
                throw new TransferException('Sitemap request failed.', previous: $error);
            }

            $body = $response->getBody();
            try {
                $status = $response->getStatusCode();
                if ($status === 200) {
                    return $this->reader->read($body);
                }
                $location = $response->getHeaderLine('Location');
                if (!in_array($status, [301, 302, 303, 307, 308], true) || $location === '') {
                    throw new TransferException("Unexpected sitemap HTTP status $status.", $status);
                }
                $url = Location::request((string)UriResolver::resolve(new Uri($url), new Uri($location)), $origin);
            } catch (InvalidArgumentException $error) {
                throw new TransferException('Invalid HTTP redirect.', previous: $error);
            } finally {
                $body->close();
            }
        }

        throw new TransferException('Too many HTTP redirects.');
    }
}
