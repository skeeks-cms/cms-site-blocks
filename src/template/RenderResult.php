<?php
namespace skeeks\siteblocks\template;

final class RenderResult
{
    /**
     * @param list<Issue> $notices показ состоялся, но что-то заменено (опасный адрес)
     * @param list<string> $fragments коды выведенных фрагментов
     */
    public function __construct(
        public readonly string $html,
        public readonly ?Issue $error,
        public readonly array $notices,
        public readonly int $steps,
        public readonly int $bytes,
        public readonly array $fragments = [],
    ) {}

    public function ok(): bool
    {
        return $this->error === null;
    }
}
