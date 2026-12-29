<?php
namespace skeeks\siteblocks;

/** Место рабочего элемента в собранном блоке: какой элемент, поля его записи (ElementTag::FIELDS) и параметры из шаблона. */
final class ElementPlace
{
    /**
     * @param array<string, mixed> $record
     * @param array<string, string> $args
     */
    public function __construct(public readonly string $name, public readonly array $record, public readonly array $args) {}
}
