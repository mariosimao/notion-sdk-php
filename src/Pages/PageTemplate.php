<?php

namespace Notion\Pages;

use DateTimeZone;
use Notion\DataSources\Template;

/**
 * Template applied when creating or updating a page
 *
 * @psalm-type PageTemplateJson = array{
 *      type: "none"|"default"|"template_id",
 *      template_id?: string,
 *      timezone?: string
 * }
 *
 * @psalm-immutable
 */
final readonly class PageTemplate
{
    private function __construct(
        public PageTemplateType $type,
        public string|null $templateId,
        public DateTimeZone|null $timeZone,
    ) {
    }

    public static function none(): self
    {
        return new self(PageTemplateType::None, null, null);
    }

    /**
     * Apply the data source's default template
     *
     * @param DateTimeZone|null $timeZone IANA timezone used to resolve template variables like `@now` and `@today`
     */
    public static function default(DateTimeZone|null $timeZone = null): self
    {
        return new self(PageTemplateType::Default, null, $timeZone);
    }

    /** @param DateTimeZone|null $timeZone IANA timezone used to resolve template variables like `@now` and `@today` */
    public static function fromId(string $templateId, DateTimeZone|null $timeZone = null): self
    {
        return new self(PageTemplateType::TemplateId, $templateId, $timeZone);
    }

    /** @param DateTimeZone|null $timeZone IANA timezone used to resolve template variables like `@now` and `@today` */
    public static function fromTemplate(Template $template, DateTimeZone|null $timeZone = null): self
    {
        return self::fromId($template->id, $timeZone);
    }

    public function isNone(): bool
    {
        return $this->type === PageTemplateType::None;
    }

    public function isDefault(): bool
    {
        return $this->type === PageTemplateType::Default;
    }

    /**
     * @psalm-assert-if-true string $this->templateId
     */
    public function isTemplateId(): bool
    {
        return $this->type === PageTemplateType::TemplateId;
    }

    /** @psalm-return PageTemplateJson */
    public function toArray(): array
    {
        $array = [ "type" => $this->type->value ];

        if ($this->templateId !== null) {
            $array["template_id"] = $this->templateId;
        }

        if ($this->timeZone !== null) {
            $array["timezone"] = $this->timeZone->getName();
        }

        return $array;
    }
}
