<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\template\Type;

/**
 * Источник живых данных. Класс принадлежит пакету-владельцу данных и подключается настройкой, без зависимости от этого пакета:
 *
 *   'params' => ['siteBlocks' => ['sources' => ['product' => \skeeks\cms\shop\blocks\ProductSource::class]]]
 *
 * Сайт, публикацию и права источник ограничивает сам: параметры блока это ограничение только сужают.
 */
interface SourceInterface
{
    public function title(): string;

    /**
     * Параметры блока. Имя с «*» на конце — семейство: 'filter-*'. type и view есть у всех, их не описывают.
     *
     * @return array<string, Param>
     */
    public function params(): array;

    /**
     * Поля одного элемента. По ним проверяется шаблон, и только они доходят до него.
     *
     * @param array<string, mixed>|null $params параметры блока; null — вообще: что бывает у этого источника на этом сайте
     */
    public function type(?array $params, SourceContext $context): Type;

    /**
     * Элементы блока. Число запросов к базе от числа элементов не зависит.
     *
     * @param array<string, mixed> $params разобранные параметры; необязательные без умолчания отсутствуют
     */
    public function load(array $params, SourceContext $context): ItemList;

    /** Когда готовый HTML можно показать другому посетителю. null — никогда: данные зависят от того, кто смотрит. */
    public function cache(array $params, SourceContext $context): ?CacheRule;

    /**
     * Условия мест, под которые подходит блок, от узкого к общему: [['tree', 5], ['content', 2]].
     *
     * @return list<array{0: string, 1: int}>
     */
    public function placeScopes(array $params, SourceContext $context): array;
}
