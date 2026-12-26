<?php
namespace skeeks\siteblocks\template;

final class RenderResult
{
    /** @param list<Issue> $notices показ состоялся, но что-то заменено (опасный адрес) */
    public function __construct(
        public readonly string $html,
        public readonly ?Issue $error,
        public readonly array $notices,
        public readonly int $steps,
        public readonly int $bytes,
    ) {}

    public function ok(): bool
    {
        return $this->error === null;
    }
}
