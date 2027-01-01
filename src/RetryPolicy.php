<?php

namespace Notion;

use DateTimeImmutable;
use DateTimeZone;
use Notion\Exceptions\ApiException;
use Notion\Exceptions\ConflictException;
use Notion\Exceptions\RetryPolicyException;
use Psr\Http\Message\ResponseInterface;

/**
 * Retry policy for transient Notion API errors
 *
 * Rate limited (429), overloaded (529) and conflict responses are retried for
 * every HTTP method. Server errors (500 and 503) are only retried for
 * idempotent methods (GET and DELETE) to avoid repeating writes. Gateway errors
 * (502 and 504) are only retried for GET because a DELETE may already have
 * completed before the gateway failed.
 */
final readonly class RetryPolicy
{
    public const DEFAULT_MAX_RETRIES = 2;
    public const DEFAULT_INITIAL_DELAY_MS = 1000;
    public const DEFAULT_MAX_DELAY_MS = 60000;

    private const RETRYABLE_SERVER_ERRORS = [500, 503];
    private const RETRYABLE_GATEWAY_ERRORS = [502, 504];
    private const IDEMPOTENT_METHODS = ["GET", "DELETE"];

    /** @psalm-mutation-free */
    private function __construct(
        public int $maxRetries,
        public int $initialDelayMs,
        public int $maxDelayMs,
    ) {
    }

    /**
     * @param int $maxRetries Maximum number of retries after the first attempt
     * @param int $initialDelayMs Delay before the first retry, doubled on each retry
     * @param int $maxDelayMs Upper bound for any delay, including `Retry-After`
     *
     * @psalm-pure
     */
    public static function create(
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
        int $initialDelayMs = self::DEFAULT_INITIAL_DELAY_MS,
        int $maxDelayMs = self::DEFAULT_MAX_DELAY_MS,
    ): self {
        if ($maxRetries < 0) {
            throw RetryPolicyException::negativeMaxRetries();
        }

        if ($initialDelayMs < 0) {
            throw RetryPolicyException::negativeInitialDelay();
        }

        if ($maxDelayMs < $initialDelayMs) {
            throw RetryPolicyException::maxDelayLowerThanInitialDelay();
        }

        return new self($maxRetries, $initialDelayMs, $maxDelayMs);
    }

    /** @psalm-pure */
    public static function none(): self
    {
        return new self(0, 0, 0);
    }

    public function shouldRetry(string $method, ApiException $exception, int $retries): bool
    {
        if ($retries >= $this->maxRetries) {
            return false;
        }

        if ($exception instanceof ConflictException) {
            return true;
        }

        $status = $exception->response->getStatusCode();

        if ($status === 429) {
            return self::rateLimitReason($exception->response) !== "public_api_request_blocked";
        }

        if ($status === 529) {
            return true;
        }

        $upperMethod = strtoupper($method);

        if (in_array($status, self::RETRYABLE_GATEWAY_ERRORS, true)) {
            return $upperMethod === "GET";
        }

        return in_array($status, self::RETRYABLE_SERVER_ERRORS, true)
            && in_array($upperMethod, self::IDEMPOTENT_METHODS, true);
    }

    /** Milliseconds to wait before the next retry. */
    public function delayMs(ResponseInterface $response, int $retries): int
    {
        $baseDelay = $this->retryAfterMs($response) ?? $this->backoffDelayMs($retries);
        $maxJitter = min(intdiv($baseDelay, 4), $this->maxDelayMs - $baseDelay);
        $jitter = $maxJitter > 0 ? random_int(0, $maxJitter) : 0;

        return $baseDelay + $jitter;
    }

    private function backoffDelayMs(int $retries): int
    {
        if ($this->initialDelayMs === 0) {
            return 0;
        }

        $delay = $this->initialDelayMs;
        for ($i = 0; $i < $retries; $i++) {
            if ($delay > intdiv($this->maxDelayMs, 2)) {
                return $this->maxDelayMs;
            }

            $delay *= 2;
        }

        return min($this->maxDelayMs, $delay);
    }

    private function retryAfterMs(ResponseInterface $response): int|null
    {
        $retryAfter = trim($response->getHeaderLine("Retry-After"));

        if ($retryAfter === "") {
            return null;
        }

        if (ctype_digit($retryAfter)) {
            $normalized = ltrim($retryAfter, "0");
            if ($normalized === "") {
                return 0;
            }

            $maxSeconds = intdiv($this->maxDelayMs, 1000);
            if (
                strlen($normalized) > strlen((string) $maxSeconds) ||
                (int) $normalized > $maxSeconds
            ) {
                return $this->maxDelayMs;
            }

            return (int) $normalized * 1000;
        }

        $date = DateTimeImmutable::createFromFormat("!" . DATE_RFC7231, $retryAfter, new DateTimeZone("UTC"));
        if ($date === false) {
            return null;
        }

        $seconds = max(0, $date->getTimestamp() - time());
        if ($seconds > intdiv($this->maxDelayMs, 1000)) {
            return $this->maxDelayMs;
        }

        return $seconds * 1000;
    }

    private static function rateLimitReason(ResponseInterface $response): string|null
    {
        /** @var mixed $body */
        $body = json_decode((string) $response->getBody(), true);

        if (!is_array($body) || !is_array($body["additional_data"] ?? null)) {
            return null;
        }

        /** @var mixed $reason */
        $reason = $body["additional_data"]["rate_limit_reason"] ?? null;

        return is_string($reason) ? $reason : null;
    }
}
