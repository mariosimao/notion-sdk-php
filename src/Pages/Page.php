<?php

namespace Notion\Pages;

use DateTimeImmutable;
use Notion\Common\Date;
use Notion\Common\Emoji;
use Notion\Common\File;
use Notion\Common\Icon;
use Notion\Pages\Properties\PropertyCollection;
use Notion\Pages\Properties\PropertyFactory;
use Notion\Pages\Properties\PropertyInterface;
use Notion\Pages\Properties\Title;
use Notion\Users\User;

/**
 * @psalm-import-type EmojiJson from \Notion\Common\Emoji
 * @psalm-import-type FileJson from \Notion\Common\File
 * @psalm-import-type PropertyMetadataJson from \Notion\Pages\Properties\PropertyMetadata
 * @psalm-import-type PageParentJson from PageParent
 * @psalm-import-type UserJson from \Notion\Users\User
 *
 * @psalm-type PageJson = array{
 *      object: "page",
 *      id: string,
 *      created_time: string,
 *      last_edited_time: string,
 *      created_by?: UserJson,
 *      last_edited_by?: UserJson,
 *      in_trash: bool,
 *      icon: EmojiJson|FileJson|null,
 *      cover: FileJson|null,
 *      properties: array<string, PropertyMetadataJson>,
 *      parent: PageParentJson,
 *      url: string,
 *      public_url?: string|null,
 *      is_locked?: bool,
 * }
 *
 * @psalm-immutable
 */
final readonly class Page
{
    /**
     * @param array<string, PropertyInterface> $properties
     */
    private function __construct(
        public string $id,
        public DateTimeImmutable $createdTime,
        public DateTimeImmutable $lastEditedTime,
        public User|null $createdBy,
        public User|null $lastEditedBy,
        public bool $inTrash,
        public Icon|null $icon,
        public File|null $cover,
        public array $properties,
        public PageParent $parent,
        public string $url,
        public string|null $publicUrl,
        public bool $isLocked,
    ) {
        /** @psalm-suppress DeprecatedProperty */
        $this->archived = $inTrash;
    }

    /**
     * @deprecated 1.17.0 Use `$inTrash` instead.
     * @codeCoverageIgnore
     */
    public bool $archived;

    public static function create(PageParent $parent): self
    {
        $now = new DateTimeImmutable("now");

        return new self("", $now, $now, null, null, false, null, null, [], $parent, "", null, false);
    }


    /**
     * @param PageJson $array
     *
     * @internal
     */
    public static function fromArray(array $array): self
    {
        $icon = null;
        if (is_array($array["icon"])) {
            $iconArray = $array["icon"];
            $iconType = $iconArray["type"];

            if ($iconType === "emoji") {
                /** @psalm-var EmojiJson $iconArray */
                $emoji = Emoji::fromArray($iconArray);
                $icon = Icon::fromEmoji($emoji);
            }

            if ($iconType === "file" || $iconType === "external") {
                /** @psalm-var FileJson $iconArray */
                $file = File::fromArray($iconArray);
                $icon = Icon::fromFile($file);
            }
        }

        $cover = isset($array["cover"]) ? File::fromArray($array["cover"]) : null;

        $parent = PageParent::fromArray($array["parent"]);

        $properties = [];
        foreach ($array["properties"] as $propertyName => $propertyArray) {
            $properties[$propertyName] = PropertyFactory::fromArray($propertyArray);
        }

        return new self(
            $array["id"],
            new DateTimeImmutable($array["created_time"]),
            new DateTimeImmutable($array["last_edited_time"]),
            isset($array["created_by"]) ? User::fromArray($array["created_by"]) : null,
            isset($array["last_edited_by"]) ? User::fromArray($array["last_edited_by"]) : null,
            $array["in_trash"],
            $icon,
            $cover,
            $properties,
            $parent,
            $array["url"],
            $array["public_url"] ?? null,
            $array["is_locked"] ?? false,
        );
    }

    public function toArray(): array
    {
        $array = [
            "object"           => "page",
            "id"               => $this->id,
            "created_time"     => $this->createdTime->format(Date::FORMAT),
            "last_edited_time" => $this->lastEditedTime->format(Date::FORMAT),
            "in_trash"         => $this->inTrash,
            "icon"             => $this->icon?->toArray(),
            "cover"            => $this->cover?->toArray(),
            "properties"       => array_map(fn($p) => $p->toArray(), $this->properties),
            "parent"           => $this->parent->toArray(),
            "url"              => $this->url,
            "public_url"       => $this->publicUrl,
            "is_locked"        => $this->isLocked,
        ];

        if ($this->createdBy !== null) {
            $array["created_by"] = $this->createdBy->toArray();
        }

        if ($this->lastEditedBy !== null) {
            $array["last_edited_by"] = $this->lastEditedBy->toArray();
        }

        return $array;
    }

    /**
     * @psalm-assert-if-false null $this->icon
     */
    public function hasIcon(): bool
    {
        return $this->icon !== null;
    }

    public function delete(): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            true,
            $this->icon,
            $this->cover,
            $this->properties,
            $this->parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    /**
     * @deprecated 1.17.0 Use `delete()` instead.
     * @codeCoverageIgnore
     */
    public function archive(): self
    {
        return $this->delete();
    }

    public function restore(): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            false,
            $this->icon,
            $this->cover,
            $this->properties,
            $this->parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    /**
     * @deprecated 1.17.0 Use `restore()` instead.
     * @codeCoverageIgnore
     */
    public function unarchive(): self
    {
        return $this->restore();
    }

    public function changeIcon(Emoji|File|Icon $icon): self
    {
        if ($icon instanceof Emoji) {
            $icon = Icon::fromEmoji($icon);
        }

        if ($icon instanceof File) {
            $icon = Icon::fromFile($icon);
        }

        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            $icon,
            $this->cover,
            $this->properties,
            $this->parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    public function removeIcon(): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            null,
            $this->cover,
            $this->properties,
            $this->parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    public function changeCover(File $cover): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            $this->icon,
            $cover,
            $this->properties,
            $this->parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    public function removeCover(): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            $this->icon,
            null,
            $this->properties,
            $this->parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    public function properties(): PropertyCollection
    {
        return PropertyCollection::create($this->properties);
    }

    public function getProperty(string $propertyName): PropertyInterface
    {
        return $this->properties()->get($propertyName);
    }

    public function addProperty(string $name, PropertyInterface $property): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            $this->icon,
            $this->cover,
            $this->properties()->add($name, $property)->getAll(),
            $this->parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    /** @param array<string, PropertyInterface> $properties */
    public function changeProperties(array $properties): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            $this->icon,
            $this->cover,
            PropertyCollection::create($properties)->getAll(),
            $this->parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    public function changeTitle(string $title): self
    {
        $property = Title::fromString($title);
        $key = $this->properties()->titleKey();

        return $this->addProperty($key, $property);
    }

    public function title(): Title|null
    {
        return $this->properties()->title();
    }

    public function changeParent(PageParent $parent): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            $this->icon,
            $this->cover,
            $this->properties,
            $parent,
            $this->url,
            $this->publicUrl,
            $this->isLocked,
        );
    }

    public function lock(): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            $this->icon,
            $this->cover,
            $this->properties,
            $this->parent,
            $this->url,
            $this->publicUrl,
            true,
        );
    }

    public function unlock(): self
    {
        return new self(
            $this->id,
            $this->createdTime,
            $this->lastEditedTime,
            $this->createdBy,
            $this->lastEditedBy,
            $this->inTrash,
            $this->icon,
            $this->cover,
            $this->properties,
            $this->parent,
            $this->url,
            $this->publicUrl,
            false,
        );
    }
}
