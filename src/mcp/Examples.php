<?php
namespace skeeks\siteblocks\mcp;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\template\liquid\element\AreaPartTag;

/** Примеры шаблонов из папки examples. Пакет их на сайт не ставит и не обновляет: сохранённая копия принадлежит сайту. */
final class Examples
{
    private const LIST = [
        'cards-slider' => ['title' => 'Слайдер карточек: листается пальцем и без скрипта, часть js добавляет кнопки и требует права cms.view.script', 'source' => 'content', 'fragments' => ['card']],
        'cards-grid' => ['title' => 'Сетка карточек с тем же фрагментом', 'source' => 'content', 'fragments' => ['card']],
        'dealer-brands' => ['title' => 'Дилеры карточками вместе с брендами: логотип или название, ссылка на бренд. Нужны поля записи: city, phone — текст, brands — «Бренд магазина», несколько значений (component_settings {"fieldElement": "selectMulti"})', 'source' => 'content', 'fragments' => []],
        'products-slider' => ['title' => 'Слайдер товаров: листается пальцем, колесом и клавишами, скрипта нет', 'source' => 'product', 'fragments' => ['product-card']],
        'products-grid' => ['title' => 'Сетка товаров с тем же фрагментом «карточка товара»', 'source' => 'product', 'fragments' => ['product-card']],
        'products-more' => ['title' => 'Сетка товаров с кнопкой «Показать ещё»: порция равна limit блока. Такая же обёртка подходит и коллекциям, и записям', 'source' => 'product', 'fragments' => ['product-card']],
        'products-sale' => ['title' => 'Только товары со скидкой, вместе с заголовком: нет скидок — нет и его. Ставить с limit="60": выйдут те из отобранных, у которых скидка есть', 'source' => 'product', 'fragments' => ['product-card']],
        'collections-slider' => ['title' => 'Слайдер коллекций: листается пальцем, колесом и клавишами, скрипта нет', 'source' => 'collection', 'fragments' => ['collection-card']],
        'collections-grid' => ['title' => 'Сетка коллекций с тем же фрагментом «карточка коллекции»', 'source' => 'collection', 'fragments' => ['collection-card']],
        'brand-logos' => ['title' => 'Логотипы брендов ровной сеткой; у бренда без логотипа — название. Ставить с has="logo", если нужны только логотипы', 'source' => 'brand', 'fragments' => []],
        'shop-numbers' => ['title' => 'Показатели магазина: товары, бренды, коллекции, разделы со словами в нужной форме', 'source' => 'stats', 'fragments' => []],
    ];
    /** Страница бренда и коллекции: шаблоны блоков внутри неё и фрагменты этих блоков. */
    private const PAGES = [
        'brand-page' => ['title' => 'Страница бренда: крошки, логотип, разделы, коллекции и популярные товары этого бренда, каталог с фильтром, описание', 'source' => 'brand',
            'views' => ['page-collections' => 'collection', 'page-products' => 'product'], 'fragments' => ['collection-card', 'product-card']],
        'collection-page' => ['title' => 'Страница коллекции: крошки, фото, цена «от», характеристики, каталог с фильтром, описание, другие коллекции бренда', 'source' => 'collection',
            'views' => ['page-collections' => 'collection'], 'fragments' => ['collection-card']],
    ];
    /** Шапка и подвал: шаблон, шаблоны блоков внутри него и части других пакетов, без которых он не опубликуется. */
    private const AREAS = [
        'shop-header' => ['title' => 'Шапка магазина: логотип, поиск, телефон, меню, избранное, сравнение и корзина с числами и суммой; на телефоне — меню в панели', 'purpose' => 'header', 'views' => ['shop-menu' => 'menu', 'shop-phone' => 'contacts'], 'needs' => ['cart', 'favorites', 'compare']],
        'shop-footer' => ['title' => 'Подвал магазина и закреплённая панель с корзиной: снизу, слева или справа, отдельно для телефона и компьютера — место меняют одним классом', 'purpose' => 'footer', 'views' => ['shop-menu' => 'menu', 'shop-phone' => 'contacts'], 'needs' => ['cart', 'favorites', 'compare']],
    ];
    private const FILES = ['wrapper' => 'wrapper.liquid', 'item' => 'item.liquid', 'empty' => 'empty.liquid', 'css' => 'style.css', 'js' => 'script.js'];

    /** @return array<string, string> код => что это */
    public static function of(string $source): array
    {
        return array_map(fn ($example) => $example['title'], array_filter(self::LIST, fn ($example) => $example['source'] === $source));
    }

    /**
     * Текст примера в том виде, в каком его принимает cms_view_draft_save. also — остальные примеры на тех же фрагментах: читать их отдельно не нужно.
     *
     * @param bool $isScript ключ вправе ставить скрипты; иначе части js в ответе нет — её всё равно не примут
     */
    public static function get(string $source, string $code, bool $isScript = true): array
    {
        $example = isset(self::of($source)[$code]) ? self::LIST[$code] : throw new BlockError('example.unknown', "Примера «{$code}» у источника {$source} нет, есть: ".(implode(', ', array_keys(self::of($source))) ?: 'ни одного'));

        return ['code' => $code, 'title' => $example['title'], 'source' => $source, 'parts' => self::parts($code, $isScript),
            'also' => array_map(fn ($other) => ['title' => self::LIST[$other]['title'], 'parts' => self::parts($other, $isScript)], array_filter(array_combine($codes = array_keys(self::of($source)), $codes),
                fn ($other) => $other !== $code && self::LIST[$other]['fragments'] === $example['fragments'])),
            'fragments' => self::fragments($example['fragments'], $isScript)];
    }

    /** @return array<string, string> код => что это: образцы страниц записей этого источника */
    public static function pages(string $source): array
    {
        return array_map(fn ($page) => $page['title'], array_filter(self::PAGES, fn ($page) => $page['source'] === $source));
    }

    /** Образец страницы вместе со всем, без чего она не опубликуется. */
    public static function page(string $code): array
    {
        $page = self::PAGES[$code];

        return ['code' => $code, 'title' => $page['title'], 'purpose' => 'page', 'source' => $page['source'], 'parts' => self::parts($code, false), 'fragments' => self::fragments($page['fragments'], false),
            'views' => array_combine(array_keys($page['views']), array_map(fn ($name) => ['source' => $page['views'][$name], 'parts' => self::parts($name, false)], array_keys($page['views'])))];
    }

    private static function fragments(array $codes, bool $isScript): array
    {
        return array_combine($codes, array_map(fn ($code) => ['purpose' => 'fragment', 'params' => json_decode((string) file_get_contents(self::folder($code).'/params.json'), true, 4, JSON_THROW_ON_ERROR), 'parts' => self::parts($code, $isScript)], $codes));
    }

    /** @return array<string, string> код => что это; образец, части которого на сайте нет, не предлагается */
    public static function areas(): array
    {
        return array_map(fn ($area) => $area['title'], array_filter(self::AREAS, fn ($area) => !array_diff($area['needs'], array_keys(AreaPartTag::parts()))));
    }

    /** Образец шапки или подвала вместе с остальными: читать их отдельно не нужно. */
    public static function area(string $code): array
    {
        $areas = self::areas();
        if (!isset($areas[$code])) {
            throw new BlockError('example.unknown', isset(self::AREAS[$code]) ? "Образцу «{$code}» нужен магазин (skeeks/cms-shop новее 3.2.7.60)" : "Образца «{$code}» нет, есть: ".(implode(', ', array_keys($areas)) ?: 'ни одного'));
        }
        $one = fn (string $name) => ['title' => $areas[$name], 'purpose' => self::AREAS[$name]['purpose'], 'parts' => self::parts($name, false)];
        $others = array_values(array_diff(array_keys($areas), [$code]));
        $views = array_merge(...array_map(fn ($name) => self::AREAS[$name]['views'], [$code, ...$others]));

        return ['code' => $code] + $one($code) + ['also' => array_combine($others, array_map($one, $others)),
            'views' => array_combine(array_keys($views), array_map(fn ($name) => ['source' => $views[$name], 'parts' => self::parts($name, false)], array_keys($views)))];
    }

    private static function parts(string $code, bool $isScript): array
    {
        $parts = array_map(fn ($file) => is_file(self::folder($code)."/$file") ? (string) file_get_contents(self::folder($code)."/$file") : '', self::FILES);

        return array_filter($isScript ? $parts : ['js' => ''] + $parts, fn ($text) => $text !== '');
    }

    private static function folder(string $code): string
    {
        return dirname(__DIR__, 2)."/examples/$code";
    }
}
