<?php
namespace skeeks\siteblocks\template\liquid\element;

use Keepsuit\Liquid\Parse\TagParseContext;
use skeeks\siteblocks\template\TemplateError;

/** Готовая часть обёртки блока: {% part "map", point: "coords" %}, {% part "choices", field: "city", label: "Все города" %}. */
final class BlockPartTag extends PartTag
{
    public const PARTS = [
        'map' => ['point' => self::FIELD, 'class' => null],
        'choices' => ['field' => self::FIELD, 'label' => self::TEXT, 'class' => null],
        'more' => ['label' => self::TEXT, 'class' => null],
    ];
    protected const ELSEWHERE = [
        'text' => self::RECORD, 'breadcrumbs' => self::RECORD, 'schema' => self::RECORD, 'catalog' => self::RECORDS,
        'search' => self::SITE_AREA, 'login' => self::SITE_AREA, 'mobile-menu' => self::SITE_AREA,
    ];
    private const RECORD = 'ставится только в шаблоне страницы записи';
    private const SITE_AREA = 'ставится только в шаблоне шапки или подвала';

    public function parse(TagParseContext $context): static
    {
        parent::parse($context);
        if ($this->part === 'choices' && !isset($this->args['field'])) {
            throw new TemplateError('part.argument', 'Часть «choices»: не указано поле, по которому выбирают, — {% part "choices", field: "код поля" %}');
        }

        return $this;
    }

    public function sample(): string
    {
        return $this->part === 'map' ? '<div></div>' : '<div><button>x</button></div>';
    }
}
