<?php
namespace skeeks\siteblocks\source;

/**
 * Источник, список которого показывают частями: «Показать ещё». Номера и порядок спрашивают отдельно от самих записей: длинный перечень номеров дёшев, а
 * загружается из него одна порция.
 */
interface PagedSource
{
    /** @return list<int> номера записей блока по порядку, с пределами limit и skip. Порядок однозначный: при равных значениях решает номер */
    public function ids(array $params, SourceContext $context): array;

    /**
     * Эти записи, в этом порядке. Права и отбор проверяет источник, но не заново по всему списку: записи, которой посетителю уже не показать, в ответе нет.
     *
     * @param list<int> $ids
     */
    public function loadIds(array $ids, array $params, SourceContext $context): ItemList;
}
