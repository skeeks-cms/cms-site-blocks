<?php
namespace skeeks\siteblocks\source;

/** Источник, который умеет сосчитать записи, не загружая их: {{ total }} и обёртка без {{ items }}. */
interface CountedSource
{
    /** Сколько записей подходит под параметры блока, без предела limit. */
    public function total(array $params, SourceContext $context): int;
}
