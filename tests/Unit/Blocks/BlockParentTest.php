<?php

namespace Notion\Test\Unit\Blocks;

use Notion\Blocks\BlockParent;
use Notion\Blocks\BlockParentType;
use PHPUnit\Framework\TestCase;

class BlockParentTest extends TestCase
{
    public function test_create_parent_page(): void
    {
        $parent = BlockParent::page("page-id");

        $this->assertSame(BlockParentType::Page, $parent->type);
        $this->assertSame("page-id", $parent->id);
        $this->assertTrue($parent->isPage());
        $this->assertSame(["type" => "page_id", "page_id" => "page-id"], $parent->toArray());
    }

    public function test_create_parent_data_source(): void
    {
        $parent = BlockParent::dataSource("data-source-id");

        $this->assertSame(BlockParentType::DataSource, $parent->type);
        $this->assertSame("data-source-id", $parent->id);
        $this->assertNull($parent->databaseId);
        $this->assertTrue($parent->isDataSource());
        $this->assertSame([
            "type"           => "data_source_id",
            "data_source_id" => "data-source-id",
            "database_id"    => null,
        ], $parent->toArray());
    }

    public function test_create_parent_data_source_with_database(): void
    {
        $parent = BlockParent::dataSource("data-source-id", "database-id");

        $this->assertSame(BlockParentType::DataSource, $parent->type);
        $this->assertSame("data-source-id", $parent->id);
        $this->assertSame("database-id", $parent->databaseId);
        $this->assertTrue($parent->isDataSource());
        $this->assertSame([
            "type"           => "data_source_id",
            "data_source_id" => "data-source-id",
            "database_id"    => "database-id",
        ], $parent->toArray());
    }

    public function test_create_parent_database(): void
    {
        $parent = BlockParent::database("database-id");

        $this->assertSame(BlockParentType::Database, $parent->type);
        $this->assertSame("database-id", $parent->id);
        $this->assertTrue($parent->isDatabase());
        $this->assertSame(["type" => "database_id", "database_id" => "database-id"], $parent->toArray());
    }

    public function test_create_parent_block(): void
    {
        $parent = BlockParent::block("block-id");

        $this->assertSame(BlockParentType::Block, $parent->type);
        $this->assertSame("block-id", $parent->id);
        $this->assertTrue($parent->isBlock());
        $this->assertFalse($parent->isPage());
        $this->assertSame(["type" => "block_id", "block_id" => "block-id"], $parent->toArray());
    }

    public function test_create_parent_workspace(): void
    {
        $parent = BlockParent::workspace();

        $this->assertSame(BlockParentType::Workspace, $parent->type);
        $this->assertNull($parent->id);
        $this->assertTrue($parent->isWorkspace());
        $this->assertSame(["type" => "workspace", "workspace" => true], $parent->toArray());
    }

    public function test_page_array_conversion(): void
    {
        $array = [
            "type"    => "page_id",
            "page_id" => "page-id",
        ];
        $parent = BlockParent::fromArray($array);

        $this->assertSame($array, $parent->toArray());
    }

    public function test_data_source_array_conversion(): void
    {
        $array = [
            "type"           => "data_source_id",
            "data_source_id" => "data-source-id",
            "database_id"    => "database-id",
        ];
        $parent = BlockParent::fromArray($array);

        $this->assertSame($array, $parent->toArray());
    }

    public function test_database_array_conversion(): void
    {
        $array = [
            "type"        => "database_id",
            "database_id" => "database-id",
        ];
        $parent = BlockParent::fromArray($array);

        $this->assertSame($array, $parent->toArray());
    }

    public function test_block_array_conversion(): void
    {
        $array = [
            "type"     => "block_id",
            "block_id" => "block-id",
        ];
        $parent = BlockParent::fromArray($array);

        $this->assertSame($array, $parent->toArray());
    }

    public function test_workspace_array_conversion(): void
    {
        $array = [
            "type"      => "workspace",
            "workspace" => true,
        ];
        $parent = BlockParent::fromArray($array);

        $this->assertSame($array, $parent->toArray());
    }

    public function test_invalid_type_array(): void
    {
        $this->expectException(\ValueError::class);
        /** @psalm-suppress InvalidArgument */
        BlockParent::fromArray([ "type" => "invalid-type" ]);
    }
}
