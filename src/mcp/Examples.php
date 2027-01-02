<?php
namespace skeeks\siteblocks\mcp;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\SiteTime;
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
        'form-window' => ['title' => 'Окно с формой заявки: открывает любая ссылка на любой странице, в заявку попадает, откуда его открыли. Часть js (Esc, фокус, откуда открыто) требует права cms.view.script, без неё окно открывает сама ссылка', 'source' => 'contacts', 'fragments' => [], 'needs' => ['form'],
            'how' => 'Блок ставят на сайт один раз, в свой подвал или шапку (шаблон с purpose=footer или header): <sx-block type="contacts" view="form-window"></sx-block>. Открывает окно любая ссылка: <a href="#zayavka">Заказать звонок</a>, тему задаёт data-topic="Окна". Чтобы в заявке было видно, откуда открыли, добавьте форме поле с кодом source (form2_form_property_create): component_settings {"fieldElement": "hiddenInput"}; страница в заявке видна и без него. Своего подвала нет — поставьте блок в текст нужной страницы.'],
        'open-now' => ['title' => '«Сейчас открыто, до 18:00» по режиму работы сайта и по его времени, а не по часам посетителя. Часть js требует права cms.view.script, без неё выводятся только часы работы', 'source' => 'contacts', 'fragments' => [],
            'how' => 'Ставят в шапку, подвал или страницу контактов: <sx-block type="contacts" view="open-now"></sx-block>. Часы берутся из режима работы в контактах сайта, часовой пояс сайта уже вписан в data-zone. Праздников в режиме работы нет.'],
        'big-menu' => ['title' => 'Большое меню каталога с картинками разделов: раскрывается нажатием, пальцем и с клавиатуры. Часть js добавляет наведение мыши, Esc и закрытие щелчком мимо, для неё нужно право cms.view.script', 'source' => 'section', 'fragments' => [],
            'how' => 'Ставят в шапку: <sx-block type="section" parent="КОД РАЗДЕЛА КАТАЛОГА" limit="24" view="big-menu"></sx-block>. Картинка — главная картинка раздела, под разделом — до шести вложенных. Ширину панели меняет --big-menu-width; на телефоне меню занимает всю строку.'],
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
    /** Вставки в штатные страницы: source — чьи поля в item, place — с чем их ставят. */
    private const INSERTS = [
        'product-note' => ['title' => 'Под ценой товара: кнопка «Уточнить наличие», которая сама передаёт товар в заявку, и три преимущества. Окно с формой — образец form-window', 'source' => 'product', 'place' => ['place' => 'product-price', 'view' => 'product-note'],
            'how' => 'Кнопка открывает окно заявки: возьмите его образцом form-window (source=contacts) и поставьте один раз на страницу — блоком в своём подвале или ещё одной вставкой в product-end: <sx-block type="contacts" view="form-window"></sx-block>. Название товара уходит в заявку из data-topic, если сохранён скрипт form-window (право cms.view.script) и у формы есть поле source; без них в заявке останется адрес страницы товара. Нет окна — замените адрес кнопки на телефон: href="tel:…". Тексты преимуществ — для примера, впишите свои.'],
        'catalog-ad' => ['title' => 'Рекламная карточка среди товаров каталога', 'source' => '', 'place' => ['place' => 'catalog-ad', 'view' => 'catalog-ad', 'after' => 4, 'section' => 'КОД РАЗДЕЛА'],
            'how' => 'Без section карточка стоит во всех разделах, подборках, у брендов и коллекций. Показана на первой странице списка; когда выбран фильтр или открыта подборка, скрыта — with_filter=true показывает и тогда. Адрес и тексты — для примера, впишите свои.'],
    ];
    /** Где ещё искать образец: помощник спрашивает о форме или меню, а шаблон стоит у другого источника. */
    private const NEAR = ['form' => ['form-window'], 'menu' => ['big-menu']];
    /** Что в файлах образца заменяет сайт: код формы и часовой пояс шаблону неизвестны. */
    private const FORM = 'form="callback"';
    private const ZONE = 'data-zone="Europe/Moscow"';
    private const FILES = ['wrapper' => 'wrapper.liquid', 'item' => 'item.liquid', 'empty' => 'empty.liquid', 'css' => 'style.css', 'js' => 'script.js'];

    /** @return array<string, string> код => что это; образец, источника которого на сайте нет, не предлагается */
    public static function of(string $source): array
    {
        return array_map(fn ($example) => $example['title'], array_filter(self::LIST, fn ($example) => $example['source'] === $source && self::isPossible($example)));
    }

    private static function isPossible(array $example): bool
    {
        return !array_diff($example['needs'] ?? [], array_keys(array_filter(\Yii::$app->params['siteBlocks']['sources'] ?? [])));
    }

    /**
     * Готовое поведение, за которым обычно пишут скрипт заново: всё или то, что ищут у этого источника.
     *
     * @return array<string, array{source: string, title: string}>
     */
    public static function ready(?string $near = null): array
    {
        $codes = $near === null ? array_keys(array_filter(self::LIST, fn ($example) => isset($example['how']))) : self::NEAR[$near] ?? [];

        return array_map(fn ($example) => ['source' => $example['source'], 'title' => $example['title']], array_filter(array_intersect_key(self::LIST, array_flip($codes)), fn ($example) => self::isPossible($example)));
    }

    /** Как поставить этот образец. */
    public static function how(string $code): string
    {
        return self::LIST[$code]['how'] ?? '';
    }

    /**
     * Текст примера в том виде, в каком его принимает cms_view_draft_save. also — остальные примеры на тех же фрагментах: читать их отдельно не нужно.
     *
     * @param string|null $form код формы этого сайта для образца с формой
     * @param bool $isScript ключ вправе ставить скрипты; иначе части js в ответе нет — её всё равно не примут
     */
    public static function get(string $source, string $code, bool $isScript = true, ?string $form = null): array
    {
        $example = isset(self::of($source)[$code]) ? self::LIST[$code] : throw new BlockError('example.unknown', "Примера «{$code}» у источника {$source} нет, есть: ".(implode(', ', array_keys(self::of($source))) ?: 'ни одного'));

        return ['code' => $code, 'title' => $example['title'], 'source' => $source, 'parts' => self::fitted(self::parts($code, $isScript), $form),
            'also' => array_map(fn ($other) => ['title' => self::LIST[$other]['title'], 'parts' => self::parts($other, $isScript)], array_filter(array_combine($codes = array_keys(self::of($source)), $codes),
                fn ($other) => $other !== $code && $example['fragments'] && self::LIST[$other]['fragments'] === $example['fragments'])),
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

    /** @return array<string, string> код => что это */
    public static function inserts(): array
    {
        return array_map(fn ($insert) => $insert['title'], self::INSERTS);
    }

    /** Вставка вместе с тем, как её поставить. */
    public static function insert(string $code): array
    {
        $insert = self::INSERTS[$code] ?? throw new BlockError('example.unknown', "Образца «{$code}» нет, есть: ".implode(', ', array_keys(self::INSERTS)));

        return ['example' => ['code' => $code, 'title' => $insert['title'], 'purpose' => 'insert'] + ($insert['source'] === '' ? [] : ['source' => $insert['source']]) + ['parts' => self::parts($code, false)],
            'place_set' => $insert['place'], 'message' => 'Сохраните через cms_view_draft_save, потом поставьте: cms_view_place_set с параметрами из place_set; всё вместе — одним набором (change_set_id). '.$insert['how']];
    }

    /** Образец, готовый к публикации на этом сайте. */
    private static function fitted(array $parts, ?string $form): array
    {
        $zone = 'data-zone="'.htmlspecialchars(SiteTime::zone()->getName()).'"';

        return array_map(fn ($text) => strtr($text, [self::ZONE => $zone] + ($form === null ? [] : [self::FORM => 'form="'.htmlspecialchars($form).'"'])), $parts);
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
