<?php
namespace skeeks\siteblocks\html;

/** Один <sx-block> из доверенного HTML: параметры и запасной текст. */
final class BlockTag
{
    /** @param array<string, string> $attributes имена строчными, как их видит браузер */
    public function __construct(
        public readonly array $attributes,
        public readonly string $fallback = '',
        /** тег, как он написан: для журнала */
        public readonly string $source = '',
    ) {}
}
