<?php

namespace Notion\Infrastructure;

use Notion\Configuration;
use Notion\Exceptions\ApiException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class Http
{
    public static function parseBody(ResponseInterface $response): array
    {
        /** @var array */
        $body = json_decode((string) $response->getBody(), true);

        if ($response->getStatusCode() >= 400) {
            throw ApiException::fromResponse($response);
        }

        return $body;
    }

    public static function encodePathSegment(string $segment): string
    {
        if (self::isDotSegment($segment)) {
            throw new \InvalidArgumentException("Invalid path segment: '{$segment}'.");
        }

        return rawurlencode($segment);
    }

    /**
     * Appends a repeated query parameter to a URI, preserving already percent-encoded values.
     *
     * @param string[] $values
     */
    public static function appendRepeatedQueryParam(string $uri, string $name, array $values): string
    {
        if (empty($values)) {
            return $uri;
        }

        $encodedName = rawurlencode($name);
        $query = implode("&", array_map(
            fn (string $value) => "{$encodedName}=" . rawurlencode(rawurldecode($value)),
            $values,
        ));

        $separator = str_contains($uri, "?") ? "&" : "?";

        return $uri . $separator . $query;
    }

    public static function createRequest(string $uri, Configuration $config): RequestInterface
    {
        self::assertNoDotSegmentsInUri($uri);

        return $config->requestFactory
            ->createRequest("GET", $uri)
            ->withHeader("Authorization", "Bearer {$config->token}")
            ->withHeader("Notion-Version", $config->version);
    }

    public static function createAuthRequest(
        string $uri,
        Configuration $config,
        string $clientId,
        string $clientSecret,
    ): RequestInterface {
        self::assertNoDotSegmentsInUri($uri);

        return $config->requestFactory
            ->createRequest("GET", $uri)
            ->withHeader("Authorization", "Basic " . base64_encode("{$clientId}:{$clientSecret}"))
            ->withHeader("Notion-Version", $config->version);
    }

    public static function sendRequest(RequestInterface $request, Configuration $config): array
    {
        $policy = $config->retryPolicy;
        $retries = 0;

        while (true) {
            $response = $config->httpClient->sendRequest($request);

            try {
                return self::parseBody($response);
            } catch (ApiException $e) {
                if (!$policy->shouldRetry($request->getMethod(), $e, $retries)) {
                    throw $e;
                }
            }

            $delayMs = $policy->delayMs($response, $retries);
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }

            $body = $request->getBody();
            if ($body->isSeekable()) {
                $body->rewind();
            }

            $retries++;
        }
    }

    private static function assertNoDotSegmentsInUri(string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path)) {
            return;
        }

        foreach (explode("/", $path) as $segment) {
            if (self::isDotSegment($segment)) {
                throw new \InvalidArgumentException("URI path must not contain dot segments: '{$uri}'.");
            }
        }
    }

    private static function isDotSegment(string $segment): bool
    {
        $decoded = $segment;
        while (($next = rawurldecode($decoded)) !== $decoded) {
            $decoded = $next;
        }

        return $decoded === "." || $decoded === "..";
    }
}
