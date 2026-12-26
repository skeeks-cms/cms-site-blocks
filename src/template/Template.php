<?php
namespace skeeks\siteblocks\template;

/** Шаблон или фрагмент сайта: текст и описание того, что в него передают. */
final class Template
{
    /** @param array<string, Type> $params имя переменной => вид значения */
    public function __construct(
        public readonly string $code,
        public readonly string $source,
        public readonly array $params,
    ) {}
}
