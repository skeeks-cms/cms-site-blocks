<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\template\Type;
use yii\db\Query;

/**
 * Дополнительное поле, которое ссылается на записи другого пакета: бренд и коллекция магазина. Класс принадлежит пакету-владельцу и подключается настройкой,
 * ключ — вид поля:
 *
 *   'params' => ['siteBlocks' => ['links' => [\skeeks\cms\shop\properties\BrandPropertyType::class => \skeeks\cms\shop\blocks\BrandLinks::class]]]
 *
 * В базе у такого поля лежит номер записи (value и value_enum). Дальше оно работает как поле-ссылка: item.props.brands[].name и filter-brands="…",
 * с теми же пределами связей. Записи в блоке нет — выключена или удалена, значит, и в rows() её нет: одно значение тогда пустое, в списке она пропускается.
 */
interface LinkSource
{
    /** Имя вида записи в описании полей: brand. */
    public static function name(): string;

    /** @return array<string, Type> name и id — обязательно: их берёт готовая часть choices */
    public function fields(SourceContext $context): array;

    /**
     * Одной загрузкой на весь блок: число запросов от числа записей не зависит.
     *
     * @param list<int> $ids
     * @param string $path где запись стоит в шаблоне: props.brands[] — для SourceContext::uses()
     * @return array<int, array<string, mixed>> номер => поля; недоступной посетителю нет
     */
    public function rows(array $ids, SourceContext $context, string $path): array;

    /**
     * От чего зависят названные в шаблоне поля. Спрашивают при каждом показе, до кеша: правку мимо моделей источник отдаёт в CacheRule::$variant.
     *
     * @param Query $named номера, которые стоят в этом поле у всех записей: подзапрос. Сверять весь справочник не нужно — в общей базе он бывает огромным
     * @return CacheRule|null null — такой блок хранить нельзя, причина — SourceContext::live()
     */
    public function rule(SourceContext $context, string $path, Query $named): ?CacheRule;

    /**
     * Записи, названные в filter-…: кодом или номером.
     *
     * @param list<string> $refs
     * @return list<int>
     * @throws \skeeks\siteblocks\BlockError такой записи нет
     */
    public function ids(array $refs, SourceContext $context): array;

    /** Какие из этих записей посетителю доступны. @param list<int> $ids @return list<int> */
    public function visible(array $ids, SourceContext $context): array;

    /** Номер записи, чья страница открыта: filter-…="current". */
    public function current(SourceContext $context): ?int;
}
