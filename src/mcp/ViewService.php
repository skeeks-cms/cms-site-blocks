<?php
namespace skeeks\siteblocks\mcp;

use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\BlockHost;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\changes\Usage;
use skeeks\siteblocks\html\BlockTag;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\services\SiteFragments;
use skeeks\siteblocks\js\PageScript;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\source\ContentRecords;
use skeeks\siteblocks\source\CurrentPage;
use skeeks\siteblocks\page\MoreParts;
use skeeks\siteblocks\source\HtmlSourceInterface;
use skeeks\siteblocks\source\PagedSource;
use skeeks\siteblocks\source\SectionRecords;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\source\SourceInterface;
use skeeks\siteblocks\template\liquid\element\AreaPartTag;
use skeeks\siteblocks\template\liquid\element\BlockPartTag;
use skeeks\siteblocks\template\liquid\element\PartTag;
use skeeks\siteblocks\template\liquid\LiquidEngine;
use skeeks\siteblocks\template\liquid\SiteExtension;
use skeeks\siteblocks\template\liquid\SiteFilters;
use skeeks\siteblocks\template\Template;
use yii\base\UserException;

/** Инструменты cms_view_*: параметры, права и ответы. Правила — в ViewStore и SiteBlocks. */
final class ViewService extends Service
{
    private const PURPOSES = ['card', 'page', 'header', 'footer', 'insert', 'fragment'];

    /** Данные страницы и сайта, которые есть в любом шаблоне. */
    private const COMMON = ['page.name', 'page.url', 'page.kind', 'section.id', 'section.code', 'section.name', 'section.url', 'site.name', 'site.url', 'site.logo', 'site.footer_logo', 'site.mobile_logo', 'site.year'];

    public function sources(array $arguments): array
    {
        $this->only($arguments, ['cms_site_id']);
        $this->site($arguments);

        return ($this->hasGuide() ? ['guide' => 'Магазин целиком: порядок от чтения сайта до одной публикации и возврата — cms_view_source_get с source=guide'] : []) + ['items' => array_map(fn ($code) => ['source' => $code, 'title' => $this->blocks()->anySource($code)->title()], $this->blocks()->sourceCodes()),
            // У шапки и подвала источника нет, поэтому всё о них — здесь.
            'areas' => SiteBlocks::areAreasEnabled() ? ['message' => 'Шапка и подвал сайта — шаблоны с purpose=header и purpose=footer: одна часть item, источника нет. Меню и контакты ставятся блоками, HTML законченный. Назначаются местом: cms_view_place_set с place=header или footer.',
                'fields' => self::COMMON, 'tag' => '{% part "имя", параметр: "значение" %}', 'parts' => AreaPartTag::parts(), 'about' => array_map(fn ($part) => $part['about'], MoreParts::all()),
                'example' => ['item' => '<header class="head"><a href="{{ site.url }}">{% if site.logo %}<img src="{{ site.logo | thumb: 400, 100 }}" alt="{{ site.name }}">{% else %}{{ site.name }}{% endif %}</a><sx-block type="menu" view="КОД"></sx-block>{% part "search" %}{% part "login" %}{% part "mobile-menu" %}</header>']]
                + (($examples = Examples::areas()) ? ['examples' => $examples, 'examples_message' => 'Готовые шаблоны: cms_view_source_get с source=header и example=код — шапка, подвал и шаблоны их блоков приходят одним ответом'] : []) : null,
            ...$this->inserts(),
            'ready' => Examples::ready() + $this->readyPages(),
            'message' => 'Параметры и поля источника — cms_view_source_get. Прежде чем писать своё поведение, посмотрите ready: cms_view_source_get с source и example=код'];
    }

    /** Вставки в штатные страницы: у них тоже нет своего источника, и всё о них — здесь. */
    private function inserts(): array
    {
        $places = SiteBlocks::areInsertsEnabled() ? $this->blocks()->insertPlaces()?->insertPlaces() : null;

        return $places ? ['inserts' => ['message' => 'Своё внутри штатных страниц магазина: шаблон с purpose=insert, одна часть item, внутри бывают блоки. На страницах товара с source=product есть поля item — те же, что у карточки (cms_view_source_get, product), у выбранного варианта свои; без source — только page, section и site. Ставит cms_view_place_set: place — место, view — код, section — раздел с подразделами, when — остальные условия.',
            'places' => array_map(fn ($place) => ['title' => $place['title'], 'item' => $place['source'] ?: null, 'when' => [...$place['when'], 'from', 'until']], $places),
            'examples' => Examples::inserts(), 'examples_message' => 'Готовые: cms_view_source_get с source=insert и example=код']] : [];
    }

    public function source(array $arguments): array
    {
        $this->only($arguments, ['source', 'with', 'example', 'cms_site_id']);
        $this->site($arguments);
        $code = $this->text($arguments, 'source', true);
        if ($code === 'guide' && $this->hasGuide()) {
            return ['source' => $code, 'title' => 'Магазин через API: порядок работы', 'text' => (string) file_get_contents(dirname(__DIR__, 2).'/docs/shop-by-api.md')];
        }
        if (in_array($code, ['header', 'footer'], true) && SiteBlocks::areAreasEnabled()) {
            $example = $this->text($arguments, 'example') ?? throw new UserException('У шапки и подвала источника нет: поля, части и список образцов — в areas ответа cms_view_source_list. Здесь — только образец: example='.(implode(' или ', array_keys(Examples::areas())) ?: 'код'));

            return ['source' => $code, 'example' => Examples::area($example), 'message' => 'Сначала сохраните шаблоны из views: cms_view_draft_save с их source. Потом саму шапку и подвал: cms_view_draft_save с purpose=header или footer, без source. На сайт их ставит cms_view_place_set с place=header или footer и view=код; всё вместе удобно собрать в один набор (change_set_id). Скрипт для чисел корзины не нужен.'];
        }
        if ($code === 'insert' && $this->inserts()) {
            $example = $this->text($arguments, 'example') ?? throw new UserException('Места и условия вставок — в inserts ответа cms_view_source_list. Здесь — только образец: example='.implode(' или ', array_keys(Examples::inserts())));

            return ['source' => $code] + Examples::insert($example);
        }
        if (($example = $this->text($arguments, 'example')) !== null) {
            $this->blocks()->anySource($code);
            if (isset($this->pageExamples($code)[$example])) {
                return ['source' => $code, 'example' => Examples::page($example), 'message' => "Сохраняйте по порядку через cms_view_draft_save: fragments, потом views с их source, потом саму страницу — purpose=page и source=$code. Ставит её cms_view_place_set с place=page и source=$code — всем или одной записи (record); всё вместе удобно собрать в один набор (change_set_id) и посмотреть до публикации. Лишний блок уберите: у бренда с десятком товаров популярные повторят каталог. Новости и статьи бренда — ещё один блок: type=\"content\" с filter-<поле «Бренд магазина»>=\"current\", образец карточек — source=content, example=cards-grid."];
            }

            $isScript = $this->access()->has(ChangeSets::SCRIPT);

            [$form, $about] = $this->exampleForm($code, $example);

            return ['source' => $code, 'example' => Examples::get($code, $example, $isScript, $form), 'message' => (($how = Examples::how($example)) ? $how.$about.' Сохраняйте через cms_view_draft_save.' : 'Остальные образцы с той же карточкой — в also. Сохраняйте через cms_view_draft_save, сначала фрагменты.')
                .($isScript ? '' : ' Скрипты этому ключу сохранять нельзя (права cms.view.script нет): всё в ответе работает без них.')];
        }
        if ($this->blocks()->anySource($code) instanceof HtmlSourceInterface) {
            return ['source' => $code] + $this->blocks()->describe($code, $this->map($arguments, 'with') ?? []) + $this->near($code) + ['message' => 'Готовый HTML: шаблона (view), полей и мест у этого источника нет. Блок ставится в текст страницы, секцию, шаблон страницы записи, шапки, подвала или в обёртку (wrapper) шаблона списка. В карточке, фрагменте и внутри другой <form> он не ставится.'];
        }
        $functions = [];
        foreach (SiteFilters::SIGNATURES as $name => [$input, $output, $required, $optional]) {
            $functions[$name] = ['input' => $input, 'output' => $output === '=' ? $input : $output, 'arguments' => $required, 'optional' => $optional] + ($name === 'date' ? ['example' => '{{ item.date | date: "%d.%m.%Y" }} — 05.03.2027, "%-d %B %Y" — 5 марта 2027'] : []);
        }

        return ['source' => $code] + $this->blocks()->describe($code, $this->map($arguments, 'with') ?? [])
            + (in_array($code, ['section', 'menu'], true) ? ['fields_message' => 'Дополнительные поля (props) — тех типов разделов, какие на этом сайте уже есть. Поля другого типа — cms_tree_type_property_list: в шаблоне они работают так же, item.props.<код>.'] : []) + [
            'common' => [...self::COMMON, 'loop.index', 'loop.first', 'loop.last', 'loop.count'],
            'wrapper' => ['items' => 'элементы', 'count' => 'сколько выведено', 'total' => 'сколько подходит всего, без limit и skip; обёртка с одним числом, без items, записей не загружает'],
            'tags' => ['if', 'unless', 'case', 'for', 'tablerow', 'break', 'continue', 'assign', 'render', 'raw', 'comment'],
            'functions' => $functions,
            'example' => ['item' => '<article class="card"><a href="{{ item.url }}">{{ item.name }}</a></article>', 'wrapper' => '<div class="cards">{{ items }}</div>',
                'block' => "<sx-block type=\"$code\" view=\"КОД\"></sx-block>"],
        ] + (Examples::of($code) ? ['examples' => Examples::of($code)] : $this->near($code)) + (($wrapperParts = self::wrapperParts($code, $this->blocks()->source($code))) ? ['wrapper_parts' => ['message' => 'Готовые части ставятся в обёртку (wrapper), каждая — один раз. Скрипт у них свой, права cms.view.script не нужно. С map и choices limit — до 200.'.(isset($wrapperParts['more']) ? ' more — кнопка «Показать ещё»: порция равна limit, всего до '.SiteBlocks::MORE_ITEMS.' записей; в слайдере и с блоком в карточке не ставится. class получает место кнопки, сама кнопка — .sx-part-more__button.' : ''),
            'tag' => '{% part "имя", параметр: "значение" %}', 'parts' => $wrapperParts, 'example' => match (true) {
                $code === 'contacts' => '<div>{% part "map" %}{{ items }}</div>',
                isset($wrapperParts['map']) => '<div>{% part "choices", field: "city" %}{% part "map", point: "coords" %}<div class="cards">{{ items }}</div>{% part "more", label: "Показать ещё" %}</div>',
                default => '<div><div class="cards">{{ items }}</div>{% part "more", label: "Показать ещё" %}</div>',
            }]] : []) + ($code !== 'content' ? [] : ['page' => ['message' => 'Шаблон с purpose=page выводит всю страницу записи между шапкой и подвалом: одна часть item, поля те же и ещё item.faq. Назначается местом: cms_view_place_set.',
            'fields' => array_map(fn ($type) => $type->label().' — '.$type->title, ContentRecords::ownFields()), 'faq' => ['question', 'answer'], 'tag' => '{% part "имя", параметр: "значение" %}', 'parts' => PartTag::PARTS,
            'example' => ['item' => $this->blocks()->pageSource('content')->pageExample()]]]) + $this->ownPages($code);
    }

    /**
     * Форма для образца с окном: шаблон с формой, которой на сайте нет, не опубликуется.
     *
     * @return array{0: string|null, 1: string} код и что об этом сказать
     */
    private function exampleForm(string $source, string $example): array
    {
        if ($example !== 'form-window' || !isset(Examples::of($source)[$example])) {
            return [null, ''];
        }
        $codes = array_column($this->blocks()->anySource('form')->offers(new SourceContext($this->site(), new BlockCache(new \yii\caching\ArrayCache, 60)))['forms'] ?? [], 'code');
        if (!$codes) {
            return [null, ' Формы на сайте ещё нет: сначала создайте её с кодом callback (form2_form_create_full), иначе шаблон не опубликуется.'];
        }
        $form = in_array('callback', $codes, true) ? 'callback' : (string) $codes[0];

        return [$form, " Форма в обёртке — «{$form}»".(count($codes) > 1 ? ', другие: '.implode(', ', array_slice(array_diff($codes, [$form]), 0, 10)) : '').'.'];
    }

    /** @return array<string, array<string, string|null>> какие готовые части ставятся в обёртку шаблона этого источника */
    private static function wrapperParts(string $code, SourceInterface $source): array
    {
        return match (true) {
            $code === 'contacts' => ['map' => ['class' => null]],
            in_array($code, ['content', 'section'], true) => BlockPartTag::PARTS,
            default => $source instanceof PagedSource ? ['more' => BlockPartTag::PARTS['more']] : [],
        };
    }

    /** @return array<string, array{source: string, title: string}> готовые страницы записей магазина */
    private function readyPages(): array
    {
        $ready = [];
        foreach (array_intersect(['brand', 'collection'], $this->blocks()->sourceCodes()) as $source) {
            foreach ($this->pageExamples($source) as $code => $title) {
                $ready[$code] = ['source' => $source, 'title' => $title];
            }
        }

        return $ready;
    }

    /** Порядок работы описан для магазина: без товаров половина шагов назвала бы инструменты, которых нет. */
    private function hasGuide(): bool
    {
        return in_array('product', $this->blocks()->sourceCodes(), true);
    }

    /** Образец, который ищут здесь, а стоит он у другого источника. */
    private function near(string $code): array
    {
        $near = Examples::ready($code);

        return $near ? ['examples_near' => $near, 'examples_near_message' => 'Берутся cms_view_source_get с source и example=код'] : [];
    }

    /** Страница бренда или коллекции своим шаблоном: чего в ней больше, чем в карточке. */
    private function ownPages(string $code): array
    {
        $owner = $code === 'content' || !SiteBlocks::arePagesEnabled() ? null : $this->blocks()->pageSource($code);
        if (!$owner) {
            return [];
        }
        $context = new SourceContext($this->site(), new BlockCache(new \yii\caching\ArrayCache, 60));
        $more = array_diff_key($owner->pageType(null, $context)->fields(), $this->blocks()->source($code)->type(null, $context)->fields());

        return ['page' => ['message' => "Шаблон с purpose=page и source=$code выводит всю страницу между шапкой и подвалом: одна часть item, поля те же. Часть catalog — готовые фильтр, порядок, число, список и подгрузка («Показать ещё» у неё своя, число на странице — из настроек темы), ставится одна. Блоки на ней понимают, что открыто: product brand=\"current\", content с filter-<поле-ссылка>=\"current\", exclude=\"current\"; записей нет — блок не выводится вместе с заголовком из обёртки.".($code === 'collection' ? ' brand="current" и filter-<поле «Бренд магазина»>="current" на странице коллекции — её бренд.' : '')." Видео и карту (<iframe>) в шаблон не вставить: они стоят в полном описании записи, его выводит часть text. Назначают всем или одной записи (record): cms_view_place_set с place=page и source=$code.",
            'fields' => array_map(fn ($type) => $type->label().' — '.$type->title, $more), 'parts' => $owner->partTag()::parts(),
            'example' => ['item' => $owner->pageExample()]] + (($examples = $this->pageExamples($code)) ? ['examples' => $examples, 'examples_message' => "Готовая страница с её блоками и карточками — одним ответом: cms_view_source_get с source=$code и example=код"] : [])];
    }

    /** @return array<string, string> образцы страниц; источник без своих страниц (прежний магазин) их не предлагает */
    private function pageExamples(string $code): array
    {
        return $code !== 'content' && SiteBlocks::arePagesEnabled() && $this->blocks()->pageSource($code) ? Examples::pages($code) : [];
    }

    public function list(array $arguments): array
    {
        $this->only($arguments, ['purpose', 'source', 'q', 'limit', 'offset', 'cms_site_id']);
        $query = CmsSiteView::find()->andWhere(['cms_site_id' => (int) $this->site($arguments)->id])->andWhere(['!=', 'purpose', 'shared'])
            ->andFilterWhere(['purpose' => $this->text($arguments, 'purpose'), 'source' => $this->text($arguments, 'source')]);
        if ($q = $this->text($arguments, 'q')) {
            $query->andWhere(['or', ['like', 'code', $q], ['like', 'name', $q]]);
        }
        [$limit, $offset] = $this->page($arguments);
        $total = (int) (clone $query)->count();

        return ['items' => array_map(fn ($view) => $this->viewData($view), $query->with('currentVersion')->orderBy(['code' => SORT_ASC])->limit($limit)->offset($offset)->all()), 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function get(array $arguments): array
    {
        $this->only($arguments, ['code', 'version', 'parts', 'cms_site_id']);
        $view = $this->view($arguments);
        $version = $this->versionOf($view, $this->number($arguments, 'version'));
        $only = $arguments['parts'] ?? null;
        if ($only !== null && (!is_array($only) || array_diff($only, array_keys(CmsSiteViewVersion::PARTS)))) {
            throw new UserException('parts — список из: '.implode(', ', array_keys(CmsSiteViewVersion::PARTS)));
        }
        $texts = $omitted = [];
        $size = 0;
        foreach ($version->parts() as $part => $text) {
            if ($only !== null && !in_array($part, $only, true)) {
                continue;
            }
            // Одна часть помещается всегда: её предел вдвое меньше.
            if ($size + strlen($text) > self::MAX_TEXT) {
                $omitted[] = $part;
                continue;
            }
            $size += strlen($text);
            $texts[$part] = $text;
        }

        return $this->viewData($view) + ['version' => (int) $version->version, 'parts' => $texts] + ($view->purpose === 'fragment' ? ['params' => (object) $version->fragmentParams()] : [])
            + ($omitted ? ['omitted_parts' => $omitted, 'message' => 'Не поместилось в ответ: запросите отдельно через parts'] : []);
    }

    public function versions(array $arguments): array
    {
        $this->only($arguments, ['code', 'limit', 'offset', 'cms_site_id']);
        $view = $this->view($arguments);
        [$limit, $offset] = $this->page($arguments, 20);
        $query = CmsSiteViewVersion::find()->select(['id', 'version', 'created_at', 'created_by', 'note'])->andWhere(['cms_site_view_id' => $view->id]);

        return ['code' => $view->code, 'published_version' => (int) $view->currentVersion?->version, 'total' => (int) (clone $query)->count(), 'limit' => $limit, 'offset' => $offset,
            'items' => array_map(fn ($version) => ['version' => (int) $version->version, 'is_published' => (int) $version->id === (int) $view->current_version_id, 'created_at' => (int) $version->created_at, 'created_by' => self::person($version->created_by), 'note' => (string) $version->note],
                $query->orderBy(['version' => SORT_DESC])->limit($limit)->offset($offset)->all())];
    }

    public function draftSave(array $arguments): array
    {
        $this->only($arguments, ['code', 'name', 'purpose', 'source', 'parts', 'params', 'note', 'version', 'latest_version', 'with', 'change_set_id', 'cms_site_id']);
        $this->assertUser();
        $this->site($arguments);
        $store = $this->blocks()->views();
        $code = $this->text($arguments, 'code', true);
        $parts = $this->map($arguments, 'parts') ?? [];
        $params = $this->map($arguments, 'params');
        $setId = $this->number($arguments, 'change_set_id');
        $repeated = $created = false;
        $save = function () use ($store, $code, $parts, $params, $arguments, &$repeated, &$created): array {
            // Первым действием: прочитанное до замка — снимок базы, в котором чужой новой редакции ещё нет.
            $store->lock();
            $view = $store->find($code);
            $purpose = $this->purpose($arguments, $view);
            if (!$view) {
                if ($this->number($arguments, 'version')) {
                    throw self::viewUnknown($code);
                }
                $view = $store->create($code, $this->text($arguments, 'name') ?? $code, match (true) {
                    $purpose === 'fragment' => '',
                    $purpose === 'insert' => (string) $this->text($arguments, 'source'),
                    $purpose === 'page' => $this->text($arguments, 'source') ?? 'content',
                    default => (string) $this->text($arguments, 'source', !isset(PlaceStore::AREAS[$purpose])),
                }, $purpose);
                $created = true;
            } elseif (($source = $this->text($arguments, 'source')) !== null && $source !== $view->source) {
                throw new BlockError('view.source', "Шаблон «{$code}» уже есть, его источник — {$view->source}. Для другого источника нужен шаблон с другим кодом");
            }
            if (!$parts && $params === null) {
                throw new UserException('Нужны parts: {"item": "…", "wrapper": "…", "empty": "…", "css": "…"}');
            }
            [$version, $repeated] = $store->draft($view, $parts, mb_substr((string) $this->text($arguments, 'note'), 0, 500), $params, $this->number($arguments, 'version') ?: null, $this->number($arguments, 'latest_version'), $this->scriptGuard());

            return [$view, $version];
        };
        $set = null;
        if ($setId !== null) {
            $view = $version = null;
            $set = $this->sets()->putView($setId, function () use ($save, &$view, &$version) {
                return [$view, $version] = $save();
            })['set'];
        } else {
            [$view, $version] = CmsSiteView::getDb()->transaction($save);
        }
        $views = $this->draftsOf($set)->views();
        $issues = $views->check($view, $version, $this->map($arguments, 'with') ?? []);
        $advice = $views->advice($view, $version);

        return ['state' => 'draft', 'already_saved' => $repeated, 'created' => $created, 'code' => $view->code, 'purpose' => $view->purpose, 'version' => (int) $version->version,
            'published_version' => (int) $view->currentVersion?->version, 'valid' => !$issues, 'issues' => self::issues($issues)] + ($advice ? ['advice' => self::issues($advice)] : []) + ($set ? ['change_set' => ChangeSetService::brief($set)] : [])
            + ['message' => ($issues ? 'Черновик сохранён, но опубликовать его нельзя, пока есть ошибки (issues). ' : 'Черновик сохранён, сайт не изменился. ')
                .($set ? 'Опубликуется вместе с набором: cms_change_set_publish.' : 'Посмотреть — cms_view_preview, опубликовать — cms_view_publish с version='.$version->version.' и current_version='.(int) $view->currentVersion?->version.'.')];
    }

    public function validate(array $arguments): array
    {
        $this->only($arguments, ['code', 'version', 'purpose', 'source', 'parts', 'params', 'with', 'change_set_id', 'cms_site_id']);
        $this->site($arguments);
        $blocks = $this->draftsOf($this->set($arguments));
        $with = $this->map($arguments, 'with') ?? [];
        $parts = $this->map($arguments, 'parts');
        if ($parts === null) {
            $view = $this->view($arguments);
            $version = $this->shownVersion($blocks, $view, $this->number($arguments, 'version'));
            $issues = $blocks->views()->check($view, $version, $with);
            $advice = $blocks->views()->advice($view, $version);

            return ['valid' => !$issues, 'code' => $view->code, 'version' => (int) $version->version, 'issues' => self::issues($issues)] + ($advice ? ['advice' => self::issues($advice)] : [])
                // Что увидят посетители, если эту редакцию поставить на сайт.
                + ($issues || $version->id == $view->current_version_id ? [] : $this->effect($this->blocks(), $blocks->withDrafts([(int) $view->id => (int) $version->id] + $blocks->drafts)));
        }
        if ($unknown = array_diff_key($parts, CmsSiteViewVersion::PARTS)) {
            throw new BlockError('view.part', 'Нет такой части шаблона: '.implode(', ', array_keys($unknown)).'. Есть: '.implode(', ', array_keys(CmsSiteViewVersion::PARTS)));
        }
        $purpose = $this->purpose($arguments, null);
        $area = isset(PlaceStore::AREAS[$purpose]);
        if ($purpose === 'insert') {
            $this->map($arguments, 'params') and throw new BlockError('view.part', 'Параметры бывают только у фрагмента');
            array_filter([$parts['wrapper'] ?? '', $parts['empty'] ?? '']) and throw new BlockError('view.part', 'У вставки один текст — item, обёртки и пустого списка нет');
            $issues = $blocks->checkInsert((string) $this->text($arguments, 'source'), $parts);
            $advice = $blocks->blockAdvice($parts);

            return ['valid' => !$issues, 'issues' => self::issues($issues)] + ($advice ? ['advice' => self::issues($advice)] : []);
        }
        if ($purpose === 'page' || $area) {
            $this->map($arguments, 'params') and throw new BlockError('view.part', 'Параметры бывают только у фрагмента');
            if (array_filter([$parts['wrapper'] ?? '', $parts['empty'] ?? ''])) {
                throw new BlockError('view.part', ($area ? 'У шапки и подвала' : 'У страницы записи').' один текст — item, обёртки и пустого списка нет');
            }
            $area && $this->text($arguments, 'source') !== null and throw new BlockError('view.source', 'У шапки и подвала нет источника данных: меню и контакты ставятся блоками');
            $source = $this->text($arguments, 'source') ?? 'content';
            $issues = $area ? $blocks->checkArea($purpose, $parts) : $blocks->checkPage($parts, [isset($with['content']) ? $blocks->views()->places()->contentId($with['content']) : null], of: $source);
            $advice = [...($area ? $blocks->areaAdvice($purpose, $parts) : $blocks->pageAdvice($parts, $source)), ...$blocks->blockAdvice($parts)];

            return ['valid' => !$issues, 'issues' => self::issues($issues)] + ($advice ? ['advice' => self::issues($advice)] : []);
        }
        $issues = $purpose === 'fragment'
            ? $blocks->checkFragment($this->text($arguments, 'code') ?? 'fragment', $parts, $this->map($arguments, 'params') ?? [])
            : $blocks->checkParts($this->text($arguments, 'source', true), $parts, $with);
        $advice = $purpose === 'fragment' ? [] : $blocks->blockAdvice($parts);

        return ['valid' => !$issues, 'issues' => self::issues($issues)] + ($advice ? ['advice' => self::issues($advice)] : []);
    }

    public function preview(array $arguments): array
    {
        $this->only($arguments, ['code', 'version', 'with', 'page', 'values', 'at', 'change_set_id', 'cms_site_id']);
        $site = $this->site($arguments);
        $view = $this->view($arguments);
        $set = $this->set($arguments);
        $version = $this->shownVersion($this->draftsOf($set), $view, $this->number($arguments, 'version'));
        $base = $this->draftsOf($set);
        $blocks = $base->withDrafts([(int) $view->id => (int) $version->id] + $base->drafts);
        $at = $this->text($arguments, 'at');
        $blocks->at = $at === null ? null : \skeeks\siteblocks\Period::moment('at', $at);
        $page = $arguments['page'] ?? null;
        $record = null;
        if ($page !== null) {
            if (!is_array($page)) {
                throw new UserException('page — {"object": "cms_tree", "id": 12}');
            }
            $record = $this->openPage($site, (string) ($page['object'] ?? ''), (int) ($page['id'] ?? 0));
            $source = substr((string) $page['object'], 5);
            $blocks->opened = $record instanceof CmsTree || $record instanceof CmsContentElement ? CurrentPage::of($record) : CurrentPage::owned($source, $blocks->pageSource($source), $record);
        }
        $data = ['state' => 'draft', 'code' => $view->code, 'version' => (int) $version->version];
        if ($view->purpose === 'fragment') {
            return $data + $this->fragment($blocks, $site, $view, $version, $arguments['values'] ?? []);
        }
        if ($view->purpose === 'page') {
            return $data + $this->recordPreview($blocks, $view, $version, $record, $this->map($arguments, 'with') ?? []);
        }
        if (isset(PlaceStore::AREAS[$view->purpose])) {
            return $data + $this->areaPreview($blocks, $view, $version);
        }
        if ($view->purpose === 'insert') {
            return $data + $this->insertPreview($blocks, $view, $version, $record);
        }
        $with = array_diff_key($this->map($arguments, 'with') ?? [], ['type' => 1, 'view' => 1]);
        $result = self::asGuest(fn () => $blocks->render(new BlockTag(['type' => $view->source, 'view' => $view->code] + $with, '', "<sx-block type=\"{$view->source}\" view=\"{$view->code}\">")));
        $about = ['ok' => 'Блок показан', 'empty' => 'Показывать нечего: по этим параметрам нет записей. На странице блок пустой', 'off' => 'Сейчас вне срока from — until: на странице блока нет', 'error' => 'Блок не показан: посетитель увидел бы запасной текст'];

        return $data + ['status' => $result->status, 'reason' => $result->code, 'cache' => $result->live === '' ? 'Просмотр считается заново, на сайте готовый блок хранится' : "Не хранится: {$result->live}", 'message' => $about[$result->status].($result->message === '' ? '' : '. '.$result->message),
            'issues' => self::issues($blocks->views()->check($view, $version, array_diff_key($with, ['from' => 1, 'until' => 1]))), 'notices' => array_map(fn ($notice) => ['code' => $notice[0], 'message' => $notice[1]], $result->notices), 'html' => self::slice($result->html, 0), 'css' => self::slice($blocks->takeCss(), 0),
            'js' => self::slice(PageScript::compose($blocks->views()->scripts([$view->code])), 0)];
    }

    /** Просмотр показывает то, что увидит гость: ключ принадлежит сотруднику, а у него своя цена, скидка и корзина. */
    private static function asGuest(callable $show): mixed
    {
        $user = \Yii::$app->user;
        $identity = $user->getIdentity(false);
        $user->setIdentity(null);
        try {
            return $show();
        } finally {
            $user->setIdentity($identity);
        }
    }

    /** Видна ли страница, решают правила источников. Есть ли закрытая, из ответа не узнать. */
    private function openPage(\skeeks\cms\models\CmsSite $site, string $object, int $id): \yii\db\ActiveRecord
    {
        if (str_starts_with($object, 'shop_') && ($source = $this->blocks()->pageSource(substr($object, 5)))) {
            $record = $source->recordById($id);

            return $record && $record->is_active ? $record : throw new UserException("$object #$id: такой записи нет, или она выключена");
        }
        $context = new SourceContext($site, new BlockCache(new \yii\caching\ArrayCache, 60));
        $query = match ($object) {
            'cms_tree' => SectionRecords::visible($context),
            'cms_content_element' => ContentRecords::visible(CmsContentElement::find(), $context, null),
            default => throw new UserException('object: cms_tree, cms_content_element, shop_brand, shop_collection'),
        };

        return $query->andWhere([($object === 'cms_tree' ? CmsTree::tableName() : CmsContentElement::tableName()).'.id' => $id])->one()
            ?? throw new UserException("$object #$id: открытой посетителю страницы с таким номером на этом сайте нет");
    }

    /** Страница записи целиком, без шапки и подвала. */
    private function recordPreview(SiteBlocks $blocks, CmsSiteView $view, CmsSiteViewVersion $version, ?\yii\db\ActiveRecord $record, array $with): array
    {
        $object = $view->source === 'content' ? 'cms_content_element' : "shop_{$view->source}";
        $owner = $blocks->pageSource($view->source) ?? throw new UserException(PlaceStore::noPages($view->source));
        if (!$record || !$record instanceof ($owner->pageQuery(null, new SourceContext($this->site(), new BlockCache(new \yii\caching\ArrayCache, 60)))->modelClass)) {
            throw new UserException("Странице нужна запись: page — {\"object\": \"$object\", \"id\": 90}");
        }
        $places = $blocks->views()->places();
        if ($view->source === 'content') {
            if (isset($with['content']) && $places->contentId($with['content']) !== (int) $record->content_id) {
                throw new UserException('Запись другого вида содержимого, чем with.content');
            }
            $places->assertKind($places->pageKey((string) $record->content_id), $view);
        }
        $crumbs = \Yii::$app->breadcrumbs->parts;
        try {
            $html = self::asGuest(fn () => $blocks->ownPage($view->source, $record, ['id' => (int) $view->id, 'code' => $view->code, 'source' => $view->source, 'purpose' => $view->purpose, 'version' => (int) $version->id, 'active' => true]));
        } finally {
            \Yii::$app->breadcrumbs->parts = $crumbs;
        }
        $result = $blocks->recordPageResult();

        return ['record' => ['id' => (int) $record->id, 'name' => (string) $record->name, 'url' => (string) $record->getUrl(true)], 'status' => $result->status, 'reason' => $result->code,
            'message' => $html === null ? 'На сайте у этой записи осталась бы штатная страница. '.$result->message : 'Страница показана, без шапки и подвала. Целиком — ссылкой набора: cms_change_set_preview',
            'issues' => self::issues($blocks->views()->check($view, $version, $view->source === 'content' ? ['content' => (string) $record->content_id] : [])), 'notices' => array_map(fn ($notice) => ['code' => $notice[0], 'message' => $notice[1]], $result->notices),
            'html' => self::slice((string) $html, 0), 'css' => self::slice($blocks->takeCss(), 0), 'js' => self::slice(PageScript::compose($blocks->views()->scripts([$view->code])), 0)];
    }

    /** Шапка или подвал на названной странице; страница не названа — будто у неё нет раздела (поиск, вход). Посетитель — гость. */
    private function areaPreview(SiteBlocks $blocks, CmsSiteView $view, CmsSiteViewVersion $version): array
    {
        $blocks->views()->places()->assertKind($blocks->views()->places()->areaKey($view->purpose), $view);
        $result = self::asGuest(fn () => $blocks->areaPreview($view->purpose, ['id' => (int) $view->id, 'code' => $view->code, 'source' => $view->source, 'purpose' => $view->purpose, 'version' => (int) $version->id, 'active' => true]));
        $page = $blocks->opened?->page();

        return ['page' => $page && $page['url'] !== null ? $page : null, 'status' => $result->status, 'reason' => $result->code,
            'message' => $result->status === 'ok' ? 'Показано так, как видит гость. Вместе со страницей — ссылкой набора: cms_change_set_preview' : 'На сайте осталось бы то, что выводит тема. '.$result->message,
            'issues' => self::issues($blocks->views()->check($view, $version)), 'notices' => array_map(fn ($notice) => ['code' => $notice[0], 'message' => $notice[1]], $result->notices),
            'html' => self::slice($result->html, 0), 'css' => self::slice($blocks->takeCss(), 0), 'js' => self::slice(PageScript::compose($blocks->views()->scripts([$view->code])), 0)];
    }

    /** Вставка сама по себе, без страницы вокруг и без условий: их решает место. */
    private function insertPreview(SiteBlocks $blocks, CmsSiteView $view, CmsSiteViewVersion $version, ?\yii\db\ActiveRecord $record): array
    {
        $record = $view->source !== '' && $record instanceof CmsContentElement ? $blocks->insertPlaces()?->insertRecord($view->source, (int) $record->id) : null;
        if ($view->source !== '' && !$record) {
            throw new UserException('Вставке с полями товара нужна его страница: page — {"object": "cms_content_element", "id": 90}');
        }
        $result = self::asGuest(fn () => $blocks->insertPreview(['id' => (int) $view->id, 'code' => $view->code, 'source' => $view->source, 'purpose' => $view->purpose, 'version' => (int) $version->id, 'active' => true], $record));

        return ['status' => $result->status, 'reason' => $result->code,
            'message' => ['ok' => 'Показано так, как видит гость. На странице — ссылкой набора: cms_change_set_preview', 'empty' => 'Шаблон здесь ничего не вывел: на странице вставки нет'][$result->status] ?? 'На странице на этом месте пусто. '.$result->message,
            'issues' => self::issues($blocks->views()->check($view, $version)), 'notices' => array_map(fn ($notice) => ['code' => $notice[0], 'message' => $notice[1]], $result->notices),
            'html' => self::slice($result->html, 0), 'css' => self::slice($blocks->takeCss(), 0), 'js' => self::slice(PageScript::compose($blocks->views()->scripts([$view->code])), 0)];
    }

    /** Фрагмент сам по себе: значения передают прямо, записи и картинки ему даёт шаблон. */
    private function fragment(SiteBlocks $blocks, \skeeks\cms\models\CmsSite $site, CmsSiteView $view, CmsSiteViewVersion $version, mixed $values): array
    {
        $context = new SourceContext($site, new BlockCache(new \yii\caching\ArrayCache, 60));
        $types = SiteFragments::types($version->fragmentParams(), $blocks, $context);
        if (!is_array($values)) {
            throw new UserException('values — {"имя параметра": значение}');
        }
        $data = [];
        foreach ($values as $name => $value) {
            $type = $types[$name] ?? throw new BlockError('fragment.param', "У фрагмента нет параметра «{$name}», есть: ".implode(', ', array_keys($types)));
            if (!is_scalar($value) || !($type->isScalar() || $type->kind === 'html')) {
                throw new BlockError('fragment.param', "Параметр «{$name}»: в предпросмотре фрагмента передаются только строки, числа и да/нет. Фрагмент с записью или картинкой смотрите в шаблоне, который его вставляет");
            }
            $data[$name] = $type->kind === 'html' ? $context->html((string) $value) : $value;
        }
        $fragments = new SiteFragments($blocks, $blocks->views()->fragments(), $context);
        $fragments->preload((string) $version->item_html);
        $result = (new LiquidEngine($fragments, $blocks->limits, array_values($blocks->elements())))->render(new Template($view->code, (string) $version->item_html, $types), $data, new BlockHost($context));

        return ['status' => $result->ok() ? 'ok' : 'error', 'reason' => (string) $result->error?->code, 'message' => $result->ok() ? 'Фрагмент показан' : (string) $result->error,
            'notices' => array_map(fn ($issue) => ['code' => $issue->code, 'message' => $issue->message], $result->notices), 'html' => self::slice($result->html, 0), 'css' => self::slice((string) $version->css, 0)];
    }

    public function publish(array $arguments): array
    {
        $this->only($arguments, ['code', 'version', 'current_version', 'with', 'cms_site_id']);
        $this->assertUser();
        $view = $this->view($arguments);
        $was = (int) $view->currentVersion?->version;
        $version = $this->blocks()->views()->version($view, $this->number($arguments, 'version', true));
        // Состояние до: редакция, которая на сайте сейчас.
        $before = $this->blocks()->withDrafts([(int) $view->id => (int) $view->current_version_id]);
        $changed = $this->blocks()->views()->publish($view, $version, $this->map($arguments, 'with') ?? [], $this->number($arguments, 'current_version', true), $this->scriptGuard());

        return ['state' => 'published', 'changed' => $changed, 'code' => $view->code, 'version' => (int) $version->version, 'previous_version' => $changed ? $was : null] + ($changed ? $this->effect($before, $this->blocks()->withDrafts([])) : []) + [
            'message' => $changed ? 'На сайте редакция '.$version->version.'.'.($was ? " Вернуть прежнюю — cms_view_publish с version=$was и current_version={$version->version}." : '') : 'Эта редакция уже на сайте, ничего не изменилось.'];
    }

    public function usage(array $arguments): array
    {
        $this->only($arguments, ['code', 'limit', 'offset', 'cms_site_id']);
        $view = $this->view($arguments);
        $usage = new Usage($this->blocks(), (int) $this->site()->id);
        ['templates' => $templates, 'cards' => $cards] = $usage->templates($view);
        [$limit, $offset] = $this->page($arguments);
        // Название страницы — уже её содержание: без права читать разделы, записи или темы её нет в списке.
        $rights = ['cms_tree' => 'cms.tree.read', 'cms_site_section' => 'cms.tree.read', 'cms_content_element' => 'cms.content.read', 'cms_theme' => 'cms.theme.read'];
        $texts = $usage->texts($cards);
        $seen = array_values(array_filter($texts, fn ($text) => $this->access()->has($rights[$text['object']])));

        return ['code' => $view->code, 'templates' => array_values(array_map(fn ($user) => ['code' => $user->code, 'name' => $user->name, 'purpose' => $user->purpose], $templates)),
            'places' => array_map(fn ($place) => ['id' => (int) $place->id, 'title' => PlaceStore::title($place), 'place' => $place->place, 'scope' => $place->scope_type, 'scope_id' => (int) $place->scope_id], $usage->places($cards)),
            'pages' => array_slice($seen, $offset, $limit), 'pages_total' => count($seen), 'limit' => $limit, 'offset' => $offset]
            + (count($seen) < count($texts) ? ['hidden_pages' => count($texts) - count($seen), 'message' => 'Часть страниц не показана: нет права их читать'] : []);
    }

    private function purpose(array $arguments, ?CmsSiteView $view): string
    {
        $purpose = $this->text($arguments, 'purpose') ?? $view?->purpose ?? 'card';
        if (!in_array($purpose, self::PURPOSES, true)) {
            throw new BlockError('view.purpose', 'purpose: card — вид элемента списка, page — страница записи, header — шапка сайта, footer — подвал, insert — вставка в штатную страницу магазина, fragment — повторяемый кусок');
        }
        if ($view && $view->purpose !== $purpose) {
            throw new BlockError('view.purpose', "«{$view->code}» уже есть, его назначение — {$view->purpose}, оно не меняется");
        }

        return $purpose;
    }

    private function view(array $arguments): CmsSiteView
    {
        $this->site($arguments);
        $code = $this->text($arguments, 'code', true);

        $view = $this->blocks()->views()->find($code);

        // У общих CSS и JS свои инструменты: cms_site_asset_get и cms_site_asset_save.
        return $view && $view->purpose !== 'shared' ? $view : throw self::viewUnknown($code);
    }

    private function versionOf(CmsSiteView $view, ?int $number): CmsSiteViewVersion
    {
        if ($number) {
            return $this->blocks()->views()->version($view, $number);
        }

        return $view->currentVersion ?? $view->getVersions()->limit(1)->one() ?? throw new BlockError('view.version', "У шаблона «{$view->code}» ещё нет редакций");
    }

    /** Без номера: редакция из набора, иначе опубликованная, иначе последняя. */
    private function shownVersion(SiteBlocks $blocks, CmsSiteView $view, ?int $number): CmsSiteViewVersion
    {
        $draft = $number ? null : $blocks->drafts[(int) $view->id] ?? null;

        return $draft ? CmsSiteViewVersion::findOne($draft) : $this->versionOf($view, $number);
    }

    private function set(array $arguments): ?\skeeks\siteblocks\models\CmsSiteChangeSet
    {
        $id = $this->number($arguments, 'change_set_id');

        return $id === null ? null : $this->sets()->find($id);
    }

    private function draftsOf(?\skeeks\siteblocks\models\CmsSiteChangeSet $set): SiteBlocks
    {
        return $set ? $this->sets()->after($set) : $this->blocks();
    }

    private function viewData(CmsSiteView $view): array
    {
        return ['code' => $view->code, 'name' => $view->name, 'purpose' => $view->purpose, 'source' => $view->source === '' ? null : $view->source, 'is_active' => (bool) $view->is_active,
            'published_version' => (int) $view->currentVersion?->version, 'latest_version' => (int) $view->getVersions()->max('version'), 'updated_at' => (int) $view->updated_at, 'updated_by' => self::person($view->updated_by)];
    }
}
