<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\template\Type;
use yii\db\ActiveRecord;

/**
 * Данные вставки: одна запись открытой страницы или ни одной. Отбора здесь нет: страницу открыл контроллер, и товар, которого в списках сейчас не показывают, на своей
 * странице есть. Поля и рабочие элементы — источника этих записей.
 *
 * Запись уже прочитана страницей, поэтому подпись ей не нужна: в ключе готовой вставки стоят сами значения полей, какими их видит этот посетитель. Другая цена — другой ключ.
 */
final class InsertSource implements SourceInterface, ElementSource
{
    /**
     * @param (SourceInterface&RecordSource)|null $source null — у места записи нет, в шаблоне только page, section и site
     * @param ActiveRecord|null $record null — шаблон её полей не называет, или его только проверяют
     * @param string $print отпечаток значений полей записи
     */
    public function __construct(private readonly ?SourceInterface $source, private readonly ?ActiveRecord $record = null, private readonly string $print = '') {}

    public function title(): string
    {
        return 'Вставка в штатную страницу';
    }

    public function params(): array
    {
        return [];
    }

    public function type(?array $params, SourceContext $context): Type
    {
        return $this->source?->type($params, $context) ?? Type::object('insert', []);
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        if (!$this->record) {
            return new ItemList([[]]);
        }
        $list = $this->source->loadRecords([$this->record], $context);

        // Без штатного закрытия 18+: страница закрывает себя сама, а фото и свойства закрытого товара источник и так не отдаёт.
        return new ItemList($list->items, $list->origins, $list->until);
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        return new CacheRule([], $this->print);
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        return [];
    }

    /** Чужую запись элемент не примет: это проверяет его тег. */
    public static function elements(): array
    {
        return array_values(\Yii::$app->get('siteBlocks')->elements());
    }

    public function fill(array $places, SourceContext $context, ?string $preview): array
    {
        return $this->source instanceof ElementSource ? $this->source->fill($places, $context, $preview) : [];
    }
}
