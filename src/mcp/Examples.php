<?php
namespace skeeks\siteblocks\mcp;

use skeeks\siteblocks\BlockError;

/** Примеры шаблонов из папки examples. Пакет их на сайт не ставит и не обновляет: сохранённая копия принадлежит сайту. */
final class Examples
{
    private const LIST = [
        'cards-slider' => ['title' => 'Слайдер карточек: листается пальцем и без скрипта, часть js добавляет кнопки и требует права cms.view.script', 'source' => 'content', 'fragments' => ['card']],
        'cards-grid' => ['title' => 'Сетка карточек с тем же фрагментом', 'source' => 'content', 'fragments' => ['card']],
        'products-slider' => ['title' => 'Слайдер товаров: листается пальцем, колесом и клавишами, скрипта нет', 'source' => 'product', 'fragments' => ['product-card']],
        'products-grid' => ['title' => 'Сетка товаров с тем же фрагментом «карточка товара»', 'source' => 'product', 'fragments' => ['product-card']],
        'products-sale' => ['title' => 'Только товары со скидкой, вместе с заголовком: нет скидок — нет и его. Ставить с limit="60": выйдут те из отобранных, у которых скидка есть', 'source' => 'product', 'fragments' => ['product-card']],
        'collections-slider' => ['title' => 'Слайдер коллекций: листается пальцем, колесом и клавишами, скрипта нет', 'source' => 'collection', 'fragments' => ['collection-card']],
        'collections-grid' => ['title' => 'Сетка коллекций с тем же фрагментом «карточка коллекции»', 'source' => 'collection', 'fragments' => ['collection-card']],
        'brand-logos' => ['title' => 'Логотипы брендов ровной сеткой; у бренда без логотипа — название. Ставить с has="logo", если нужны только логотипы', 'source' => 'brand', 'fragments' => []],
        'shop-numbers' => ['title' => 'Показатели магазина: товары, бренды, коллекции, разделы со словами в нужной форме', 'source' => 'stats', 'fragments' => []],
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
            'fragments' => array_combine($example['fragments'], array_map(fn ($fragment) => ['purpose' => 'fragment', 'params' => json_decode((string) file_get_contents(self::folder($fragment).'/params.json'), true, 4, JSON_THROW_ON_ERROR), 'parts' => self::parts($fragment, $isScript)], $example['fragments']))];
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
