<?php

namespace Notion\Pages;

use Notion\Blocks\BlockInterface;
use Notion\Blocks\Client as BlocksClient;
use Notion\Configuration;
use Notion\Infrastructure\Http;
use Notion\Pages\Markdown\MarkdownUpdateInterface;
use Notion\Pages\Markdown\PageMarkdown;
use Notion\Pages\Properties\CreatedBy;
use Notion\Pages\Properties\CreatedTime;
use Notion\Pages\Properties\Formula;
use Notion\Pages\Properties\LastEditedBy;
use Notion\Pages\Properties\LastEditedTime;
use Notion\Pages\Properties\PropertyInterface;
use Notion\Pages\Properties\PropertyType;
use Notion\Pages\Properties\UniqueId;
use Notion\Pages\Properties\Verification;
use Notion\Pages\PropertyItems\PropertyItemFactory;
use Notion\Pages\PropertyItems\PropertyItemInterface;
use Notion\Pages\PropertyItems\PropertyItemList;

/**
 * @psalm-import-type PageJson from Page
 * @psalm-import-type PageMarkdownJson from PageMarkdown
 */
final readonly class Client
{
    /**
     * @internal Use `\Notion\Notion::pages()` instead
     */
    public function __construct(
        private Configuration $config,
    ) {
    }

    /** @param string[] $filterProperties Property IDs to include in the response */
    public function find(string $pageId, array $filterProperties = []): Page
    {
        $pageId = Http::encodePathSegment($pageId);
        $url = Http::appendRepeatedQueryParam(
            "https://api.notion.com/v1/pages/{$pageId}",
            "filter_properties",
            $filterProperties,
        );
        $request = Http::createRequest($url, $this->config);

        /** @psalm-var PageJson $body */
        $body = Http::sendRequest($request, $this->config);

        return Page::fromArray($body);
    }

    public function findProperty(
        string $pageId,
        string $propertyId,
        string|null $startCursor = null,
        int|null $pageSize = null,
    ): PropertyItemInterface|PropertyItemList {
        $pageId = Http::encodePathSegment($pageId);
        $propertyId = Http::encodePathSegment($propertyId);
        $url = "https://api.notion.com/v1/pages/{$pageId}/properties/{$propertyId}";
        $queryParams = [];
        if ($startCursor !== null) {
            $queryParams["start_cursor"] = $startCursor;
        }
        if ($pageSize !== null) {
            $queryParams["page_size"] = (string) $pageSize;
        }
        if (!empty($queryParams)) {
            $url .= "?" . http_build_query($queryParams);
        }

        $request = Http::createRequest($url, $this->config);
        /** @var array<string, mixed> $body */
        $body = Http::sendRequest($request, $this->config);

        return PropertyItemFactory::fromArray($body);
    }

    /**
     * Content cannot be combined with a template other than `PageTemplate::none()`.
     *
     * @param list<BlockInterface> $content
     */
    public function create(
        Page $page,
        array $content = [],
        PageTemplate|null $template = null,
        PagePosition|null $position = null,
    ): Page {
        $data = [
            "in_trash" => $page->inTrash,
            "icon" => $page->icon?->toArray(),
            "cover" => $page->cover?->toArray(),
            "properties" => array_map(fn(PropertyInterface $p) => $p->toArray(), $page->properties),
            "parent" => $this->serializeParent($page->parent),
        ];

        if (!empty($content)) {
            $data["children"] = array_map(
                fn(BlockInterface $b) => BlocksClient::stripReadOnlyFields($b->toArray()),
                $content,
            );
        }

        if ($template !== null) {
            $data["template"] = $template->toArray();
        }

        if ($position !== null) {
            $data["position"] = $position->toArray();
        }

        $data = json_encode($data);

        $url = "https://api.notion.com/v1/pages";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("POST")
            ->withHeader("Content-Type", "application/json");
        $request->getBody()->write($data);

        /** @psalm-var PageJson $body */
        $body = Http::sendRequest($request, $this->config);

        return Page::fromArray($body);
    }

    /** @param string $markdown Page content in Notion enhanced markdown. */
    public function createFromMarkdown(Page $page, string $markdown): Page
    {
        return $this->sendCreate($page, [ "markdown" => $markdown ]);
    }

    public function findMarkdown(string $pageId, bool $includeTranscript = false): PageMarkdown
    {
        $pageId = Http::encodePathSegment($pageId);
        $url = "https://api.notion.com/v1/pages/{$pageId}/markdown";
        if ($includeTranscript) {
            $url .= "?include_transcript=true";
        }

        $request = Http::createRequest($url, $this->config);

        /** @psalm-var PageMarkdownJson $body */
        $body = Http::sendRequest($request, $this->config);

        return PageMarkdown::fromArray($body);
    }

    public function updateMarkdown(string $pageId, MarkdownUpdateInterface $update): PageMarkdown
    {
        $pageId = Http::encodePathSegment($pageId);
        $url = "https://api.notion.com/v1/pages/{$pageId}/markdown";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("PATCH")
            ->withHeader("Content-Type", "application/json");
        $request->getBody()->write(json_encode($update->toArray()));

        /** @psalm-var PageMarkdownJson $body */
        $body = Http::sendRequest($request, $this->config);

        return PageMarkdown::fromArray($body);
    }

    /** @param array<string, mixed> $content */
    private function sendCreate(Page $page, array $content): Page
    {
        $data = [
            "in_trash" => $page->inTrash,
            "icon" => $page->icon?->toArray(),
            "cover" => $page->cover?->toArray(),
            "properties" => array_map(fn(PropertyInterface $p) => $p->toArray(), $page->properties),
            "parent" => $this->serializeParent($page->parent),
            ...$content,
        ];

        $data = json_encode($data);

        $url = "https://api.notion.com/v1/pages";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("POST")
            ->withHeader("Content-Type", "application/json");
        $request->getBody()->write($data);

        /** @psalm-var PageJson $body */
        $body = Http::sendRequest($request, $this->config);

        return Page::fromArray($body);
    }

    /**
     * @param PageTemplate|null $template Template merged into the page. `PageTemplate::none()` is not allowed.
     * @param bool $eraseContent Irreversibly delete all page content before applying the template (if any).
     */
    public function update(Page $page, PageTemplate|null $template = null, bool $eraseContent = false): Page
    {
        $notUpdatableProps = [
            PropertyType::CreatedBy,
            PropertyType::CreatedTime,
            PropertyType::Formula,
            PropertyType::LastEditedBy,
            PropertyType::LastEditedTime,
            PropertyType::Rollup,
            PropertyType::UniqueId,
        ];
        $updatableProps = array_filter(
            $page->properties,
            function (PropertyInterface $p) use ($notUpdatableProps) {
                if (in_array($p->metadata()->type, $notUpdatableProps)) {
                    return false;
                }

                if ($p instanceof Verification && ($p->isExpired() || $p->verifiedBy !== null)) {
                    return false;
                }

                return true;
            }
        );

        $data = [
            "in_trash" => $page->inTrash,
            "is_locked" => $page->isLocked,
            "icon" => $page->icon?->toArray(),
            "cover" => $page->cover?->toArray(),
            "properties" => array_map(fn(PropertyInterface $p) => $p->toArray(), $updatableProps),
            "parent" => $page->parent->toArray(),
        ];

        if ($template !== null) {
            $data["template"] = $template->toArray();
        }

        if ($eraseContent) {
            $data["erase_content"] = true;
        }

        $data = json_encode($data);

        $pageId = Http::encodePathSegment($page->id);
        $url = "https://api.notion.com/v1/pages/{$pageId}";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("PATCH")
            ->withHeader("Content-Type", "application/json");
        $request->getBody()->write($data);

        /** @psalm-var PageJson $body */
        $body = Http::sendRequest($request, $this->config);

        return Page::fromArray($body);
    }

    public function move(string $pageId, PageParent $parent): Page
    {
        $data = json_encode(["parent" => $this->serializeParent($parent)]);

        $pageId = Http::encodePathSegment($pageId);
        $url = "https://api.notion.com/v1/pages/{$pageId}/move";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("POST")
            ->withHeader("Content-Type", "application/json");
        $request->getBody()->write($data);

        /** @psalm-var PageJson $body */
        $body = Http::sendRequest($request, $this->config);

        return Page::fromArray($body);
    }

    public function delete(Page $page): Page
    {
        $archivedPage = $page->delete();

        return $this->update($archivedPage);
    }

    private function serializeParent(PageParent $parent): array
    {
        $parentData = $parent->toArray();
        if ($parent->isDataSource()) {
            unset($parentData["database_id"]);
        }

        return $parentData;
    }
}
