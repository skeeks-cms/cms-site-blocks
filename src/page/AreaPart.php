<?php
namespace skeeks\siteblocks\page;

use skeeks\cms\helpers\UrlHelper;
use skeeks\cms\models\CmsSite;
use skeeks\cms\search\assets\LiveSearchAsset;
use skeeks\siteblocks\assets\PartMenuAsset;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\source\MenuSource;
use skeeks\siteblocks\source\Sections;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\template\liquid\OutputNode;
use yii\helpers\Url;
use yii\web\View;

/**
 * Готовая часть шапки или подвала: поиск, вход, меню для телефона. HTML собирает платформа, всё экранируется здесь.
 *
 * Имена классов sx-part-… — договор с авторами: на них держатся их стили. Без скрипта и чужих стилей всё работает.
 */
final class AreaPart
{
    private const CLASSES = ['search' => 'sx-part-search', 'login' => 'sx-part-login', 'mobile-menu' => 'sx-part-menu'];
    /** Подписи на языке сайта; для остальных языков — английские. */
    private const LABELS = [
        'ru' => ['search' => 'Поиск', 'find' => 'Найти', 'login' => 'Войти', 'account' => 'Личный кабинет', 'menu' => 'Меню', 'inside' => 'Подразделы: '],
        'en' => ['search' => 'Search', 'find' => 'Find', 'login' => 'Log in', 'account' => 'My account', 'menu' => 'Menu', 'inside' => 'Subsections: '],
    ];

    /** @param array<string, string|bool> $args @param bool $asGuest предпросмотр: вход — всегда как у гостя */
    public function __construct(private readonly string $name, private readonly array $args, private readonly SourceContext $context, private readonly BlockCache $cache, private readonly string $address, private readonly bool $asGuest = false) {}

    /** Пустая строка — такой части на сайте нет: причина в замечаниях контекста. */
    public function html(): string
    {
        return match ($this->name) {
            'search' => $this->search(),
            'login' => $this->login(),
            'mobile-menu' => $this->menu(),
            default => MoreParts::html($this->name, $this->args, $this->context, $this->asGuest),
        };
    }

    private static function word(string $name): string
    {
        return (self::LABELS[strtolower(substr((string) \Yii::$app->language, 0, 2))] ?? self::LABELS['en'])[$name];
    }

    /** Признаки внешнего тега: постоянный класс, за ним — класс автора. */
    private function attributes(string $more = '', array $attributes = []): string
    {
        return SectionHtml::attributeText(['class' => trim(self::CLASSES[$this->name].' '.$more).(($this->args['class'] ?? '') === '' ? '' : ' '.$this->args['class'])] + $attributes);
    }

    private static function encode(string $text): string
    {
        // Прежняя разметка [sx]w=…[/sx] ищется в готовом HTML: из строки поиска или названия раздела она выйти не должна.
        return str_replace('[', '&#91;', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    private static function url(?string $url): ?string
    {
        return (string) $url !== '' && OutputNode::isSafeUrl((string) $url) ? self::encode((string) $url) : null;
    }

    public static function hasSearch(): bool
    {
        return \Yii::$app->has('cmsSearch') && \Yii::$app->hasModule('cmsSearch');
    }

    private function search(): string
    {
        if (!self::hasSearch()) {
            $this->context->notice('part.search', 'Поиска на сайте нет (skeeks/cms-search): часть «search» ничего не выводит');

            return '';
        }
        $param = (string) \Yii::$app->cmsSearch->searchQueryParamName;
        // Не searchQuery: там текст уже экранирован, а вместо строки может прийти массив.
        $query = \Yii::$app->request->get($param) ?? \Yii::$app->request->post($param);
        $query = is_string($query) ? mb_substr(mb_scrub($query, 'UTF-8'), 0, 255) : '';
        $label = self::encode($this->args['label'] ?? self::word('search'));
        $this->liveSearch();

        // Класс sx-search-form — договор живого поиска: по нему он находит поле.
        return '<form'.$this->attributes('sx-search-form', ['role' => 'search']).' action="'.self::url(Url::to(['/cmsSearch/result/index'])).'" method="get">'
            .'<label class="sx-part-search__field"><span class="sx-part-search__label">'.$label.'</span>'
            .'<input class="sx-part-search__input" type="search" name="'.self::encode($param).'" value="'.self::encode($query).'" placeholder="'.$label.'" maxlength="255" autocomplete="off"></label>'
            .'<button class="sx-part-search__button" type="submit">'.self::encode(self::word('find')).'</button></form>';
    }

    /** Подсказки при вводе. Не подключились — остаётся обычная форма. */
    private function liveSearch(): void
    {
        $view = \Yii::$app->get('view', false);
        try {
            class_exists(LiveSearchAsset::class) && $view instanceof View and LiveSearchAsset::register($view);
        } catch (\Throwable $error) {
            $this->context->notice('part.search', 'Живой поиск не подключился: '.$error->getMessage());
        }
    }

    /** У каждого посетителя своя, поэтому не кешируется нигде. Имени, почты и телефона здесь нет. */
    private function login(): string
    {
        $isGuest = $this->asGuest || !\Yii::$app->has('user') || \Yii::$app->user->isGuest;
        $url = self::url($isGuest ? (string) UrlHelper::construct('/cms/auth/login') : (string) \Yii::$app->cms->afterAuthUrl);

        return '<a'.$this->attributes($isGuest ? 'sx-part-login--guest' : 'sx-part-login--user').' href="'.($url ?? '/').'" rel="nofollow">'.self::encode($this->args['label'] ?? self::word($isGuest ? 'login' : 'account')).'</a>';
    }

    /** Те же разделы и отметки, что у блока menu. Готовый HTML — общий для страниц, где открыта одна ветка. */
    private function menu(): string
    {
        $source = new MenuSource;
        $params = ['limit' => 60] + array_intersect_key($this->args, ['root' => 1]);
        // Только то, что меню выводит: иначе оно зависело бы и от полей, которых в нём нет, своих и чужих.
        $context = new SourceContext($this->context->site, $this->cache, ['item.name', 'item.url', 'item.open', 'item.active', 'item.items[].name'], $this->context->page);
        try {
            $rule = $source->cache($params, $context);
            $branch = $source->branch($params, $this->context);
            $html = $this->cache->remember(['part-menu', (int) $this->context->site->id, $branch, $params, \Yii::$app->language, $this->address], [...$rule->tags, DataTags::site(), $this->context->site->getCacheTag()],
                fn () => $this->items($source->load($params, $context)->items));
        } catch (BlockError $error) { // раздел выключили: шапка из-за этого не пропадает
            $this->context->notice('part.menu', 'Меню для телефона не выведено: '.$error->getMessage());

            return '';
        }
        if ($html === '') {
            $this->context->notice('part.menu', 'Меню для телефона не выведено: разделов в нём нет');

            return '';
        }
        $view = \Yii::$app->get('view', false);
        $view instanceof View and PartMenuAsset::register($view);
        $label = self::encode($this->args['label'] ?? self::word('menu'));

        return '<details'.$this->attributes().'><summary class="sx-part-menu__button"><span class="sx-part-menu__icon" aria-hidden="true"></span><span class="sx-part-menu__label">'.$label.'</span></summary>'
            .'<nav class="sx-part-menu__panel" aria-label="'.$label.'">'.$html.'</nav></details>';
    }

    /** @param list<array{name: string, url: ?string, active: bool, open: bool, items: list<array>}> $items */
    private function items(array $items): string
    {
        $html = '';
        foreach ($items as $item) {
            $name = self::encode((string) $item['name']);
            $url = self::url($item['url']);
            $inner = $item['items'] ? $this->items($item['items']) : '';
            $html .= '<li class="sx-part-menu__item'.($inner === '' ? '' : ' sx-part-menu__item--parent').($item['open'] ? ' sx-part-menu__item--open' : '').'">'
                .($url === null ? "<span class=\"sx-part-menu__link\">$name</span>" : "<a class=\"sx-part-menu__link\" href=\"$url\"".($item['active'] ? ' aria-current="page"' : '').">$name</a>")
                .($inner === '' ? '' : '<details class="sx-part-menu__sub"'.($item['open'] ? ' open' : '').'><summary class="sx-part-menu__toggle" aria-label="'.self::encode(self::word('inside')).$name.'"></summary>'.$inner.'</details>')
                .'</li>';
        }

        return $html === '' ? '' : "<ul class=\"sx-part-menu__list\">$html</ul>";
    }

    /** Что мешает поставить часть с такими параметрами: спрашивает проверка до публикации. */
    public static function problem(string $name, array $args, int $siteId): ?string
    {
        if ($name !== 'mobile-menu' || !isset($args['root'])) {
            return null;
        }
        try {
            Sections::find($args['root'], $siteId);
        } catch (BlockError $error) {
            return $error->getMessage();
        }

        return null;
    }
}
