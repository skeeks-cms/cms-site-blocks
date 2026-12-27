<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\BlockError;

/**
 * Источник, у которого значение параметра берётся из полей открытой записи: filter-city="same".
 *
 * Значения подставляются до кеша, поэтому в ключе стоят они, а не страница: у дилеров одного города блок общий.
 */
interface PageParams
{
    /** @return array<string, mixed> параметры со значениями; BlockError — открыто не то или такого поля нет */
    public function resolve(array $params, SourceContext $context): array;

    /**
     * Проверка до публикации: подойдёт ли параметр странице записей этого вида содержимого.
     *
     * @param int|null $contentId null — вид ещё не выбран: сверяется только поле самого списка
     * @throws BlockError
     */
    public function assertPage(array $params, ?int $contentId, SourceContext $context): void;
}
