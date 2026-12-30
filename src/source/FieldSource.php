<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\template\Type;

/**
 * Поля, которые к записям ядра добавляет другой пакет: число товаров у раздела — магазин. Класс принадлежит пакету-владельцу и подключается настройкой:
 *
 *   'params' => ['siteBlocks' => ['fields' => ['section' => ['shop' => \skeeks\cms\shop\blocks\SectionCounts::class]]]]
 *
 * Вид записей пока один — section: разделы списком, раздел записи (item.section) и пункты меню. Поле, которого шаблон не назвал, источник не спрашивают.
 */
interface FieldSource
{
    /** Все поля источника, какие бывают. По ним видно, назвал ли их шаблон, ещё до вопросов к данным. @return list<string> */
    public static function names(): array;

    /** Какие из них есть на этом сайте. Совпавшее с полем самой записи не добавится. @return array<string, Type> */
    public function fields(SourceContext $context): array;

    /**
     * Число запросов от числа записей не зависит. Верны ли данные не навсегда, источник говорит через SourceContext::expire().
     *
     * @param list<int> $ids
     * @param list<string> $fields названные в шаблоне
     * @return array<int, array<string, mixed>> номер записи => поле => значение; чего нет, то пусто
     */
    public function values(array $ids, array $fields, SourceContext $context): array;

    /** @param list<string> $fields @return list<string>|null метки кеша; null — такой блок хранить нельзя, причина — SourceContext::live() */
    public function tags(array $fields, SourceContext $context): ?array;
}
