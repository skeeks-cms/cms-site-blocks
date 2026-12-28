<?php
namespace skeeks\siteblocks\template\liquid\element;

use skeeks\siteblocks\template\liquid\HtmlSamples;

/** Готовая часть шапки или подвала: {% part "search" %}, {% part "login", class: "link" %}, {% part "mobile-menu", root: "uslugi" %}. */
final class AreaPartTag extends PartTag
{
    public const PARTS = [
        'search' => ['class' => null, 'label' => self::TEXT],
        'login' => ['class' => null, 'label' => self::TEXT],
        'mobile-menu' => ['class' => null, 'label' => self::TEXT, 'root' => self::SECTION],
    ];
    protected const ELSEWHERE = [
        'text' => self::RECORD, 'breadcrumbs' => self::RECORD.': путь — часть страницы, а шапка одна на все', 'schema' => self::RECORD,
        'map' => self::WRAPPER, 'choices' => self::WRAPPER,
        'cart' => self::SHOP, 'favorites' => self::SHOP, 'favorite' => self::SHOP, 'compare' => self::SHOP,
    ];
    private const RECORD = 'ставится только в шаблоне страницы записи';
    private const SHOP = 'появится вместе с шаблонами магазина, пока её нет. Обычная ссылка работает: <a href="/shop/cart">';

    /** Из каких тегов состоит часть: по образцу видно, что форму поставили в форму, а ссылку — в ссылку. */
    public function sample(): string
    {
        return match ($this->part) {
            'search' => '<form><label>x</label><input name="x"><button>x</button></form>',
            'login' => '<a href="#">x</a>',
            'mobile-menu' => '<details><summary>x</summary><nav><ul><li><a href="#">x</a></li></ul></nav></details>',
            default => HtmlSamples::PLACE,
        };
    }
}
