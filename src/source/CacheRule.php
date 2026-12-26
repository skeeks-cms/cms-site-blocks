<?php
namespace skeeks\siteblocks\source;

final class CacheRule
{
    /**
     * @param list<string> $tags от чего зависят данные: метки, которые сбрасываются при их изменении
     * @param string $variant что ещё меняет вид кроме параметров блока, например открытый пункт меню
     */
    public function __construct(
        public readonly array $tags,
        public readonly string $variant = '',
    ) {}
}
