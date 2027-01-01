<?php
namespace skeeks\siteblocks\template\liquid\element;

use skeeks\siteblocks\page\MoreParts;
use skeeks\siteblocks\template\liquid\HtmlSamples;

/** Готовая часть шапки или подвала: {% part "search" %}, {% part "login", class: "link" %}, {% part "mobile-menu", root: "uslugi" %}. Части других пакетов — MoreParts. */
final class AreaPartTag extends PartTag
{
    public const PARTS = [
        'search' => ['class' => null, 'label' => self::TEXT],
        'login' => ['class' => null, 'label' => self::TEXT],
        'mobile-menu' => ['class' => null, 'label' => self::TEXT, 'root' => self::SECTION],
    ];
    protected const ELSEWHERE = [
        'text' => self::RECORD, 'breadcrumbs' => self::RECORD.': путь — часть страницы, а шапка одна на все', 'schema' => self::RECORD, 'catalog' => self::RECORDS,
        'map' => self::WRAPPER, 'choices' => self::WRAPPER, 'more' => self::WRAPPER,
        'cart' => self::SHOP, 'favorites' => self::SHOP, 'favorite' => self::SHOP, 'compare' => self::SHOP, 'basket' => self::SHOP, 'wishlist' => self::SHOP, 'comparison' => self::SHOP,
    ];
    private const RECORD = 'ставится только в шаблоне страницы записи';
    private const SHOP = 'даёт магазин (skeeks/cms-shop новее 3.2.7.60), а на этом сайте его нет или он старше. Обычная ссылка работает: <a href="/shop/cart">';
    /** Как части магазина называют по привычке => как они называются. */
    private const NAMES = ['favorite' => 'favorites', 'wishlist' => 'favorites', 'basket' => 'cart', 'comparison' => 'compare'];

    public static function parts(): array
    {
        return self::PARTS + MoreParts::args();
    }

    protected static function elsewhere(string $name): ?string
    {
        $right = self::NAMES[$name] ?? null;

        return $right && isset(self::parts()[$right]) ? "называется «{$right}»: {% part \"$right\" %}" : self::ELSEWHERE[$name] ?? null;
    }

    /** Из каких тегов состоит часть: по образцу видно, что форму поставили в форму, а ссылку — в ссылку. */
    public function sample(): string
    {
        return match ($this->part) {
            'search' => '<form><label>x</label><input name="x"><button>x</button></form>',
            'login' => '<a href="#">x</a>',
            'mobile-menu' => '<details><summary>x</summary><nav><ul><li><a href="#">x</a></li></ul></nav></details>',
            default => MoreParts::all()[$this->part]['sample'] ?? HtmlSamples::PLACE,
        };
    }
}
