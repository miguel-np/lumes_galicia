<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use Symfony\Component\HttpClient\Response\MockResponse;

final class SyntheticHttpResponseFactory
{
    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        $host = parse_url($url, PHP_URL_HOST);
        if ('nominatim.openstreetmap.org' === $host) {
            return new MockResponse('{"address":{"municipality":"Synthetic municipality","state":"Synthetic province"}}', ['response_headers' => ['content-type: application/json']]);
        }
        if (in_array($host, ['vision.googleapis.com', 'rekognition.eu-west-1.amazonaws.com', 'api.thehive.ai'], true)) {
            return new MockResponse('{}', ['http_code' => 200]);
        }

        return new MockResponse('{}', ['http_code' => 503]);
    }
}
