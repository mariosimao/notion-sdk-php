<?php

namespace Notion\Blocks;

/**
 * @psalm-type BlockParentJson = array{
 *      type: "page_id"|"data_source_id"|"database_id"|"block_id"|"workspace",
 *      page_id?: string,
 *      data_source_id?: string,
 *      database_id?: string,
 *      block_id?: string,
 *      workspace?: true,
 * }
 *
 * @psalm-immutable
 */
final readonly class BlockParent
{
    private function __construct(
        public BlockParentType $type,
        public string|null $id,
        public string|null $databaseId = null,
    ) {
    }

    public static function page(string $pageId): self
    {
        return new self(BlockParentType::Page, $pageId);
    }

    public static function dataSource(string $dataSourceId, string|null $databaseId = null): self
    {
        return new self(BlockParentType::DataSource, $dataSourceId, $databaseId);
    }

    public static function database(string $databaseId): self
    {
        return new self(BlockParentType::Database, $databaseId);
    }

    public static function block(string $blockId): self
    {
        return new self(BlockParentType::Block, $blockId);
    }

    public static function workspace(): self
    {
        return new self(BlockParentType::Workspace, null);
    }

    /**
     * @psalm-param BlockParentJson $array
     *
     * @internal
     */
    public static function fromArray(array $array): self
    {
        $type = BlockParentType::from($array["type"]);

        $id = match ($type) {
            BlockParentType::Page => $array["page_id"] ?? "",
            BlockParentType::DataSource => $array["data_source_id"] ?? "",
            BlockParentType::Database => $array["database_id"] ?? "",
            BlockParentType::Block => $array["block_id"] ?? "",
            BlockParentType::Workspace => null,
        };

        $databaseId = $type === BlockParentType::DataSource ? ($array["database_id"] ?? null) : null;

        return new self($type, $id, $databaseId);
    }

    public function toArray(): array
    {
        $array = [
            "type" => $this->type->value,
        ];

        if ($this->isDataSource()) {
            $array["data_source_id"] = $this->id;
            $array["database_id"] = $this->databaseId;
        }
        if ($this->isDatabase()) {
            $array["database_id"] = $this->id;
        }
        if ($this->isPage()) {
            $array["page_id"] = $this->id;
        }
        if ($this->isWorkspace()) {
            $array["workspace"] = true;
        }
        if ($this->isBlock()) {
            $array["block_id"] = $this->id;
        }

        return $array;
    }

    public function isPage(): bool
    {
        return $this->type === BlockParentType::Page;
    }

    public function isDataSource(): bool
    {
        return $this->type === BlockParentType::DataSource;
    }

    public function isDatabase(): bool
    {
        return $this->type === BlockParentType::Database;
    }

    public function isBlock(): bool
    {
        return $this->type === BlockParentType::Block;
    }

    public function isWorkspace(): bool
    {
        return $this->type === BlockParentType::Workspace;
    }
}
