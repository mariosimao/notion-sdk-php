<?php

namespace Notion\Pages\PropertyItems;

use Notion\Common\Date as CommonDate;
use Notion\Pages\Properties\PropertyType;
use Notion\Pages\Properties\VerificationState;
use Notion\Users\User;

/**
 * @psalm-import-type DateJson from \Notion\Common\Date
 * @psalm-import-type UserJson from \Notion\Users\User
 *
 * @psalm-type VerificationItemJson = array{
 *      id: string,
 *      type: "verification",
 *      verification: array{
 *          state: "verified"|"unverified"|"expired",
 *          date?: DateJson|null,
 *          verified_by?: UserJson|null,
 *      }|null,
 *      ...
 * }
 *
 * @psalm-immutable
 */
final readonly class VerificationPropertyItem implements PropertyItemInterface
{
    private function __construct(
        private PropertyItemMetadata $metadata,
        public VerificationState $state,
        public CommonDate|null $date,
        public User|null $verifiedBy,
    ) {
    }

    public static function create(
        VerificationState $state,
        CommonDate|null $date = null,
        User|null $verifiedBy = null,
        string $id = "",
    ): self {
        $metadata = PropertyItemMetadata::create($id, PropertyType::Verification);

        return new self($metadata, $state, $date, $verifiedBy);
    }

    public static function fromArray(array $array): self
    {
        /** @psalm-var VerificationItemJson $array */
        $metadata = PropertyItemMetadata::fromArray($array);
        $verification = $array["verification"];

        if ($verification === null) {
            return new self($metadata, VerificationState::Unverified, null, null);
        }

        $date = isset($verification["date"]) ? CommonDate::fromArray($verification["date"]) : null;
        $verifiedBy = isset($verification["verified_by"]) ? User::fromArray($verification["verified_by"]) : null;

        return new self(
            $metadata,
            VerificationState::from($verification["state"]),
            $date,
            $verifiedBy,
        );
    }

    public function toArray(): array
    {
        $array = $this->metadata->toArray();

        $verification = [
            "state" => $this->state->value,
            "date"  => $this->date?->toArray(),
        ];

        if ($this->verifiedBy !== null) {
            $verification["verified_by"] = $this->verifiedBy->toArray();
        }

        $array["verification"] = $verification;

        return $array;
    }

    public function metadata(): PropertyItemMetadata
    {
        return $this->metadata;
    }

    public function isVerified(): bool
    {
        return $this->state === VerificationState::Verified;
    }

    public function isUnverified(): bool
    {
        return $this->state === VerificationState::Unverified;
    }

    public function isExpired(): bool
    {
        return $this->state === VerificationState::Expired;
    }
}
