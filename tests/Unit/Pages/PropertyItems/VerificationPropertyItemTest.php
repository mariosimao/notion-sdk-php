<?php

namespace Notion\Test\Unit\Pages\PropertyItems;

use DateTimeImmutable;
use Notion\Common\Date;
use Notion\Pages\Properties\PropertyType;
use Notion\Pages\Properties\VerificationState;
use Notion\Pages\PropertyItems\PropertyItemFactory;
use Notion\Pages\PropertyItems\VerificationPropertyItem;
use Notion\Users\User;
use PHPUnit\Framework\TestCase;

class VerificationPropertyItemTest extends TestCase
{
    public function test_create(): void
    {
        $date = Date::createRange(
            new DateTimeImmutable("2026-09-01T09:00:00Z"),
            new DateTimeImmutable("2026-10-01T09:00:00Z"),
        );
        $user = User::create("c2f20311-9e54-4d11-8c79-7398424ae41e");

        $item = VerificationPropertyItem::create(VerificationState::Verified, $date, $user, "vrfy");

        $this->assertSame("vrfy", $item->metadata()->id);
        $this->assertSame(PropertyType::Verification, $item->metadata()->type);
        $this->assertTrue($item->isVerified());
        $this->assertFalse($item->isUnverified());
        $this->assertFalse($item->isExpired());
        $this->assertSame($date, $item->date);
        $this->assertSame($user, $item->verifiedBy);
    }

    public function test_verified_array_conversion(): void
    {
        $array = [
            "object" => "property_item",
            "id"     => "vrfy",
            "type"   => "verification",
            "verification" => [
                "state" => "verified",
                "date"  => [
                    "start" => "2026-09-01T09:00:00.000000Z",
                    "end"   => "2026-10-01T09:00:00.000000Z",
                ],
                "verified_by" => [
                    "object" => "user",
                    "id"     => "c2f20311-9e54-4d11-8c79-7398424ae41e",
                ],
            ],
        ];

        $item = VerificationPropertyItem::fromArray($array);
        $fromFactory = PropertyItemFactory::fromArray($array);

        $this->assertInstanceOf(VerificationPropertyItem::class, $fromFactory);
        $this->assertEquals($array, $item->toArray());
        $this->assertEquals($array, $fromFactory->toArray());
        $this->assertTrue($item->isVerified());
        $this->assertSame("c2f20311-9e54-4d11-8c79-7398424ae41e", $item->verifiedBy?->id);
    }

    public function test_unverified_and_null_from_array(): void
    {
        $unverified = VerificationPropertyItem::fromArray([
            "object" => "property_item",
            "id"     => "vrfy",
            "type"   => "verification",
            "verification" => [
                "state"       => "unverified",
                "date"        => null,
                "verified_by" => null,
            ],
        ]);

        $this->assertTrue($unverified->isUnverified());
        $this->assertNull($unverified->date);
        $this->assertNull($unverified->verifiedBy);

        $nullItem = VerificationPropertyItem::fromArray([
            "object"       => "property_item",
            "id"           => "vrfy",
            "type"         => "verification",
            "verification" => null,
        ]);

        $this->assertTrue($nullItem->isUnverified());
    }

    public function test_expired_from_array(): void
    {
        $item = VerificationPropertyItem::fromArray([
            "object" => "property_item",
            "id"     => "vrfy",
            "type"   => "verification",
            "verification" => [
                "state" => "expired",
                "date"  => [
                    "start"     => "2026-08-01T09:00:00.000Z",
                    "end"       => "2026-09-01T09:00:00.000Z",
                    "time_zone" => null,
                ],
                "verified_by" => [
                    "object" => "user",
                    "id"     => "c2f20311-9e54-4d11-8c79-7398424ae41e",
                ],
            ],
        ]);

        $this->assertTrue($item->isExpired());
        $this->assertFalse($item->isVerified());
        $this->assertFalse($item->isUnverified());
    }
}
