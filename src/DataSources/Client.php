<?php

namespace Notion\DataSources;

use Notion\Configuration;
use Notion\DataSources\Query\Result;
use Notion\DataSources\Query\Sort;
use Notion\Infrastructure\Http;
use Notion\Pages\Page;

/**
 * @psalm-import-type DataSourceJson from DataSource
 * @psalm-import-type QueryResultJson from Result
 * @psalm-import-type TemplateListJson from TemplateList
 */
final readonly class Client
{
    /**
     * @internal Use `\Notion\Notion::dataSources()` instead
     */
    public function __construct(
        private Configuration $config,
    ) {
    }

    public function find(string $dataSourceId): DataSource
    {
        $dataSourceId = Http::encodePathSegment($dataSourceId);
        $url = "https://api.notion.com/v1/data_sources/{$dataSourceId}";
        $request = Http::createRequest($url, $this->config);

        /** @psalm-var DataSourceJson $body */
        $body = Http::sendRequest($request, $this->config);

        return DataSource::fromArray($body);
    }

    public function create(DataSource $dataSource): DataSource
    {
        $data = $dataSource->toArray();
        unset($data["id"]);
        unset($data["database_parent"]);
        unset($data["created_by"]);
        unset($data["last_edited_by"]);
        unset($data["public_url"]);
        if ($dataSource->parent->isDatabase()) {
            unset($data["description"]);
        }

        $url = "https://api.notion.com/v1/data_sources";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("POST")
            ->withHeader("Content-Type", "application/json");
        $request->getBody()->write(json_encode($data));

        /** @psalm-var DataSourceJson $body */
        $body = Http::sendRequest($request, $this->config);

        return DataSource::fromArray($body);
    }

    public function update(DataSource $dataSource): DataSource
    {
        $data = $dataSource->toArray();
        unset($data["parent"]);
        unset($data["created_time"]);
        unset($data["last_edited_time"]);
        unset($data["created_by"]);
        unset($data["last_edited_by"]);
        unset($data["database_parent"]);
        unset($data["public_url"]);
        if ($dataSource->parent->isDatabase()) {
            unset($data["description"]);
        }

        $dataSourceId = Http::encodePathSegment($dataSource->id);
        $url = "https://api.notion.com/v1/data_sources/{$dataSourceId}";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("PATCH")
            ->withHeader("Content-Type", "application/json");

        $request->getBody()->write(json_encode($data));

        /** @psalm-var DataSourceJson $body */
        $body = Http::sendRequest($request, $this->config);

        return DataSource::fromArray($body);
    }

    public function move(DataSource $dataSource, string $databaseId): DataSource
    {
        $dataSourceId = Http::encodePathSegment($dataSource->id);
        $url = "https://api.notion.com/v1/data_sources/{$dataSourceId}";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("PATCH")
            ->withHeader("Content-Type", "application/json");

        $request->getBody()->write(json_encode([
            "parent" => DataSourceParent::database($databaseId)->toArray(),
        ]));

        /** @psalm-var DataSourceJson $body */
        $body = Http::sendRequest($request, $this->config);

        return DataSource::fromArray($body);
    }

    public function listTemplates(
        string $dataSourceId,
        string|null $name = null,
        string|null $startCursor = null,
        int|null $pageSize = null,
    ): TemplateList {
        $queryParams = [];
        if ($name !== null) {
            $queryParams["name"] = $name;
        }
        if ($startCursor !== null) {
            $queryParams["start_cursor"] = $startCursor;
        }
        if ($pageSize !== null) {
            $queryParams["page_size"] = (string) $pageSize;
        }

        $dataSourceId = Http::encodePathSegment($dataSourceId);
        $url = "https://api.notion.com/v1/data_sources/{$dataSourceId}/templates";
        if (!empty($queryParams)) {
            $url .= "?" . http_build_query($queryParams, "", "&", PHP_QUERY_RFC3986);
        }

        $request = Http::createRequest($url, $this->config);

        /** @psalm-var TemplateListJson $body */
        $body = Http::sendRequest($request, $this->config);

        return TemplateList::fromArray($body);
    }

    public function delete(DataSource $dataSource): void
    {
        $dataSourceId = Http::encodePathSegment($dataSource->id);
        $url = "https://api.notion.com/v1/data_sources/{$dataSourceId}";
        $request = Http::createRequest($url, $this->config)
            ->withMethod("PATCH")
            ->withHeader("Content-Type", "application/json");

        $request->getBody()->write(json_encode([
            "in_trash" => true,
        ]));

        Http::sendRequest($request, $this->config);
    }

    public function query(DataSource $dataSource, Query $query): Result
    {
        $data = $query->toArray();

        $dataSourceId = Http::encodePathSegment($dataSource->id);
        $url = Http::appendRepeatedQueryParam(
            "https://api.notion.com/v1/data_sources/{$dataSourceId}/query",
            "filter_properties",
            $query->filterProperties,
        );
        $request = Http::createRequest($url, $this->config)
            ->withMethod("POST")
            ->withHeader("Content-Type", "application/json");

        $request->getBody()->write(json_encode($data));

        /** @psalm-var QueryResultJson $body */
        $body = Http::sendRequest($request, $this->config);

        return Result::fromArray($body);
    }

    /**
     * @param Sort[] $sorts
     * @param string[] $filterProperties
     *
     * @return Page[]
     */
    public function queryAllPages(
        DataSource $dataSource,
        array $sorts = [],
        array $filterProperties = [],
    ): array {
        $query = Query::create()
            ->changeSorts(...$sorts)
            ->changeFilterProperties(...$filterProperties)
            ->changePageSize(Query::MAX_PAGE_SIZE);

        $pages = [];
        $startCursor = null;
        $hasMore = true;

        while ($hasMore) {
            if ($startCursor !== null) {
                $query = $query->changeStartCursor($startCursor);
            }

            $result = $this->query($dataSource, $query);

            $pages = array_merge($pages, $result->pages);
            $hasMore = $result->hasMore;
            $startCursor = $result->nextCursor;
        }

        return $pages;
    }
}
