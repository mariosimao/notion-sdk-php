<?php

namespace Notion\Test\Unit\Blocks;

use Notion\Blocks\BlockMetadata;
use Notion\Blocks\BlockParent;
use Notion\Blocks\BlockType;
use Notion\Exceptions\BlockException;
use PHPUnit\Framework\TestCase;

class BlockMetadataTest extends TestCase
{
    public function test_restore(): void
    {
        $metadata = BlockMetadata::create(BlockType::Paragraph);

        $metadata = $metadata->delete();
        $metadata = $metadata->restore();

        $this->assertFalse($metadata->inTrash);
    }

    public function test_check_type(): void
    {
        $metadata = BlockMetadata::create(BlockType::Paragraph);

        $this->expectException(BlockException::class);
        $metadata->checkType(BlockType::BulletedListItem);
    }

    public function test_create_has_no_creator_and_editor(): void
    {
        $metadata = BlockMetadata::create(BlockType::Paragraph);

        $this->assertNull($metadata->createdBy);
        $this->assertNull($metadata->lastEditedBy);
        $this->assertArrayNotHasKey("created_by", $metadata->toArray());
        $this->assertArrayNotHasKey("last_edited_by", $metadata->toArray());
    }

    public function test_creator_and_editor(): void
    {
        $array = [
            "type" => "paragraph",
            "id" => "04a13895-f072-4814-8af7-cd11af127040",
            "created_time" => "2021-10-18T17:09:00.000000Z",
            "last_edited_time" => "2021-10-18T17:09:00.000000Z",
            "created_by" => [ "object" => "user", "id" => "creator-id" ],
            "last_edited_by" => [ "object" => "user", "id" => "editor-id" ],
            "in_trash" => false,
            "has_children" => false,
        ];

        $metadata = BlockMetadata::fromArray($array);
        $transformed = $metadata->delete()->restore()->updateHasChildren(true)->update();

        $this->assertSame("creator-id", $transformed->createdBy?->id);
        $this->assertSame("editor-id", $transformed->lastEditedBy?->id);
        $this->assertSame($array["created_by"], $transformed->toArray()["created_by"]);
        $this->assertSame($array["last_edited_by"], $transformed->toArray()["last_edited_by"]);
    }

    public function test_new_block_has_no_parent(): void
    {
        $metadata = BlockMetadata::create(BlockType::Paragraph);

        $this->assertNull($metadata->parent);
        $this->assertArrayNotHasKey("parent", $metadata->toArray());
    }

    public function test_parent(): void
    {
        $array = [
            "id"               => "04a13895-f072-4814-8af7-cd11af127040",
            "created_time"     => "2021-10-18T17:09:00.000Z",
            "last_edited_time" => "2021-10-18T17:09:00.000Z",
            "in_trash"         => false,
            "has_children"     => false,
            "type"             => "paragraph",
            "parent"           => [
                "type"     => "block_id",
                "block_id" => "7d50a184-5bbe-4d90-8f29-6bec57ed817b",
            ],
        ];

        $metadata = BlockMetadata::fromArray($array);
        $transformed = $metadata->delete()->restore()->updateHasChildren(true)->update();

        $this->assertEquals(BlockParent::block("7d50a184-5bbe-4d90-8f29-6bec57ed817b"), $transformed->parent);
        $this->assertSame($array["parent"], $transformed->toArray()["parent"]);
    }

    public function test_strip_read_only_fields_recursively(): void
    {
        $block = [
            "object" => "block",
            "id" => "toggle-id",
            "created_by" => ["object" => "user", "id" => "user-id"],
            "last_edited_by" => ["object" => "user", "id" => "user-id"],
            "parent" => ["type" => "page_id", "page_id" => "page-id"],
            "type" => "toggle",
            "toggle" => [
                "rich_text" => [],
                "children" => [
                    [
                        "object" => "block",
                        "id" => "child-id",
                        "created_by" => ["object" => "user", "id" => "user-id"],
                        "last_edited_by" => ["object" => "user", "id" => "user-id"],
                        "parent" => ["type" => "block_id", "block_id" => "toggle-id"],
                        "type" => "paragraph",
                        "paragraph" => ["rich_text" => []],
                    ],
                ],
            ],
        ];

        $stripped = BlockMetadata::stripReadOnlyFields($block);

        $this->assertArrayNotHasKey("id", $stripped);
        $this->assertArrayNotHasKey("created_by", $stripped);
        $this->assertArrayNotHasKey("last_edited_by", $stripped);
        $this->assertArrayNotHasKey("parent", $stripped);

        /** @var array{ toggle: array{ children: list<array<string, mixed>> } } $stripped */
        $child = $stripped["toggle"]["children"][0];
        $this->assertArrayNotHasKey("id", $child);
        $this->assertArrayNotHasKey("created_by", $child);
        $this->assertArrayNotHasKey("last_edited_by", $child);
        $this->assertArrayNotHasKey("parent", $child);
    }
}
