<?php
namespace skeeks\siteblocks\template;

final class Issue
{
    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly string $template,
        public readonly ?int $line = null,
    ) {}

    public function __toString(): string
    {
        return "[{$this->code}] {$this->template}".($this->line ? ":{$this->line}" : '').' '.$this->message;
    }
}
