<?php
namespace skeeks\siteblocks\page;

use skeeks\siteblocks\source\SourceContext;

/**
 * Готовые части шапки и подвала, которые даёт другой пакет: корзина — магазин. Класс принадлежит пакету-владельцу и подключается настройкой:
 *
 *   'params' => ['siteBlocks' => ['parts' => ['shop' => \skeeks\cms\shop\blocks\HeaderParts::class]]]
 *
 * Часть выполняется при каждом показе, и из готовой шапки тоже: в общий кеш её вывод не попадает, поэтому личное — число в корзине — обязано решаться
 * в html(). Скрипты и стили часть подключает там же.
 */
interface PartSource
{
    /**
     * Какие части есть у пакета: имя => about — что выводит, args — параметры шаблона, sample — из каких тегов состоит (законченный HTML).
     * Вид параметра: null — класс CSS, PartTag::TEXT — подпись, PartTag::FLAG — true или false, перечень — одно из значений, первое действует по умолчанию.
     * Ставить такую часть можно сколько угодно раз, поэтому id в её HTML быть не должно. Имя части самого пакета блоков занять нельзя.
     *
     * @return array<string, array{about: string, args: array<string, string|array|null>, sample: string}>
     */
    public static function parts(): array;

    /** Почему на этом сайте часть сейчас ничего не выведет; null — выведет. Спрашивает проверка до публикации. @param array<string, string|bool> $args */
    public function problem(string $name, array $args, SourceContext $context): ?string;

    /**
     * HTML части: теги закрыты, всё экранировано. Пусто — выводить нечего, причина — SourceContext::notice().
     *
     * @param array<string, string|bool> $args
     * @param bool $isPreview просмотр черновика: вид — как у гостя, действий нет
     */
    public function html(string $name, array $args, SourceContext $context, bool $isPreview): string;
}
