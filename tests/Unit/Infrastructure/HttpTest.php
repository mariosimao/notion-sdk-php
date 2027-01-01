<?php

namespace Notion\Test\Unit\Infrastructure;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use Notion\Configuration;
use Notion\Exceptions\ApiException;
use Notion\Exceptions\ConflictException;
use Notion\Infrastructure\Http;
use Notion\Notion;
use Notion\Pages\Markdown\InsertContent;
use Notion\Pages\Page;
use Notion\Pages\PageParent;
use Notion\RetryPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class HttpTest extends TestCase
{
    public function test_append_repeated_query_param(): void
    {
        $uri = Http::appendRepeatedQueryParam(
            "https://api.notion.com/v1/pages/123",
            "filter_properties",
            ["title", "%3AUPp", "a b", "Discount %"],
        );

        $this->assertSame(
            "https://api.notion.com/v1/pages/123"
                . "?filter_properties=title&filter_properties=%3AUPp"
                . "&filter_properties=a%20b&filter_properties=Discount%20%25",
            $uri,
        );
    }

    public function test_append_repeated_query_param_preserves_existing_query_string(): void
    {
        $uri = Http::appendRepeatedQueryParam(
            "https://api.notion.com/v1/pages/123?foo=bar",
            "filter_properties",
            ["title", "status"],
        );

        $this->assertSame(
            "https://api.notion.com/v1/pages/123?foo=bar&filter_properties=title&filter_properties=status",
            $uri,
        );
    }

    public function test_append_repeated_query_param_empty(): void
    {
        $uri = "https://api.notion.com/v1/pages/123";

        $this->assertSame($uri, Http::appendRepeatedQueryParam($uri, "filter_properties", []));
    }

    public function test_create_request(): void
    {
        $client = new Client();
        $factory = new HttpFactory();
        $config = Configuration::createFromPsrImplementations("secret_123", $client, $factory);

        $request = Http::createRequest("https://api.notion.com/v1/users", $config);

        $this->assertSame("GET", $request->getMethod());
        $this->assertSame("https://api.notion.com/v1/users", (string) $request->getUri());
        $this->assertSame("Bearer secret_123", $request->getHeaderLine("Authorization"));
        $this->assertSame($config->version, $request->getHeaderLine("Notion-Version"));
    }

    public function test_create_auth_request(): void
    {
        $client = new Client();
        $factory = new HttpFactory();
        $config = Configuration::createFromPsrImplementations("secret_123", $client, $factory);

        $request = Http::createAuthRequest(
            "https://api.notion.com/v1/oauth/token",
            $config,
            "client_id_123",
            "client_secret_456",
        );

        $this->assertSame("GET", $request->getMethod());
        $this->assertSame("https://api.notion.com/v1/oauth/token", (string) $request->getUri());
        $expectedAuth = "Basic " . base64_encode("client_id_123:client_secret_456");
        $this->assertSame($expectedAuth, $request->getHeaderLine("Authorization"));
        $this->assertSame($config->version, $request->getHeaderLine("Notion-Version"));
    }

    public function test_retry_sending_request_after_conflict_errors(): void
    {
        $mock = new MockHandler([
            new Response(409, [], $this->conflictErrorJson()),
            new Response(409, [], $this->conflictErrorJson()),
            new Response(201, [], $this->createdPageJson()),
        ]);

        $this->createPage($mock);

        $this->assertCount(0, $mock);
    }

    public function test_retry_sending_request_after_many_conflict_errors(): void
    {
        $mock = new MockHandler([
            new Response(409, [], $this->conflictErrorJson()),
            new Response(409, [], $this->conflictErrorJson()),
            new Response(409, [], $this->conflictErrorJson()),
        ]);

        $this->expectException(ConflictException::class);
        $this->createPage($mock);
    }

    public function test_retry_rate_limited_write_requests(): void
    {
        $mock = new MockHandler([
            new Response(429, ["Retry-After" => "0"], $this->errorJson(429, "rate_limited")),
            new Response(201, [], $this->createdPageJson()),
        ]);

        $this->createPage($mock);

        $this->assertCount(0, $mock);
    }

    public function test_retry_overloaded_write_requests(): void
    {
        $mock = new MockHandler([
            new Response(529, [], $this->errorJson(529, "service_overload")),
            new Response(201, [], $this->createdPageJson()),
        ]);
        $client = new Client(["handler" => HandlerStack::create($mock)]);
        $policy = RetryPolicy::create(maxRetries: 2, initialDelayMs: 1, maxDelayMs: 1);
        $config = Configuration::createFromPsrImplementations("secret_123", $client, new HttpFactory())
            ->changeRetryPolicy($policy);

        Notion::createFromConfig($config)->pages()->create(Page::create(PageParent::workspace()));

        $this->assertCount(0, $mock);
    }

    public function test_resend_request_body_on_retry(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(429, ["Retry-After" => "0"], $this->errorJson(429, "rate_limited")),
            new Response(201, [], $this->createdPageJson()),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $this->notion($stack)->pages()->create(Page::create(PageParent::workspace()));

        /** @var list<array{request: RequestInterface}> $history */
        $this->assertCount(2, $history);
        $first = (string) $history[0]["request"]->getBody();
        $second = (string) $history[1]["request"]->getBody();
        $this->assertNotSame("", $first);
        $this->assertSame($first, $second);
    }

    public function test_do_not_retry_blocked_requests(): void
    {
        $mock = new MockHandler([
            new Response(429, [], $this->errorJson(429, "rate_limited", "public_api_request_blocked")),
            new Response(201, [], $this->createdPageJson()),
        ]);

        try {
            $this->createPage($mock);
            $this->fail("Expected ApiException");
        } catch (ApiException $e) {
            $this->assertSame("rate_limited", $e->notionCode);
        }

        $this->assertCount(1, $mock);
    }

    public function test_retry_server_errors_on_read_requests(): void
    {
        $mock = new MockHandler([
            new Response(500, [], $this->errorJson(500, "internal_server_error")),
            new Response(503, [], $this->errorJson(503, "service_unavailable")),
            new Response(200, [], $this->createdPageJson()),
        ]);

        $this->notion(HandlerStack::create($mock))->pages()->find("ff747ce6-bb89-4c54-80c3-a248a2c78bd9");

        $this->assertCount(0, $mock);
    }

    public function test_do_not_retry_server_errors_on_write_requests(): void
    {
        $mock = new MockHandler([
            new Response(503, [], $this->errorJson(503, "service_unavailable")),
            new Response(201, [], $this->createdPageJson()),
        ]);

        try {
            $this->createPage($mock);
            $this->fail("Expected ApiException");
        } catch (ApiException $e) {
            $this->assertSame("service_unavailable", $e->notionCode);
        }

        $this->assertCount(1, $mock);
    }

    public function test_do_not_retry_when_retries_are_disabled(): void
    {
        $mock = new MockHandler([
            new Response(429, ["Retry-After" => "0"], $this->errorJson(429, "rate_limited")),
            new Response(201, [], $this->createdPageJson()),
        ]);
        $config = Configuration::createFromPsrImplementations(
            "secret_123",
            new Client(["handler" => HandlerStack::create($mock)]),
            new HttpFactory(),
        )->disableRetries();

        $this->expectException(ApiException::class);
        Notion::createFromConfig($config)->pages()->create(Page::create(PageParent::workspace()));
    }

    private function createPage(MockHandler $mock): void
    {
        $this->notion(HandlerStack::create($mock))->pages()->create(Page::create(PageParent::workspace()));
    }

    private function notion(HandlerStack $stack): Notion
    {
        $client = new Client(["handler" => $stack]);
        $policy = RetryPolicy::create(maxRetries: 2, initialDelayMs: 0, maxDelayMs: 0);
        $config = Configuration::createFromPsrImplementations("secret_123", $client, new HttpFactory())
            ->changeRetryPolicy($policy);

        return Notion::createFromConfig($config);
    }

    private function errorJson(int $status, string $code, string|null $rateLimitReason = null): string
    {
        $error = [
            "object" => "error",
            "status" => $status,
            "code" => $code,
            "message" => "Error",
        ];
        if ($rateLimitReason !== null) {
            $error["additional_data"] = ["rate_limit_reason" => $rateLimitReason];
        }

        return json_encode($error, JSON_THROW_ON_ERROR);
    }

    public function test_encode_path_segment_preserves_normal_ids_and_encodes_reserved_characters(): void
    {
        $this->assertSame(
            "ff747ce6-bb89-4c54-80c3-a248a2c78bd9",
            Http::encodePathSegment("ff747ce6-bb89-4c54-80c3-a248a2c78bd9"),
        );
        $this->assertSame(
            "..%2Fcomments%2Fcomment1",
            Http::encodePathSegment("../comments/comment1"),
        );
        $this->assertSame(
            "block1%3Ffoo%3Dbar%23frag",
            Http::encodePathSegment("block1?foo=bar#frag"),
        );
    }

    #[DataProvider("dotSegmentProvider")]
    public function test_encode_path_segment_rejects_dot_segments(string $segment): void
    {
        $this->expectException(InvalidArgumentException::class);

        Http::encodePathSegment($segment);
    }

    #[DataProvider("dotSegmentProvider")]
    public function test_create_request_rejects_dot_segments_in_uri(string $segment): void
    {
        $client = new Client();
        $factory = new HttpFactory();
        $config = Configuration::createFromPsrImplementations("secret_123", $client, $factory);

        $this->expectException(InvalidArgumentException::class);

        Http::createRequest("https://api.notion.com/v1/blocks/{$segment}/children", $config);
    }

    /** @return array<string, array{0: string}> */
    public static function dotSegmentProvider(): array
    {
        return [
            "single dot" => ["."],
            "double dot" => [".."],
            "percent-encoded single dot" => ["%2e"],
            "uppercase percent-encoded single dot" => ["%2E"],
            "percent-encoded double dot" => ["%2e%2e"],
            "mixed percent-encoded double dot" => [".%2e"],
            "double-encoded double dot" => ["%252e%252e"],
        ];
    }

    public function test_blocks_delete_encodes_path_traversal_payload(): void
    {
        $mock = new MockHandler([
            new Response(200, [], $this->paragraphBlockJson()),
        ]);
        $client = new Client(["handler" => HandlerStack::create($mock)]);
        $factory = new HttpFactory();
        $config = Configuration::createFromPsrImplementations("secret_123", $client, $factory);
        $notion = Notion::createFromConfig($config);

        $notion->blocks()->delete("../comments/comment1");

        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame("DELETE", $request->getMethod());
        $this->assertSame(
            "https://api.notion.com/v1/blocks/..%2Fcomments%2Fcomment1",
            (string) $request->getUri(),
        );
    }

    public function test_blocks_delete_rejects_dot_segment(): void
    {
        $mock = new MockHandler([]);
        $client = new Client(["handler" => HandlerStack::create($mock)]);
        $factory = new HttpFactory();
        $config = Configuration::createFromPsrImplementations("secret_123", $client, $factory);
        $notion = Notion::createFromConfig($config);

        $this->expectException(InvalidArgumentException::class);
        $notion->blocks()->delete("..");
    }

    public function test_resource_clients_encode_path_and_query_parameters(): void
    {
        $mock = new MockHandler([
            new Response(200, [], $this->createdPageJson()),
            new Response(200, [], '{"object":"property_item","id":"p1","type":"number","number":1}'),
            new Response(200, [], $this->createdPageJson()),
            new Response(200, [], '{"object":"list","results":[]}'),
            new Response(200, [], '{"templates":[],"has_more":false,"next_cursor":null}'),
            new Response(
                200,
                [],
                '{"object":"page_markdown","id":"p1","markdown":"# Hi","truncated":false,"unknown_block_ids":[]}',
            ),
            new Response(
                200,
                [],
                '{"object":"page_markdown","id":"p1","markdown":"# Hi","truncated":false,"unknown_block_ids":[]}',
            ),
        ]);
        $client = new Client(["handler" => HandlerStack::create($mock)]);
        $factory = new HttpFactory();
        $config = Configuration::createFromPsrImplementations("secret_123", $client, $factory);
        $notion = Notion::createFromConfig($config);

        $notion->pages()->find("../users/me");
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame(
            "https://api.notion.com/v1/pages/..%2Fusers%2Fme",
            (string) $request->getUri(),
        );

        $notion->pages()->findProperty("../blocks/b1", "../prop?x=1");
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame(
            "https://api.notion.com/v1/pages/..%2Fblocks%2Fb1/properties/..%2Fprop%3Fx%3D1",
            (string) $request->getUri(),
        );

        $notion->pages()->move("../users/me", PageParent::page("cf735738-35e3-44aa-b3d4-aca944c8f421"));
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame("POST", $request->getMethod());
        $this->assertSame(
            "https://api.notion.com/v1/pages/..%2Fusers%2Fme/move",
            (string) $request->getUri(),
        );

        $notion->comments()->list("block1&start_cursor=evil#frag");
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame(
            "https://api.notion.com/v1/comments?block_id=block1%26start_cursor%3Devil%23frag",
            (string) $request->getUri(),
        );

        $notion->dataSources()->listTemplates("../users/me", name: "Bug report");
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame("GET", $request->getMethod());
        $this->assertSame(
            "https://api.notion.com/v1/data_sources/..%2Fusers%2Fme/templates?name=Bug%20report",
            (string) $request->getUri(),
        );

        $notion->pages()->findMarkdown("../users/me", includeTranscript: true);
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame("GET", $request->getMethod());
        $this->assertSame(
            "https://api.notion.com/v1/pages/..%2Fusers%2Fme/markdown?include_transcript=true",
            (string) $request->getUri(),
        );

        $notion->pages()->updateMarkdown("../users/me", InsertContent::create("Hi"));
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame("PATCH", $request->getMethod());
        $this->assertSame(
            "https://api.notion.com/v1/pages/..%2Fusers%2Fme/markdown",
            (string) $request->getUri(),
        );
    }

    public function test_file_uploads_client_encodes_path_parameters(): void
    {
        $mock = new MockHandler([
            new Response(200, [], $this->fileUploadJson()),
            new Response(200, [], $this->fileUploadJson()),
            new Response(200, [], $this->fileUploadJson()),
        ]);
        $client = new Client(["handler" => HandlerStack::create($mock)]);
        $factory = new HttpFactory();
        $config = Configuration::createFromPsrImplementations("secret_123", $client, $factory);
        $notion = Notion::createFromConfig($config);

        $notion->fileUploads()->find("../users/me");
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame(
            "https://api.notion.com/v1/file_uploads/..%2Fusers%2Fme",
            (string) $request->getUri(),
        );

        $notion->fileUploads()->complete("../users/me");
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame(
            "https://api.notion.com/v1/file_uploads/..%2Fusers%2Fme/complete",
            (string) $request->getUri(),
        );

        $notion->fileUploads()->sendSinglePart("../users/me", "test.txt", "hello");
        $request = $mock->getLastRequest();
        $this->assertNotNull($request);
        $this->assertSame(
            "https://api.notion.com/v1/file_uploads/..%2Fusers%2Fme/send",
            (string) $request->getUri(),
        );
    }

    public function test_create_request_allows_uri_without_path(): void
    {
        $client = new Client();
        $factory = new HttpFactory();
        $config = Configuration::createFromPsrImplementations("secret_123", $client, $factory);

        $request = Http::createRequest("https://api.notion.com", $config);

        $this->assertSame("https://api.notion.com", (string) $request->getUri());
    }

    private function fileUploadJson(): string
    {
        return '{
            "object": "file_upload",
            "id": "a7e80c0b-a766-43c3-a9e9-21ce94595e0e",
            "created_time": "2023-01-11T21:04:00.000Z",
            "last_edited_time": "2023-01-11T21:04:00.000Z",
            "expiry_time": null,
            "status": "uploaded",
            "filename": "test.txt",
            "content_type": "text/plain",
            "content_length": 5
        }';
    }

    private function paragraphBlockJson(): string
    {
        return '{
            "object": "block",
            "id": "04a13895-f072-4814-8af7-cd11af127040",
            "created_time": "2023-01-11T21:04:00.000Z",
            "last_edited_time": "2023-01-11T21:04:00.000Z",
            "in_trash": true,
            "has_children": false,
            "type": "paragraph",
            "paragraph": {
                "rich_text": [],
                "color": "default"
            }
        }';
    }

    private function conflictErrorJson(): string
    {
        return '{
            "object": "error",
            "status": 409,
            "code": "conflict_error",
            "message": "Conflict occurred while saving. Please try again."
        }';
    }

    private function createdPageJson(): string
    {
        return '{
            "object": "page",
            "id": "ff747ce6-bb89-4c54-80c3-a248a2c78bd9",
            "created_time": "2023-01-11T21:04:00.000Z",
            "last_edited_time": "2023-01-11T21:04:00.000Z",
            "created_by": {
                "object": "user",
                "id": "e8f2d77a-8756-43f6-bc87-0dc2bf9115fa"
            },
            "last_edited_by": {
                "object": "user",
                "id": "e8f2d77a-8756-43f6-bc87-0dc2bf9115fa"
            },
            "cover": null,
            "icon": null,
            "parent": {
                "type": "page_id",
                "page_id": "cf735738-35e3-44aa-b3d4-aca944c8f421"
            },
            "in_trash": false,
            "properties": {
                "title": {
                    "id": "title",
                    "type": "title",
                    "title": []
                }
            },
            "url": "https://www.notion.so/ff747ce6bb894c5480c3a248a2c78bd9"
        }';
    }
}
