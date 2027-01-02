<?php
namespace skeeks\siteblocks;

use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\cache\SignedList;
use skeeks\siteblocks\cache\Snapshot;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\css\CssCheck;
use skeeks\siteblocks\css\Stylesheets;
use skeeks\siteblocks\html\AuthorHtml;
use skeeks\siteblocks\html\BlockTag;
use skeeks\siteblocks\html\HtmlLexer;
use skeeks\siteblocks\html\Markup;
use skeeks\siteblocks\html\OpenForm;
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\html\TemplateBlocks;
use skeeks\siteblocks\html\VisibleText;
use skeeks\siteblocks\js\JsCheck;
use skeeks\siteblocks\js\PageMark;
use skeeks\siteblocks\js\PageScript;
use skeeks\siteblocks\js\RegisterFile;
use skeeks\siteblocks\js\ScriptOutput;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\more\MoreKey;
use skeeks\siteblocks\more\Portion;
use skeeks\siteblocks\page\AreaAdvice;
use skeeks\siteblocks\page\AreaCache;
use skeeks\siteblocks\page\AreaPart;
use skeeks\siteblocks\page\AreaTrace;
use skeeks\siteblocks\page\ClosedText;
use skeeks\siteblocks\page\ListParts;
use skeeks\siteblocks\page\OpenedPage;
use skeeks\siteblocks\page\PageHost;
use skeeks\siteblocks\page\PartHtml;
use skeeks\siteblocks\page\PagePart;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\SectionSplit;
use skeeks\siteblocks\section\SectionStore;
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\services\SiteFragments;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\source\CacheRule;
use skeeks\siteblocks\source\CheckedParams;
use skeeks\siteblocks\source\ContactsSource;
use skeeks\siteblocks\source\ContentRecords;
use skeeks\siteblocks\source\ContentSource;
use skeeks\siteblocks\source\CountedSource;
use skeeks\siteblocks\source\CurrentPage;
use skeeks\siteblocks\source\ElementSource;
use skeeks\siteblocks\source\HtmlSourceInterface;
use skeeks\siteblocks\source\InsertPlaces;
use skeeks\siteblocks\source\InsertSource;
use skeeks\siteblocks\source\ItemList;
use skeeks\siteblocks\source\LinkLimits;
use skeeks\siteblocks\source\MenuSource;
use skeeks\siteblocks\source\MoreLinks;
use skeeks\siteblocks\source\PagedSource;
use skeeks\siteblocks\source\PageParams;
use skeeks\siteblocks\source\PageSource;
use skeeks\siteblocks\source\Param;
use skeeks\siteblocks\source\RecordSource;
use skeeks\siteblocks\source\SectionSource;
use skeeks\siteblocks\source\SignedSource;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\source\SourceInterface;
use skeeks\siteblocks\template\Budget;
use skeeks\siteblocks\template\CheckResult;
use skeeks\siteblocks\template\Issue;
use skeeks\siteblocks\template\Limits;
use skeeks\siteblocks\template\liquid\element\AreaPartTag;
use skeeks\siteblocks\template\liquid\element\BlockPartTag;
use skeeks\siteblocks\template\liquid\element\ElementTag;
use skeeks\siteblocks\template\liquid\element\PartTag;
use skeeks\siteblocks\template\liquid\HtmlSamples;
use skeeks\siteblocks\template\liquid\LiquidEngine;
use skeeks\siteblocks\template\RenderResult;
use skeeks\siteblocks\template\Template;
use skeeks\siteblocks\template\TemplateEngine;
use skeeks\siteblocks\template\TemplateError;
use skeeks\siteblocks\template\Type;
use skeeks\siteblocks\theme\Palette;
use skeeks\siteblocks\theme\SharedAssets;
use skeeks\siteblocks\theme\SiteLogos;
use yii\base\Component;
use yii\caching\ArrayCache;
use yii\caching\CacheInterface;
use yii\db\ActiveRecord;
use yii\helpers\Url;
use yii\web\View;

/**
 * Живые данные в тексте страницы: <sx-block type="content" content="news" view="post-card"></sx-block>.
 *
 * Работает только с доверенным HTML, который ядро отдаёт в Skeeks::trustedHtml(). Страница из-за блока не падает:
 * при любой ошибке посетитель видит запасной текст, причина — в журнале и в results().
 */
class SiteBlocks extends Component
{
    public const LOG = 'skeeks\siteblocks';

    /** @var array<string, string|array> код => класс источника; дополняет params['siteBlocks']['sources'] */
    public $sources = [];
    /** Блоков на страницу вместе с вложенными. */
    public int $maxBlocks = 50;
    /** Блок в шаблоне блока — второй уровень. */
    public int $maxDepth = 2;
    /** Секунд. Правки видны сразу: срок — запас для изменений мимо моделей (счётчик просмотров, запросы к базе, правка из консоли). */
    public int $cacheDuration = 600;
    /** Секунд. Сколько живёт состав списка у источника с подписью (SignedSource): новая запись, которую добавили мимо моделей, появится не позже. */
    public int $listDuration = 300;
    /** Сколько помнится ошибка шаблона: блок, который упёрся в предел, не должен тратить этот предел на каждой странице. */
    public int $errorDuration = 60;
    /** @var Limits|array пределы одного блока */
    public $limits = [];
    /** @var Limits|array общий расход страницы */
    public $pageLimits = ['steps' => 200000, 'outputBytes' => 4194304, 'seconds' => 3.0];

    /** @var Limits|array расход списков каталога одной страницы: у блоков её текста он не отнимает */
    public $listLimits = ['steps' => 200000, 'outputBytes' => 4194304, 'seconds' => 3.0];

    /** @var Limits|array расход шапки и отдельно подвала, вместе с их блоками: длинная страница не должна оставить сайт без шапки */
    public $areaLimits = ['steps' => 100000, 'outputBytes' => 1048576, 'seconds' => 1.5];
    /** @var Limits|array расход всех вставок одной страницы: длинный текст их не отменит, и они его тоже */
    public $insertLimits = ['steps' => 100000, 'outputBytes' => 1048576, 'seconds' => 1.5];
    /** Блоков в шапке, отдельно в подвале и в одной вставке. */
    public int $maxAreaBlocks = 20;

    /** Почему в просмотре черновика ничего не отправляется: params['siteBlocks']['preview']. */
    public const PREVIEW = 'Это просмотр черновика: форма здесь не отправляется.';

    private const MIN_ITEMS = 'min-items';
    private const NESTED = 'Форма внутри другой <form>: вложенную браузер выбросит, а её поля уйдут с внешней. Поставьте блок рядом';
    private const OWN_FAQ = 'siteBlocks.ownFaq';
    /** Поля заголовка и описания страницы: блок в них даёт только текст. */
    public const META = ['meta_title', 'meta_description'];
    /** Сколько блоков можно в одном таком поле и длиннее какого результата поисковик всё равно не покажет. */
    public const META_BLOCKS = 3;
    public const META_LENGTH = 500;
    /** Сколько записей откроет «Показать ещё» в одном блоке вместе с первыми: дальше — дело страницы раздела. */
    public const MORE_ITEMS = 600;
    /** Сколько номеров показанных записей принимается: среди них бывают и те, что из списка уже ушли. */
    public const MORE_SHOWN = 1200;
    /** С этого размера проверку готовой страницы записи дешевле помнить, чем повторять. */
    private const LONG_PAGE = 65536;
    /** Источники, чей вывод можно хранить вместе с шапкой: от чего он зависит, известно целиком. Блок любого другого остаётся в ней местом. */
    private const IN_AREA = [ContentSource::class, SectionSource::class, ContactsSource::class, MenuSource::class];

    /** Связанных записей в одном множественном поле, в блоке и на странице. */
    public int $maxLinksInField = 20;
    public int $maxLinks = 500;
    public int $maxPageLinks = 2000;
    /** Файлы стилей шаблонов. Папку пишет сайт, поэтому на общей установке у каждого она своя. */
    public string $cssPath = '@webroot/uploads/site-blocks';
    public string $cssUrl = '@web/uploads/site-blocks';

    /**
     * Черновики вместо опубликованного: номер шаблона => номер редакции, 0 — будто не опубликован. Такой показ ничего не берёт из
     * общего кеша, ничего в него не кладёт и не пишет файлов: withDrafts().
     *
     * @var array<int, int>
     */
    public array $drafts = [];
    /** @var array<int, int> черновики мест этого показа: место => запись его истории, 0 — места нет */
    public array $placeDrafts = [];
    /** Показ без общего кеша и без файлов стилей: предпросмотр. */
    public bool $isolated = false;
    /** Предпросмотр в песочнице: скрипты кладутся текстом в страницу, а не файлом. */
    public bool $sandbox = false;
    /** @var int|null на какой момент смотреть сроки from — until; null — сейчас */
    public ?int $at = null;

    /** Куда кнопка «Показать ещё» идёт из просмотра черновика: тот же адрес, подписанный набором. null — обычный адрес. */
    public ?string $moreUrl = null;

    /** Какая страница открыта, если это не та, что в запросе: предпросмотр блока. */
    public ?CurrentPage $opened = null;

    /** Секции страницы: сколько их бывает, сколько HTML в одной и во всех вместе. */
    public int $maxSections = 80;
    public int $sectionBytes = 524288;
    public int $pageBytes = 2097152;
    /** Секунд на показ секций одной страницы: дальше блоки не загружают данные, а показывают запасной текст. */
    public float $sectionsSeconds = 5.0;
    /** @var array<int, int> черновики секций этого показа: секция => редакция, 0 — секции на сайте нет */
    public array $sectionDrafts = [];
    /** @var array<int, list<int>> раздел => порядок секций из черновика */
    public array $orderDrafts = [];

    private ?CacheInterface $store = null;
    private Budget $page;
    private LinkLimits $pageLinks;
    /** Расход списков, которые собрала тема. */
    private ?Budget $lists = null;
    /** @var array<int, bool> сайт => есть ли у него вставки: за показ страницы спрашивают не раз */
    private array $insertSites = [];
    /** @var array<string, list<string>> источник => поля записи, которые называет хоть одна вставка страницы */
    private array $insertUses = [];
    /** Расход вставок этой страницы. */
    private ?Budget $insertBudget = null;
    /** @var list<array>|null вставки сайта, прочитанные для этой страницы: PlaceStore::inserts() */
    private ?array $inserts = null;
    private ?InsertPlaces $insertPlaces = null;
    /** @var array<string, string> отпечатки записей, чьи страницы открыты: insertPrint() */
    private array $insertPrints = [];
    /** Сайт, у которого уже нашлась своя карточка в списках: hasLists() */
    private ?int $listedSite = null;
    private Stylesheets $stylesheets;
    private PageScript $script;
    /** @var array<string, array{question: string, answer: string}> */
    private array $questions = [];
    /** Вид, к концу страницы которого уже подключены стили и разметка: у следующей страницы он может быть другим. */
    private ?View $attached = null;
    private ?SiteFragments $fragments = null;
    private int $engineSite = 0;
    /** @var array<int, array<string, string>> */
    private array $texts = [];
    /** @var array<int, int> редакция => шаблон: блоки, которые стоят рядом и чьи тексты ещё могут понадобиться */
    private array $named = [];
    private int $count = 0;
    private string $mark;
    private ?TemplateEngine $engine = null;
    /** @var array<class-string, TemplateEngine> движки страниц записей: в них есть готовые части, а предел один — всей страницы */
    private array $pageEngines = [];
    /** @var array<string, PageSource> */
    private array $pageSources = [];
    /** Движок шапки и подвала: у них свои готовые части и свои пределы. */
    private ?TemplateEngine $areaEngine = null;
    /** Движок обёрток, в которых стоит готовая часть. Остальным хватает общего. */
    private ?TemplateEngine $wrapperEngine = null;
    /** Движок порций: возврат на страницу собирает их разом, и предел у них — как у страницы. */
    private ?TemplateEngine $moreEngine = null;
    /** Своя страница записи, шапка или подвал ещё собираются: им может не хватить чего-то в самом конце, и тогда стилей и скриптов от них не остаётся. */
    private bool $isAssembling = false;
    private ?BlockResult $recordPage = null;
    /** @var array<string, BlockResult> чем кончился показ шапки и подвала этой страницы */
    private array $areas = [];
    /** @var array<string, array<string, array|null>> разделы страницы => шаблоны её шапки и подвала: места читаются одним запросом */
    private array $areaViews = [];
    /** Сколько блоков можно там, где сейчас идёт показ; null — обычная страница. */
    private ?int $blockLimit = null;
    /** Сейчас показывается вставка. */
    private bool $isInsert = false;
    /** Показ идёт внутри чужой <form>: в тексте автора или в обёртке блока. */
    private bool $inForm = false;
    /** Шапка собирается, и её собирают хранить: от чего зависит блок, который показывается сейчас. */
    private ?AreaTrace $trace = null;
    /** Прочитанное блоками того текста, который показывается сейчас. */
    private ?BlockCache $textCache = null;
    /** То же у заголовка и описания страницы: они показываются подряд, а сразу за ними — её текст. */
    private ?BlockCache $metaCache = null;
    /** @var array<string, class-string<ElementTag>>|null */
    private ?array $elements = null;
    /** @var array<string, SourceInterface|HtmlSourceInterface> */
    private array $created = [];
    /** @var array<int, ViewStore> */
    private array $stores = [];
    /** @var list<BlockResult> */
    private array $results = [];

    public function init()
    {
        parent::init();
        $this->limits = is_array($this->limits) ? new Limits(...$this->limits) : $this->limits;
        $this->pageLimits = is_array($this->pageLimits) ? new Limits(...$this->pageLimits) : $this->pageLimits;
        $this->listLimits = is_array($this->listLimits) ? new Limits(...$this->listLimits) : $this->listLimits;
        $this->areaLimits = is_array($this->areaLimits) ? new Limits(...$this->areaLimits) : $this->areaLimits;
        $this->insertLimits = is_array($this->insertLimits) ? new Limits(...$this->insertLimits) : $this->insertLimits;
        $this->mark = bin2hex(random_bytes(12));
        $this->reset();
    }

    /** Фильтр ядра: Skeeks::$trustedHtmlFilters. */
    public static function filter(string $html): string
    {
        // Обычная страница ничего не создаёт: ни компонента, ни движка.
        if (!AuthorHtml::isPlain($html)) {
            return \Yii::$app->get('siteBlocks')->prepare($html);
        }
        self::noticeFaq($html);

        return $html;
    }

    public function sections(CmsSite|int|null $site = null, string $client = '', ?Access $access = null): SectionStore
    {
        return new SectionStore($this, (int) ($site instanceof CmsSite ? $site->id : ($site ?? \Yii::$app->skeeks->site->id)), $client, $access);
    }

    /** @param list<array{code?: string, name?: string, question?: string}> $names */
    public function split(string $text, string $by = 'auto', array $names = []): SectionSplit
    {
        return SectionSplit::of($text, $by, $names, $this->maxSections, $this->pageBytes);
    }

    /**
     * Страница из секций: вид site-sections. Секции выводятся по порядку, ошибка одной не мешает остальным. Скрытых и вне срока на
     * странице нет вовсе, и секции, в которой после обработки ничего не осталось, — тоже.
     */
    public function sectionsPage(CmsTree $tree): string
    {
        try {
            $state = PageState::of((int) $tree->id, $this->sectionDrafts, $this->orderDrafts[(int) $tree->id] ?? null);
            if (!$state->sections) { // ни одна ещё не публиковалась: пустой страницы посетитель не видит
                return \Yii::$app->skeeks->trustedHtml($tree->description_full);
            }
            $shown = array_keys($state->shown(Period::now($this->at)));
            $texts = $state->texts($shown);
        } catch (\Throwable $error) {
            \Yii::error("Секции раздела #{$tree->id} не прочитаны: $error", self::LOG);

            return \Yii::$app->skeeks->trustedHtml($tree->description_full);
        }
        $deadline = microtime(true) + $this->sectionsSeconds;
        $page = '';
        foreach ($shown as $id) {
            try {
                $page .= $this->section($state, $id, $texts[$id], microtime(true) > $deadline);
            } catch (\Throwable $error) {
                \Yii::error("Секция «{$state->sections[$id]['code']}» раздела #{$tree->id} не показана: $error", self::LOG);
            }
        }

        return $page;
    }

    /** @param array{html: string, css: string, js: string} $texts */
    private function section(PageState $state, int $id, array $texts, bool $late): string
    {
        $section = $state->sections[$id];
        $code = $section['code'];
        if (md5($texts['html']) !== $section['facts']['hash']) {
            throw new BlockError('section.html', 'HTML в базе не тот, что проверяли при сохранении');
        }
        $marks = ['data-part' => $code] + ($section['question'] === null ? [] : ['data-common' => (string) $section['question']]);
        if ((string) $section['facts']['root_id'] === '' && $state->anchor($id) === $code) {
            $marks['id'] = $code;
        }
        // Разобрано при сохранении: здесь остаётся вписать признаки, которых автор не поставил.
        $root = $section['facts']['root'];
        $own = $root ? substr_replace($texts['html'], SectionHtml::attributeText(array_diff_key($marks, array_flip($root['has']))), $root['at'], 0) : $texts['html'];
        $html = null;
        if (!$late) {
            $html = \Yii::$app->skeeks->trustedHtml($own);
            // Блоки проверяются уже с данными: шаблон мог открыть тег и не закрыть его.
            $problem = $html === $own ? null : (new SectionHtml($html, false))->error;
            if ($problem) {
                \Yii::error("Секция «{$code}» раздела #{$state->treeId}: после блоков её HTML не закончен ({$problem[1]}). Вместо блоков показан запасной текст", self::LOG);
                $html = null;
            }
        }
        if ($html === null) {
            $html = '';
            foreach (AuthorHtml::split($own) as $part) {
                $html .= AuthorHtml::seal($part instanceof BlockTag ? $part->fallback : $part);
            }
            $html = \Yii::$app->skeeks->trustedHtml($html);
            if ($problem = (new SectionHtml($html, false))->error) {
                throw new BlockError($problem[0], 'и с запасным текстом HTML не закончен: '.$problem[1]);
            }
        }
        if ($html === $own ? $section['facts']['blank'] : SectionHtml::isBlank($html)) {
            return '';
        }
        if ($texts['css'] !== '') {
            $this->stylesheets->add(Stylesheets::SECTION, Stylesheets::fileName("section-$id", (int) $section['version'], $texts['css']), fn () => $texts['css']);
        }
        if ($texts['js'] !== '') {
            $this->script->section($code, $id, $section['version_id']);
        }
        if ($texts['css'] !== '' || $texts['js'] !== '') {
            $this->attach();
        }

        return $root ? $html : '<section'.SectionHtml::attributeText($marks).'>'.$html.'</section>';
    }

    /** Своя страница записи включена на всех сайтах, кроме быстрых: там это отдельное решение, как и секции. */
    public static function arePagesEnabled(): bool
    {
        return (bool) (\Yii::$app->params['siteBlocks']['pages'] ?? !defined('QUICK_SITE'));
    }

    /**
     * Точка ядра Skeeks::$elementPages: своя страница записи или null — штатная.
     *
     * Сюда приходят из ContentElementController::actionView(), когда запись, доступ, адрес, счётчик и метаданные уже решены.
     */
    public static function elementPage(CmsContentElement $model): ?string
    {
        $site = \Yii::$app->skeeks->site;
        // Запись другого сайта (is_show_on_all_sites) и товар: шаблон этого сайта к ним не относится.
        if (!$site || !self::arePagesEnabled() || (int) $model->cms_site_id !== (int) $site->id || !$model->cmsContent || $model->cmsContent->base_role === CmsContent::ROLE_PRODUCTS) {
            return null;
        }

        return \Yii::$app->get('siteBlocks')->recordPage($model);
    }

    /**
     * Своя страница записи другого пакета — бренда, коллекции: её контроллер спрашивает, когда активность, адрес, счётчик и метаданные уже решены. null — штатная.
     *
     * @param string $source код источника: у него есть PageSource
     */
    public static function sourcePage(string $source, ActiveRecord $model): ?string
    {
        $site = \Yii::$app->skeeks->site;
        if (!$site || !self::arePagesEnabled() || !isset(PlaceStore::PAGES[$source])) {
            return null;
        }
        // Сайту без таких мест точка не стоит ни запроса, ни компонента.
        $blocks = \Yii::$app->has('siteBlocks', true) ? \Yii::$app->get('siteBlocks') : null;

        return $blocks?->placeDrafts || PlaceStore::hasPages((int) $site->id, \Yii::$app->cache) ? \Yii::$app->get('siteBlocks')->ownPage($source, $model) : null;
    }

    /** Чьи страницы выводятся своим шаблоном: params['siteBlocks']['pageSources']. null — пакет источника своих страниц не умеет. */
    public function pageSource(string $source): ?PageSource
    {
        $config = \Yii::$app->params['siteBlocks']['pageSources'][$source] ?? null;

        return $config ? $this->pageSources[$source] ??= \Yii::createObject($config) : null;
    }

    /** Своя страница записи содержимого. @param array|null $shown шаблон вместо назначенного: предпросмотр */
    public function recordPage(CmsContentElement $model, ?array $shown = null): ?string
    {
        return $this->ownPage('content', $model, $shown);
    }

    /**
     * HTML своей страницы записи; null — места нет или показать не вышло, и нужна штатная. Доступ к записи решает тот, кто вызывает.
     *
     * @param array|null $shown шаблон вместо назначенного (ViewStore::pageFor()): просмотр через API
     */
    public function ownPage(string $source, ActiveRecord $model, ?array $shown = null): ?string
    {
        $this->recordPage = null;
        $view = $before = null;
        try {
            $site = \Yii::$app->skeeks->site;
            $view = $shown ?? $this->placedPage($source, $model, $site);
            if (!$view) {
                return null;
            }
            $owner = $this->pageSource($source) ?? throw new BlockError('page.source', "Своих страниц у источника $source на этом сайте нет");
            $before = $this->remembered();
            $this->isAssembling = true;
            $html = $this->showRecord($view, $owner, $model, $site, $shown === null);
            $this->isAssembling = false;
            $this->attach();
        } catch (\Throwable $error) {
            $this->isAssembling = false;
            $before === null or $this->restore($before);
            $code = $error instanceof BlockError || $error instanceof TemplateError ? $error->issueCode : 'internal';
            $this->recordPage = new BlockResult('', 'error', $code, $code === 'internal' ? get_class($error).': '.$error->getMessage().' '.basename($error->getFile()).':'.$error->getLine() : $error->getMessage());
            $this->logPage($view, $model, "[$code] {$this->recordPage->message}. Показана штатная страница");

            return null;
        }

        return $html;
    }

    private function placedPage(string $source, ActiveRecord $model, CmsSite $site): ?array
    {
        return $source === 'content'
            ? $this->views($site)->pageFor((int) $model->content_id, $model->cmsTree && (int) $model->cmsTree->cms_site_id === (int) $site->id ? PlaceStore::above($model->cmsTree) : [])
            : $this->views($site)->places()->recordPageFor($source, (int) $model->id);
    }

    /** Чем кончился показ своей страницы записи; null — места для неё нет. */
    public function recordPageResult(): ?BlockResult
    {
        return $this->recordPage;
    }

    private function showRecord(array $view, PageSource $owner, ActiveRecord $model, CmsSite $site, bool $isShown): string
    {
        $views = $this->views($site);
        $kind = $owner->kindOf($model);
        if (!$view['active'] || !$view['version']) {
            throw new BlockError($view['active'] ? 'view.draft' : 'view.off', "Шаблон страницы «{$view['code']}» ".($view['active'] ? 'не опубликован' : 'выключен').', а место за ним осталось');
        }
        $cache = new BlockCache($this->cache(), $this->cacheDuration);
        // Ошибка помнится минуту: страница, которая упёрлась в предел, не должна тратить его на каждом показе.
        $errorKey = ['page-error', (int) $site->id, $view['version'], $views->fragments(), $kind, (int) $model->id];
        if (($error = $cache->get($errorKey)) !== false) {
            throw new BlockError(...$error);
        }
        $fresh = !$this->page->steps && !$this->page->bytes;
        try {
            return $this->buildRecord($view, $owner, $model, $kind, $site, $cache, $isShown);
        } catch (TemplateError|BlockError $error) {
            if ($fresh) { // предел могли съесть соседи по странице
                $cache->set($errorKey, [$error->issueCode, $error->getMessage()], $cache->depend([DataTags::schema(), DataTags::site(), $site->getCacheTag(), ...$owner->pageTags($model, $site)]), null, $this->errorDuration);
            }
            throw $error;
        }
    }

    private function buildRecord(array $view, PageSource $owner, ActiveRecord $model, ?int $kind, CmsSite $site, BlockCache $cache, bool $isShown): string
    {
        $views = $this->views($site);
        $page = $this->opened ?? CurrentPage::detect((int) $site->id);
        $page = $model instanceof CmsContentElement ? ((int) $page->element?->id !== (int) $model->id ? CurrentPage::of($model) : $page)
            : ($page->kind !== $view['source'] || $page->idOf($view['source']) !== (int) $model->id ? CurrentPage::owned($view['source'], $owner, $model) : $page);
        $parts = $this->text($view, $site);
        $blocks = TemplateBlocks::extract($parts['item'], $this->mark);
        $facts = $this->pageFacts($view, $parts, $blocks->source, $owner, $kind, $site, $cache, $page);
        $context = new SourceContext($site, $cache, $facts['uses'], $page, new LinkLimits($this->maxLinksInField, $this->maxLinks, $this->pageLinks));
        $variables = $this->variables($facts, $page, $context);
        $variables = self::withLogos($variables, $facts, $context);
        $item = $owner->pageItem($model, $context, $isShown);
        $opened = $owner->openPage($model);
        $opened->head($isShown);

        $host = new PageHost(new BlockHost($context), $this->mark);
        $result = $this->pageEngine($site, $parts, $owner)->render(self::pageTemplate($view['code'], $blocks->source, $owner, $kind, $context), ['item' => $item] + $variables, $host, $this->page);
        if ($result->error) {
            throw self::error($result->error);
        }
        $own = AuthorHtml::withoutReserved($result->html);
        self::noticeFaq($own);
        $visible = ($item['faq'] ?? []) ? VisibleText::of($own) : '';
        foreach ($item['faq'] ?? [] as $faq) {
            $question = self::question(['question' => $faq['question'], 'answers' => array_filter([$faq['answer']])], $visible, $context);
            $question === null or $this->questions[md5(serialize($question))] = $question;
        }
        // Стили самой страницы — раньше стилей её карточек: карточка уточняет общее.
        $this->addFiles($views, ...$this->files($view, $parts, $result->fragments, $site));

        [$html, $themed] = $this->assemble($host, $blocks->split($own), $owner->pageText($model), $opened, $isShown, $model, $view);
        if (!array_filter($themed) && SectionHtml::isBlank($html)) {
            throw new BlockError('page.blank', "Страница записи #{$model->id} вышла пустой");
        }
        $html = $themed ? strtr($html, $themed) : $html;
        $unseen = $isShown ? [] : array_map(fn (string $name) => ['part.preview', "Часть «{$name}» собирает тема сайта, и через API её не видно. Страница целиком — ссылкой: look или cms_change_set_preview"], array_values(array_intersect($opened->themeParts(), array_column($host->parts(), 0))));
        $notices = [...$unseen, ...$facts['notices'], ...array_map(fn (Issue $issue) => [$issue->code, (string) $issue], $result->notices), ...$context->notices];
        foreach ($notices as [$code, $message]) {
            $this->logPage($view, $model, "[$code] $message", false);
        }
        $this->recordPage = new BlockResult($html, 'ok', '', '', $notices);

        return $html;
    }

    /**
     * Страница из кусков шаблона, блоков и готовых частей. Она обязана быть законченной: незакрытый тег достался бы подвалу сайта. Сначала — всё как есть;
     * не сошлось — закрывается текст записи, а блоки, которые не закрыли тег, уступают место запасному тексту.
     *
     * @param list<string|BlockTag> $template
     * @return array{0: string, 1: array<string, string>} страница, где на местах частей темы стоят метки, и сами эти части
     */
    private function assemble(PageHost $host, array $template, string $text, OpenedPage $opened, bool $isShown, ActiveRecord $model, array $view): array
    {
        $codes = [];
        foreach ($template as $piece) {
            $piece instanceof BlockTag and $codes[] = $piece->attributes['view'] ?? '';
        }
        if ($codes) {
            $this->views()->preload($codes);
            $this->named += $this->views()->versions($codes);
        }

        // Каталог темы — первым: он знает, какие товары вышли, а о них сообщает разметка, где бы в шаблоне она ни стояла.
        $themed = $marks = [];
        foreach ($host->parts() as $i => [$name, $args]) {
            if (in_array($name, $opened->themeParts(), true)) {
                $marks[$name] = "<sx-{$this->mark}-theme-$i></sx-{$this->mark}-theme-$i>";
                $themed[$marks[$name]] = $isShown ? $opened->part(new PagePart($name, $args)) : '';
            }
        }
        $pieces = $spare = [];
        $textAt = null;
        foreach ($template as $piece) {
            if ($piece instanceof BlockTag) {
                $spare[count($pieces)] = $piece->fallback;
                $pieces[] = $this->render($piece)->html;
                continue;
            }
            foreach ($host->split($piece) as $inner) {
                if ($inner instanceof PagePart && $inner->name === 'text') {
                    $textAt = count($pieces);
                    // Тем же путём, что на штатной странице: с блоками, кнопками и скриптами.
                    $inner = \Yii::$app->skeeks->trustedHtml($text);
                } elseif ($inner instanceof PagePart) {
                    $inner = $marks[$inner->name] ?? $opened->part($inner);
                }
                if ($inner !== '') {
                    $this->page->bytes(strlen($inner));
                }
                $pieces[] = $inner;
            }
        }
        [$html, $problem] = $this->closed($pieces);
        if (!$problem) {
            return [$html, $themed];
        }
        $first = $problem;
        // Разбор длинного текста заметен, а меняется он редко: ответ хранится вместе с отпечатком текста.
        $closed = $textAt === null ? null : (new BlockCache($this->cache(), $this->cacheDuration))->remember(['closed-text', md5($text)], [DataTags::site()], fn () => [ClosedText::of($text)])[0];
        $texts = $closed === null ? [] : [$textAt => \Yii::$app->skeeks->trustedHtml($closed)];
        foreach ([$texts, $spare, $texts + $spare] as $i => $change) {
            if (!$change || $i === 2 && (!$texts || !$spare)) {
                continue;
            }
            [$html, $problem] = $this->closed(array_replace($pieces, $change));
            if (!$problem) {
                $i and $this->logPage($view, $model, "[page.block] Блок не закрыл свои теги ({$first[1]}). Вместо блоков показан запасной текст");

                return [$html, $themed];
            }
        }
        $own = $textAt === null ? null : (new SectionHtml($pieces[$textAt], false))->error;
        throw $own
            ? new BlockError('page.text', "Полный текст записи #{$model->id} не закончен (строка {$own[2]}: {$own[1]}), а закрыть его, не потеряв блок, кнопку или скрипт, нельзя")
            : new BlockError('page.html', "HTML страницы записи #{$model->id} не закончен: {$first[1]}");
    }

    /** Куски подряд так, чтобы на стыке не вышло тега. @param list<string> $pieces */
    private static function sealed(array $pieces): string
    {
        $last = array_pop($pieces);

        return implode('', array_map(AuthorHtml::seal(...), $pieces)).$last;
    }

    /** @param list<string> $pieces @return array{0: string, 1: array|null} страница и что в ней не закончено */
    private function closed(array $pieces): array
    {
        $html = self::sealed($pieces);
        if (strlen($html) < self::LONG_PAGE) {
            return [$html, (new SectionHtml($html, false))->error];
        }
        // Мегабайт разбирается десятки миллисекунд. Помнится только «закончена» и только для этого самого HTML, знак в знак.
        $key = ['closed-page', hash('sha256', $html)];
        $cache = new BlockCache($this->cache(), $this->cacheDuration);
        if ($cache->get($key) === true) {
            return [$html, null];
        }
        $error = (new SectionHtml($html, false))->error;
        $error or $cache->set($key, true, $cache->depend([DataTags::site()]));

        return [$html, $error];
    }

    /** Шаблоны шапки и подвала включены на всех сайтах, кроме быстрых: там это отдельное решение, как и свои страницы. */
    public static function areAreasEnabled(): bool
    {
        return (bool) (\Yii::$app->params['siteBlocks']['areas'] ?? !defined('QUICK_SITE'));
    }

    /** Точка ядра Skeeks::$siteAreas: своя шапка (header) или подвал (footer), null — та, что выводит тема. */
    public static function siteArea(string $area): ?string
    {
        $site = \Yii::$app->skeeks->site;
        if (!$site || !self::areAreasEnabled()) {
            return null;
        }
        // Точку спрашивают на каждой странице. Сайту без своей шапки это не стоит ни запроса, ни компонента.
        $blocks = \Yii::$app->has('siteBlocks', true) ? \Yii::$app->get('siteBlocks') : null;

        return $blocks?->placeDrafts || PlaceStore::hasAreas((int) $site->id, \Yii::$app->cache) ? \Yii::$app->get('siteBlocks')->area($area) : null;
    }

    /**
     * HTML своей шапки или своего подвала; null — места нет или показать не вышло, и нужна шапка темы. Второй раз на той же странице — тот же ответ,
     * без нового расхода.
     */
    public function area(string $area): ?string
    {
        // Ошибка могла случиться уже после шапки: у страницы ошибки раздела нет, и шапка у неё может быть другой.
        $key = $area.(self::isErrorPage() ? ' error' : '');
        $result = $this->areas[$key] ??= $this->showArea($area);

        return $result->status === 'ok' ? $result->html : null;
    }

    /** Чем кончился показ шапки или подвала на этой странице: ok, none (места нет) или error; null — её не спрашивали: у сайта нет ни одного такого места. */
    public function areaResult(string $area): ?BlockResult
    {
        return $this->areas[$area.(self::isErrorPage() ? ' error' : '')] ?? null;
    }

    /**
     * Шапка или подвал по этому шаблону, где бы он ни был назначен: предпросмотр. Страницу задаёт opened, без неё — страница без раздела.
     *
     * @param array{id: int, code: string, source: string, purpose: string, version: int, active: bool} $view
     */
    public function areaPreview(string $area, array $view): BlockResult
    {
        $this->opened ??= CurrentPage::none();

        return $this->showArea($area, $view);
    }

    public function hasArea(): bool
    {
        return (bool) array_filter($this->areas, fn (BlockResult $result) => $result->status === 'ok');
    }

    private static function isErrorPage(): bool
    {
        return \Yii::$app->has('errorHandler') && \Yii::$app->errorHandler->exception !== null;
    }

    private function showArea(string $area, ?array $shown = null): BlockResult
    {
        $view = $before = null;
        $page = [$this->page, $this->pageLinks, $this->count, $this->blockLimit, $this->opened, $this->isAssembling];
        $this->trace = null;
        try {
            $site = \Yii::$app->skeeks->site;
            // Без раздела — поиск, вход, кабинет, ошибка 404: у них место всего сайта. У записи раздел её собственный, основной.
            $opened = $this->opened ?? (self::isErrorPage() ? CurrentPage::none() : CurrentPage::detect((int) $site->id));
            $tree = $opened->element ? $opened->element->cmsTree : $opened->section;
            $above = $tree && (int) $tree->cms_site_id === (int) $site->id ? PlaceStore::above($tree) : [];
            $view = $shown ?? ($this->areaViews[implode('/', $above)] ??= $this->views($site)->places()->areasFor($above))[$area];
            if (!$view) {
                return new BlockResult('', 'none');
            }
            $before = $this->remembered();
            $this->opened = $opened;
            $this->isAssembling = true;
            $this->page = new Budget($this->areaLimits);
            $this->pageLinks = new LinkLimits($this->maxLinksInField, $this->maxLinks);
            $this->count = 0;
            $this->blockLimit = $this->maxAreaBlocks;
            $result = $this->buildArea($area, $view, $opened, $site, $shown === null && !$this->isolated && !$this->drafts && !$this->placeDrafts);
        } catch (\Throwable $error) {
            $before === null or $this->restore($before);
            $code = $error instanceof BlockError || $error instanceof TemplateError ? $error->issueCode : 'internal';
            $result = new BlockResult('', 'error', $code, $code === 'internal' ? get_class($error).': '.$error->getMessage().' '.basename($error->getFile()).':'.$error->getLine() : $error->getMessage());
            $this->logArea($area, $view, $code, "[$code] {$result->message}. Показано то, что выводит тема");
        } finally {
            [$this->page, $this->pageLinks, $this->count, $this->blockLimit, $this->opened, $this->isAssembling] = $page;
            $this->trace = null;
        }
        $result->status === 'ok' and $this->attach();

        return $result;
    }

    /** @param bool $isKept собранное кладётся в кеш и берётся из него: у черновика — никогда */
    private function buildArea(string $area, array $view, CurrentPage $page, CmsSite $site, bool $isKept): BlockResult
    {
        if (!$view['active'] || !$view['version']) {
            throw new BlockError($view['active'] ? 'view.draft' : 'view.off', "Шаблон «{$view['code']}» ".($view['active'] ? 'не опубликован' : 'выключен').', а место за ним осталось');
        }
        $views = $this->views($site);
        $cache = new BlockCache($this->cache(), $this->cacheDuration);
        // Ошибка помнится минуту и только для этой страницы: данные одной страницы не должны менять шапку остальным.
        $errorKey = ['area-error', $area, (int) $site->id, $view['version'], $views->fragments(), $page->key()];
        if (($error = $cache->get($errorKey)) !== false) {
            throw new BlockError(...$error);
        }
        $kept = $isKept ? new AreaCache($cache, [$area, (int) $site->id, $view['version'], \Yii::$app->language, self::address(), self::imaging(), get_object_vars($this->areaLimits), get_object_vars($this->limits), $this->maxAreaBlocks, $this->maxDepth],
            $views, new SourceContext($site, $cache, null, $page), (int) Period::now($this->at)) : null;
        try {
            if ($entry = $kept?->find()) {
                $before = $this->remembered();
                if ($result = $this->keptArea($area, $view, $entry, new SourceContext($site, $cache, null, $page, $this->pageLinks), $cache)) {
                    return $result;
                }
                // Блок на своём месте не закрыл тег: такую шапку собирают целиком, со всеми запасными текстами.
                $this->restore($before);
            }

            return $this->freshArea($area, $view, $page, $site, $cache, $kept);
        } catch (TemplateError|BlockError $error) {
            $cache->set($errorKey, [$error->issueCode, $error->getMessage()], $cache->depend([DataTags::schema(), DataTags::site(), $site->getCacheTag()]), null, $this->errorDuration);
            throw $error;
        }
    }

    private function freshArea(string $area, array $view, CurrentPage $page, CmsSite $site, BlockCache $cache, ?AreaCache $kept): BlockResult
    {
        $views = $this->views($site);
        $parts = $this->text($view, $site);
        $blocks = TemplateBlocks::extract($parts['item'], $this->mark);
        // Метки — раньше всего, что от них зависит: сброс посреди сборки обязан застать готовую шапку.
        $trace = $kept ? new AreaTrace : null;
        $trace?->depend($cache->depend([DataTags::schema(), DataTags::site(), $site->getCacheTag()]));
        $facts = $this->areaFacts($view, $parts, $blocks->source, $site, $cache);
        $facts['logo'] and $trace?->depend($cache->depend([DataTags::files(), DataTags::theme((int) $site->id)]));
        $context = new SourceContext($site, $cache, $facts['uses'], $page, $this->pageLinks);
        $variables = $this->variables($facts, $page, $context);
        $variables = self::withLogos($variables, $facts, $context);
        $host = new PageHost(new BlockHost($context), $this->mark);
        $result = $this->areaEngine($site, $parts)->render(self::areaTemplate($view['code'], $blocks->source), $variables, $host, $this->page);
        if ($result->error) {
            throw self::error($result->error);
        }
        $own = AuthorHtml::withoutReserved($result->html);
        self::noticeFaq($own);
        $files = $this->files($view, $parts, $result->fragments, $site);
        $this->addFiles($views, ...$files);

        $template = [];
        foreach ($blocks->split($own) as $piece) {
            array_push($template, ...($piece instanceof BlockTag ? [$piece] : $host->split($piece)));
        }
        $notices = [...$facts['notices'], ...array_map(fn (Issue $issue) => [$issue->code, (string) $issue], $result->notices), ...$context->notices];
        $before = count($context->notices);
        $this->named += $views->versions(array_map(fn (BlockTag $tag) => $tag->attributes['view'] ?? '', array_filter($template, fn ($piece) => $piece instanceof BlockTag)));
        [$pieces, $spare, $keep] = $this->areaPieces($template, $context, $cache, $trace);
        [$html, $problem] = $this->closed($pieces);
        if ($problem && $spare) {
            $first = $problem;
            [$html, $problem] = $this->closed(array_replace($pieces, $spare));
            $problem or $this->logArea($area, $view, 'page.block', "[page.block] Блок не закрыл свои теги ({$first[1]}). Вместо блоков показан запасной текст");
            $trace and $trace->isLive = true;
        }
        if ($problem) {
            throw new BlockError('page.html', "HTML не закончен: {$problem[1]}");
        }
        if (SectionHtml::isBlank($html)) {
            throw new BlockError('page.blank', 'Шаблон ничего не вывел');
        }
        // Замечания готовых частей в кеш не идут: части выполняются при каждом показе и скажут о себе сами.
        $all = [...$notices, ...array_slice($context->notices, $before)];
        $this->logAreaNotices($area, $view, $all);
        if ($trace) {
            $trace->views += array_fill_keys(array_map('strval', array_keys($facts['fragments'])), true);
            $kept->put(['pieces' => [['css' => $files[0], 'js' => $files[1], 'questions' => [], 'results' => []], ...AreaCache::glue($keep)], 'faq' => str_contains($own, 'FAQPage'), 'notices' => $notices,
                'filled' => !SectionHtml::isBlank(implode('', array_filter($keep, 'is_string')))], $trace, $facts, $this->cacheDuration);
        }

        return new BlockResult($html, 'ok', '', '', $all);
    }

    /**
     * Куски шаблона, блоки и готовые части — в HTML. Пока шапку собирают хранить, рядом складывается то же для кеша: блок, который можно хранить, —
     * уже куском, а остальное — местом.
     *
     * @param list<string|BlockTag|PagePart|array> $template массив — стили, скрипты и вопросы блока, который уже лежит куском
     * @return array{0: list<string>, 1: array<int, string>, 2: list<string|BlockTag|PagePart|array>} куски, запасные тексты блоков, для кеша
     */
    private function areaPieces(array $template, SourceContext $context, BlockCache $cache, ?AreaTrace $trace = null): array
    {
        $pieces = $spare = $keep = [];
        foreach ($template as $piece) {
            if (is_array($piece)) {
                $this->addFiles($this->views($context->site), $piece['css'], $piece['js']);
                $this->questions += $piece['questions'];
                foreach ($piece['results'] as [$tag, $result]) {
                    $this->count++;
                    $this->log($tag, $this->results[] = $result);
                }
            } elseif ($piece instanceof BlockTag) {
                $spare[count($pieces)] = $piece->fallback;
                $this->trace = $trace ? new AreaTrace : null;
                $result = $this->render($piece);
                [$own, $this->trace] = [$this->trace, null];
                // Шапка без меню хуже шапки темы: предел у них свой, и упёрлась в него сама шапка.
                if ($result->status === 'error' && str_starts_with($result->code, 'limit.')) {
                    throw new BlockError($result->code, "Блок {$piece->source}: {$result->message}");
                }
                $pieces[] = $result->html;
                if ($own && !$own->isLive) {
                    $trace->add($own);
                    foreach ($own->files as $files) {
                        $keep[] = $files + ['results' => []];
                    }
                    $keep[] = ['css' => [], 'js' => [], 'questions' => [], 'results' => $own->results];
                    $keep[] = $result->html;
                } else {
                    $keep[] = $piece;
                }
            } else {
                $keep[] = $piece;
                if ($piece instanceof PagePart) {
                    $piece = (new AreaPart($piece->name, $piece->args, $context, $cache, self::address(), $this->isolated))->html();
                    $this->page->bytes(strlen($piece));
                }
                $pieces[] = $piece;
            }
        }

        return [$pieces, $spare, $keep];
    }

    /** Шапка из кеша: места заполняются, движок шаблонов не нужен. null — блок на своём месте не закрыл тег. */
    private function keptArea(string $area, array $view, array $entry, SourceContext $context, BlockCache $cache): ?BlockResult
    {
        $this->page->bytes(array_sum(array_map(fn ($piece) => is_string($piece) ? strlen($piece) : 0, $entry['pieces'])));
        [$pieces, $spare] = $this->areaPieces($entry['pieces'], $context, $cache);
        if ($spare) {
            [$html, $problem] = $this->closed($pieces);
            if ($problem) {
                return null;
            }
        } else {
            // Куски сошлись, когда шапку клали, а готовые части свои теги закрывают всегда.
            $html = self::sealed($pieces);
        }
        if (!$entry['filled'] && SectionHtml::isBlank($html)) {
            throw new BlockError('page.blank', 'Шаблон ничего не вывел');
        }
        $entry['faq'] and self::noticeFaq('FAQPage');
        $notices = [...$entry['notices'], ...$context->notices];
        $this->logAreaNotices($area, $view, $notices);

        return new BlockResult($html, 'ok', '', '', $notices, true);
    }

    private function logAreaNotices(string $area, array $view, array $notices): void
    {
        foreach ($notices as [$code, $message]) {
            $this->logArea($area, $view, $code, "[$code] $message", false);
        }
    }

    private function areaFacts(array $view, array $parts, string $source, CmsSite $site, BlockCache $cache): array
    {
        return $cache->remember(['area-facts', (int) $site->id, $view['version'], array_column($this->views($site)->fragments(), 'version')], [DataTags::schema()], function () use ($view, $parts, $source, $site) {
            $check = $this->areaEngine($site, $parts)->check(self::areaTemplate($view['code'], $source));
            if (!$check->parsed) {
                throw self::error($check->issues[0]);
            }

            return self::named($check->uses) + ['fragments' => array_fill_keys($check->fragments, true), 'notices' => array_map(fn (Issue $issue) => [$issue->code, (string) $issue], $check->issues)];
        });
    }

    /** Одна причина — не чаще раза в 10 минут: шапка стоит на каждой странице. */
    private function logArea(string $area, ?array $view, string $code, string $message, bool $isError = true): void
    {
        try {
            $site = (int) (\Yii::$app->skeeks->site->id ?? 0);
            if (!$this->isolated && \Yii::$app->cache->add([self::class, 'area-log', $site, $area, $view['version'] ?? 0, $code], 1, 600)) {
                $text = "$message. ".($area === 'header' ? 'Шапка' : 'Подвал').', шаблон «'.($view['code'] ?? '')."», сайт $site, страница ".(\Yii::$app->request instanceof \yii\web\Request ? '/'.\Yii::$app->request->pathInfo : 'консоль');
                $isError ? \Yii::error($text, self::LOG) : \Yii::warning($text, self::LOG);
            }
        } catch (\Throwable) {
            // Журнал не должен ронять страницу.
        }
    }

    /** Что нужно шаблону страницы: как у блока, но у записей содержимого поля — одного вида. */
    private function pageFacts(array $view, array $parts, string $source, PageSource $owner, ?int $kind, CmsSite $site, BlockCache $cache, CurrentPage $page): array
    {
        return $cache->remember(['page-facts', (int) $site->id, $view['version'], $kind, array_column($this->views($site)->fragments(), 'version')], [DataTags::schema()], function () use ($view, $parts, $source, $owner, $kind, $site, $cache, $page) {
            $check = $this->pageEngine($site, $parts, $owner)->check(self::pageTemplate($view['code'], $source, $owner, $kind, new SourceContext($site, $cache, null, $page)));
            if (!$check->parsed) {
                throw self::error($check->issues[0]);
            }

            return self::named($check->uses) + ['notices' => array_map(fn (Issue $issue) => [$issue->code, (string) $issue], $check->issues)];
        });
    }

    /** Всё, что показ меняет в себе и в странице. Не вышло — страница остаётся такой, будто его не было. */
    private function remembered(): array
    {
        $view = \Yii::$app->get('view', false);
        $fields = $view instanceof View ? ['title', 'metaTags', 'linkTags', 'css', 'cssFiles', 'js', 'jsFiles', 'assetBundles', 'params'] : [];

        return ['view' => array_combine($fields, array_map(fn ($field) => $view->$field, $fields)), 'path' => \Yii::$app->has('breadcrumbs') ? \Yii::$app->breadcrumbs->parts : null, 'own' => [clone $this->page, clone $this->pageLinks, clone $this->stylesheets, clone $this->script, $this->count, $this->results, $this->questions]];
    }

    private function restore(array $before): void
    {
        foreach ($before['view'] as $field => $value) {
            \Yii::$app->view->$field = $value;
        }
        $before['path'] === null or \Yii::$app->breadcrumbs->parts = $before['path'];
        [$this->page, $this->pageLinks, $this->stylesheets, $this->script, $this->count, $this->results, $this->questions] = $before['own'];
    }

    private function logPage(?array $view, ActiveRecord $model, string $message, bool $isError = true): void
    {
        try {
            $site = (int) (\Yii::$app->skeeks->site->id ?? 0);
            // Ошибка шаблона одна на все его записи: журнал получает её один раз, а не с каждой страницы.
            if (!$this->isolated && \Yii::$app->cache->add([self::class, 'page-log', $site, $view['code'] ?? '', $message], 1, 600)) {
                $text = "$message. Шаблон страницы «".($view['code'] ?? '').'», сайт '.$site.', '.($model instanceof CmsContentElement ? 'запись' : (new \ReflectionClass($model))->getShortName()).' #'.$model->id;
                $isError ? \Yii::error($text, self::LOG) : \Yii::warning($text, self::LOG);
            }
        } catch (\Throwable) {
            // Журнал не должен ронять страницу.
        }
    }

    /** Новый счёт расхода. На сайте страница — это запрос; нужно там, где в одном процессе показывают много страниц. */
    public function beginPage(): void
    {
        $this->reset();
        $view = \Yii::$app->get('view', false);
        if ($view instanceof View) {
            unset($view->params[self::OWN_FAQ]);
        }
    }

    /** Компонент создаётся посреди страницы, поэтому отметку о разметке автора здесь не трогает: она могла прийти раньше, с шапкой. */
    private function reset(): void
    {
        $this->page = new Budget($this->pageLimits);
        $this->pageLinks = new LinkLimits($this->maxLinksInField, $this->maxPageLinks);
        $this->stylesheets = new Stylesheets($this->cssPath, $this->cssUrl, $this->isolated || $this->drafts);
        $this->script = new PageScript;
        $this->count = 0;
        $this->metaCache = $this->lists = $this->insertBudget = $this->inserts = null;
        $this->results = $this->questions = $this->texts = $this->areas = $this->areaViews = $this->named = $this->insertPrints = $this->insertUses = $this->insertSites = [];
    }

    /** Фильтр ядра: Skeeks::$metaTextFilters. Ядро зовёт его, только если в поле есть блок. */
    public static function metaFilter(string $text, bool $stripTags = false): string
    {
        return \Yii::$app->get('siteBlocks')->metaText($text, $stripTags)[0];
    }

    /**
     * Заголовок или описание страницы: блоки выполнены, взят только их текст. Это уже не HTML — экранирует тот, кто выводит.
     *
     * Страница об этом показе не знает: стилей, скриптов, вопросов и счёта блоков от него не остаётся, предел расхода у него свой.
     *
     * @param bool $stripTags убрать теги и из написанного автором рядом с блоками
     * @return array{0: string, 1: list<BlockResult>}
     */
    public function metaText(string $text, bool $stripTags = false): array
    {
        $parts = AuthorHtml::split($text);
        $before = [$this->remembered(), $this->isAssembling, $this->textCache, $this->trace, $this->inForm, $this->blockLimit];
        $this->page = new Budget($this->pageLimits);
        $this->pageLinks = new LinkLimits($this->maxLinksInField, $this->maxPageLinks);
        $this->count = 0;
        $this->results = [];
        $this->isAssembling = true;
        $this->trace = $this->blockLimit = null;
        $this->inForm = false;
        $this->textCache = $this->metaCache ??= new BlockCache($this->cache(), $this->cacheDuration);
        $line = $fallback = '';
        $blocks = 0;
        try {
            foreach ($parts as $part) {
                if (is_string($part)) {
                    $part = $stripTags ? strip_tags($part) : $part;
                    $line .= $part;
                    $fallback .= $part;
                    continue;
                }
                $spare = VisibleText::of($part->fallback);
                $fallback .= $spare;
                if (++$blocks > self::META_BLOCKS || $this->metaProblem($part)) {
                    $line .= $spare;
                    continue;
                }
                $result = $this->render($part);
                $shown = VisibleText::of($result->html);
                // «Цена — » без цены хуже запасного текста. Вне срока from — until блока просто нет, как и на странице.
                $line .= $shown === '' && $result->status !== 'off' ? $spare : $shown;
            }
            $results = $this->results;
        } finally {
            $this->restore($before[0]);
            [, $this->isAssembling, $this->textCache, $this->trace, $this->inForm, $this->blockLimit] = $before;
        }
        // Из названия записи не должны выйти ни тег блока, ни прежняя разметка [sx]…[/sx]: её ищут в готовой странице.
        $clean = fn (string $text) => VisibleText::plain(Pcre::replace(['~<(?=/?sx-)~i', '~\[(?=/?sx\b)~i'], '', $text));

        $line = $clean($line);

        return [$line === '' ? $clean($fallback) : $line, $results];
    }

    /** Что из блоков в заголовке не работает никогда. */
    private function metaProblem(BlockTag $tag): ?string
    {
        $type = $tag->attributes['type'] ?? '';
        try {
            $isHtml = $type === 'form' || $type !== '' && $this->anySource($type) instanceof HtmlSourceInterface;
        } catch (BlockError) {
            return null; // об этом скажет сам блок
        }

        return $isHtml ? "Блок $type в заголовке и описании страницы не выводится: здесь от блока остаётся только текст" : null;
    }

    /**
     * Блоки в заголовке или описании: ошибки мешают публикации, предупреждения — нет.
     *
     * @param CurrentPage|null $page страница, чьё это поле: по ней считаются current и same
     * @return array{errors: list<Issue>, warnings: list<Issue>}
     */
    public function checkMeta(string $text, string $name, ?CurrentPage $page = null): array
    {
        $found = ['errors' => [], 'warnings' => []];
        $tags = self::tagsOf($text);
        if (!$tags) {
            return $found;
        }
        if (count($tags) > self::META_BLOCKS) {
            $found['errors'][] = new Issue('limit.blocks', 'Блоков в поле: '.count($tags).', а можно не больше '.self::META_BLOCKS, $name);
        }
        $failed = false;
        foreach ($tags as $tag) {
            $place = [$name, self::lineOf($text, $tag->source)];
            if ($problem = $this->metaProblem($tag)) {
                $found['errors'][] = new Issue('meta.html', $problem, ...$place);
                $failed = true;
            } elseif ($error = $this->checkTag($tag) ?? $this->viewProblem($tag)) {
                $found['errors'][] = new Issue($error[0], $error[1].': '.mb_substr($tag->source, 0, 120), ...$place);
                $failed = true;
            }
        }
        array_push($found['warnings'], ...$this->htmlAdvice($tags, $name, $text));
        if ($failed || $found['errors']) {
            return $found;
        }
        $opened = $this->opened;
        $this->opened = $page ?? $opened;
        try {
            [$line, $results] = $this->metaText($text, $name !== 'meta_title');
        } finally {
            $this->opened = $opened;
        }
        foreach ($results as $result) {
            $result->status === 'error' and $found['errors'][] = new Issue($result->code, $result->message, $name);
        }
        if ($line === '') {
            $found['warnings'][] = new Issue('meta.empty', 'Поле сейчас вышло бы пустым: добавьте запасной текст внутрь блока', $name);
        } elseif (mb_strlen($line) > self::META_LENGTH) {
            $found['warnings'][] = new Issue('meta.long', 'Получилось знаков: '.mb_strlen($line).', больше '.self::META_LENGTH.' поисковик не покажет', $name);
        }

        return $found;
    }

    /** Доверенный HTML с выполненными блоками. Без блоков — тот же текст, байт в байт. */
    public function prepare(string $html): string
    {
        try {
            $parts = AuthorHtml::split($html);
        } catch (PcreError $error) {
            \Yii::error('Текст не разобран, блоки в нём не показаны: '.$error->getMessage(), self::LOG);

            return $html;
        }
        // Описания видов и полей у блоков одного текста общие: читаются один раз, а не каждым блоком заново.
        $outer = $this->textCache;
        // Прочитанное заголовком и описанием этой же страницы — ему же, но один раз: дальше данные могли и поменяться.
        $this->textCache ??= $this->metaCache ?? new BlockCache($this->cache(), $this->cacheDuration);
        $this->metaCache = null;
        try {
            $html = $this->join($parts, 1);
        } finally {
            $this->textCache = $outer;
        }
        // Уже с блоками: разметку мог поставить и шаблон, и текст записи.
        self::noticeFaq($html);

        return $html;
    }

    /**
     * Запоминает, что на странице есть своя разметка FAQPage. Области страницы приходят отдельно и в любом порядке, часть из них —
     * без блоков и без компонента, поэтому отметка лежит у вида: он один на страницу и есть всегда.
     */
    private static function noticeFaq(string $html): void
    {
        if (str_contains($html, 'FAQPage') && ($view = \Yii::$app->get('view', false)) instanceof View) {
            $view->params[self::OWN_FAQ] = true;
        }
    }

    /** @return list<BlockResult> показанное с начала страницы, вложенные — раньше своего блока */
    public function results(): array
    {
        return $this->results;
    }

    public function views(CmsSite|int|null $site = null): ViewStore
    {
        $id = (int) ($site instanceof CmsSite ? $site->id : ($site ?? \Yii::$app->skeeks->site->id));

        return $this->stores[$id] ??= new ViewStore($this, $id, $this->drafts, $this->placeDrafts);
    }

    /**
     * Тот же сайт, каким он был бы с этими редакциями.
     *
     * @param array<int, int> $drafts номер шаблона => номер редакции, 0 — не опубликован
     * @param array<int, int>|null $places место => запись его истории, 0 — места нет; null — места как здесь
     */
    public function withDrafts(array $drafts, ?array $places = null): self
    {
        $config = [];
        foreach ((new \ReflectionObject($this))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $property->isStatic() or $config[$property->getName()] = $this->{$property->getName()};
        }

        return new static(['drafts' => $drafts, 'placeDrafts' => $places ?? $this->placeDrafts, 'isolated' => true] + $config);
    }

    /** Стили показанного без файлов: предпросмотр отдаёт их текстом. */
    public function takeCss(): string
    {
        return $this->stylesheets->takeText();
    }

    private function cache(): CacheInterface
    {
        return $this->store ??= $this->isolated || $this->drafts ? new ArrayCache : \Yii::$app->cache;
    }

    /** @return list<string> */
    public function sourceCodes(): array
    {
        return array_keys($this->sourceConfig());
    }

    /** Источник записей: то, для чего пишут шаблоны. */
    public function source(string $code): SourceInterface
    {
        $source = $this->anySource($code);

        return $source instanceof SourceInterface ? $source : throw new BlockError('source.html', "«{$code}» выводит готовый HTML: шаблонов, полей и мест у этого источника нет. На страницу ставится сам блок, без view");
    }

    public function anySource(string $code): SourceInterface|HtmlSourceInterface
    {
        if (!isset($this->created[$code])) {
            $config = $this->sourceConfig()[$code] ?? throw new BlockError('source.unknown', 'Источника «'.mb_substr($code, 0, 64).'» нет, есть: '.implode(', ', $this->sourceCodes()));
            $source = \Yii::createObject($config);
            $this->created[$code] = $source instanceof SourceInterface || $source instanceof HtmlSourceInterface ? $source : throw new BlockError('source.class', "Источник «{$code}» не реализует ни SourceInterface, ни HtmlSourceInterface");
        }

        return $this->created[$code];
    }

    private function sourceConfig(): array
    {
        return array_filter($this->sources + (\Yii::$app->params['siteBlocks']['sources'] ?? []));
    }

    /** @param list<string|BlockTag> $parts */
    private function join(array $parts, int $depth): string
    {
        $codes = [];
        foreach ($parts as $part) {
            if ($part instanceof BlockTag && isset($part->attributes['view'])) {
                $codes[] = $part->attributes['view'];
            }
        }
        if ($codes) {
            try {
                $this->views()->preload($codes);
                $this->named += $this->views()->versions($codes);
            } catch (\Throwable) {
                // Та же ошибка вернётся у самого блока и попадёт в журнал с его тегом.
            }
        }
        $html = '';
        $last = array_key_last($parts);
        $outer = $this->inForm;
        foreach ($parts as $i => $part) {
            $inForm = $this->inForm;
            $piece = $part instanceof BlockTag ? $this->render($part, $depth)->html : $part;
            $this->inForm = $i === $last ? $inForm : OpenForm::after($piece, $inForm);
            // После последнего куска текста стоит уже не блок: его трогать незачем.
            $html .= $i === $last && !$part instanceof BlockTag ? $piece : AuthorHtml::seal($piece);
        }
        $this->inForm = $outer;

        return $html;
    }

    public function render(BlockTag $tag, int $depth = 1): BlockResult
    {
        try {
            if (++$this->count > ($this->blockLimit ?? $this->maxBlocks)) {
                throw new BlockError('limit.blocks', $this->blockLimit === null ? "На странице больше {$this->maxBlocks} блоков" : ($this->isInsert ? 'Во вставке' : 'В шапке или подвале')." больше {$this->blockLimit} блоков");
            }
            if ($depth > $this->maxDepth) {
                throw new BlockError('limit.nesting', "Блоки вложены глубже {$this->maxDepth}");
            }
            $result = $this->show($tag, $depth);
        } catch (\Throwable $error) {
            $code = match (true) {
                $error instanceof BlockError, $error instanceof TemplateError => $error->issueCode,
                default => 'internal',
            };
            $message = $code === 'internal' ? get_class($error).': '.$error->getMessage().' '.basename($error->getFile()).':'.$error->getLine() : $error->getMessage();
            $result = new BlockResult($tag->fallback, 'error', $code, $message);
            $this->trace and $this->trace->isLive = true;
        }
        $this->trace and $this->trace->results[] = [new BlockTag([], '', $tag->source), new BlockResult('', $result->status, '', '', $result->notices, true)];
        $this->log($tag, $result);

        return $this->results[] = $result;
    }

    private function show(BlockTag $tag, int $depth): BlockResult
    {
        $site = \Yii::$app->skeeks->site ?? throw new BlockError('site.unknown', 'Сайт не определён');
        $type = $tag->attributes['type'] ?? throw new BlockError('param.missing', 'У блока нет параметра type');
        $source = $this->anySource($type);
        $params = $this->params($source, $tag->attributes);
        // В шапке хранится только то, что знает свои редакции и не зависит ни от минуты, ни от открытой страницы.
        if ($this->trace && (!in_array(get_class($source), self::IN_AREA, true) || !isset($tag->attributes['view']) || isset($tag->attributes['from']) || isset($tag->attributes['until']) || self::isAboutPage($params))) {
            $this->trace->isLive = true;
        }
        // Срок сверяется при каждом показе, до кеша: блок появляется и пропадает в свою минуту. Запасной текст вне срока не нужен.
        if (!Period::isOpen($tag->attributes['from'] ?? null, $tag->attributes['until'] ?? null, $this->at ?? time())) {
            return new BlockResult('', 'off');
        }
        $cache = $this->textCache ?? new BlockCache($this->cache(), $this->cacheDuration);
        $page = $this->opened ?? CurrentPage::detect((int) $site->id);
        $isAboutPage = self::isAboutPage($params);
        $context = new SourceContext($site, $cache, null, $page);
        [$params, $pageKey] = self::atPage($source, $params, $context);
        if ($source instanceof HtmlSourceInterface) {
            return $this->showHtml($source, $type, $params, $context);
        }

        $views = $this->views($site);
        $code = $tag->attributes['view'] ?? $views->placed($type, $source->placeScopes($params, $context))
            ?? throw new BlockError('view.missing', 'Не указан шаблон (view), а места для этого источника не заданы');

        return $this->showView($tag, $type, $source, $views->published($code, $type), $params, $pageKey, $isAboutPage, $context, $depth);
    }

    /** Записи источника по шаблону: готовым куском из кеша или собранные заново. @param array $params разобранные параметры, где current уже заменён */
    private function showView(BlockTag $tag, string $type, SourceInterface $source, array $view, array $params, string $pageKey, bool $isAboutPage, SourceContext $context, int $depth): BlockResult
    {
        $site = $context->site;
        $cache = $context->cache;
        $page = $context->page;
        $views = $this->views($site);
        $code = $view['code'];
        $minItems = $params[self::MIN_ITEMS] ?? 1;

        $errorKey = ['error', (int) $site->id, $view['version'], $views->fragments(), $params, $pageKey];
        $error = $cache->get($errorKey);
        if ($error !== false) {
            throw new BlockError(...$error);
        }
        $tags = [DataTags::site(), $site->getCacheTag()];
        try {
            $facts = $this->facts($view, $source, $site, $cache, $page);
            self::assertWide($source, $params, $facts['parts'] ?? []);
            $variables = $this->variables($facts, $page, $context);
            $listParts = ($facts['parts'] ?? []) ? ListParts::plan($facts['parts'], $source, $params, $context) : null;
            $context = new SourceContext($site, $cache, $listParts ? [...$facts['uses'], ...$listParts->uses] : $facts['uses'], $page, new LinkLimits($this->maxLinksInField, $this->maxLinks, $this->pageLinks));
            foreach ($listParts->notices ?? [] as $notice) {
                $context->notice(...$notice);
            }
            // Дальше причина ошибки может быть в самих записях. Помнить её можно только вместе с их подписью и видом для этого посетителя.
            $signed = $source instanceof SignedSource ? $source : null;
            $signed and $errorKey = null;
            $rule = $context->ruleOf($source, $params);
            $key = $dependency = $list = null;
            $entry = false;
            $depend = fn () => $cache->depend([...$rule->tags, ...$tags, ...($facts['logo'] ? [DataTags::files(), DataTags::theme((int) $site->id)] : [])]);
            if ($this->trace) {
                // Отпечаток чужих данных сверяется при каждом показе, а готовую шапку никто не спрашивает.
                if (!$rule || $context->isVaried() || $facts['page'] || $facts['section'] || ($facts['parts'] ?? [])) {
                    $this->trace->isLive = true;
                } else {
                    // До чтения кеша: сброс, который случится позже, застанет и шапку.
                    $this->trace->depend($dependency = $depend());
                    $this->trace->views += array_fill_keys(array_map('strval', [$code, ...array_keys($facts['fragments'])]), true);
                    $this->trace->year = $this->trace->year || $facts['year'];
                    $source instanceof MenuSource && MenuSource::isMarked($context) and $this->trace->menus[isset($params['items']) ? 'items:'.implode('|', $params['items']) : 'root:'.($params['root'] ?? '')] = array_intersect_key($params, ['root' => 1, 'items' => 1]);
                }
            }
            if ($rule) {
                ksort($params);
                $key = ['block', (int) $site->id, $view['version'], $facts['fragments'], $type, $params, $rule->variant, $pageKey, ...self::look($variables, $facts)];
                $entry = $cache->get($key);
            }
            $kept = $entry['list'] ?? null;
            if ($kept && !$this->isSame($signed, $kept, $params, $context)) {
                $entry = false;
            }
            $cached = $entry !== false;
            if ($cached) {
                $this->page->bytes(array_sum(array_map(fn ($part) => is_string($part) ? strlen($part) : 0, $entry['parts'])));
            } else {
                // Метки — до данных и до снимка базы.
                $dependency ??= $rule ? $depend() : null;
                $build = fn (?SignedList $list = null) => $this->build($view, $source, $params, $minItems, $variables, $facts, $context, $listParts, $list);
                $made = null;
                if ($rule && $signed) {
                    $work = function () use ($signed, $kept, $params, $facts, $context, $build, $cache, $rule, $site, $view, $views, $pageKey, &$list, &$errorKey, &$made) {
                        // Вид посетителя сверяется внутри снимка ещё раз: расчёт спросит те же роли.
                        $isKnown = $context->ruleOf($signed, $params)?->variant === $rule->variant || $context->live('вид посетителя изменился во время сборки');
                        $list = $this->signedList($signed, $kept, $params, $facts, $context, $isKnown);
                        if ($list->signature !== null) {
                            $errorKey = ['error', (int) $site->id, $view['version'], $views->fragments(), $params, $pageKey, $rule->variant, $list->signature];
                            $error = $cache->get($errorKey);
                            if ($error !== false) {
                                throw new BlockError(...$error);
                            }
                        }
                        $made = $build($list);
                    };
                    $signed->prepare($params, $context);
                    // Просмотр черновика идёт в своей транзакции и ничего не хранит: снимок ему не нужен.
                    $isTaken = $this->isolated || $this->drafts ? [$work()] : Snapshot::run(\Yii::$app->db, $cache, $work);
                    if (!$isTaken) {
                        $context->live('база занята чужой транзакцией');
                    }
                    if (!$isTaken || $list->signature === null) {
                        $rule = $dependency = null;
                    }
                }
                [$entry, $until] = $made ?? $build();
                // Чужие данные сменились посреди сборки: под прежним отпечатком новому блоку не место.
                if ($rule && !$signed && $context->isVaried() && $context->ruleOf($source, $params)?->variant !== $rule->variant) {
                    $rule = $dependency = null;
                }
                if ($list) {
                    $entry['list'] = $list;
                    $until = min($until ?? PHP_INT_MAX, $list->until);
                }
                // Шапка, в которую войдёт этот кусок, живёт не дольше него.
                $entry['until'] = min($until ?? PHP_INT_MAX, time() + $this->cacheDuration);
                $this->trace && $context->incomplete and $this->trace->isLive = true;
                // Из-за предела страницы блок вышел неполным: другим страницам такой не годится.
                if ($dependency && !$context->incomplete) {
                    $cache->set($key, $entry, $dependency, $until);
                }
            }
        } catch (TemplateError|BlockError $error) {
            // Предел страницы — беда этой страницы, а не блока. Нет открытой записи — беда именно её: страница есть в ключе.
            if ($errorKey && !$this->pageIsFull()) {
                $cache->set($errorKey, [$error->issueCode, $error->getMessage()], $cache->depend([DataTags::schema(), ...$tags]), null, $this->errorDuration);
            }
            throw $error;
        }

        $this->trace and $this->trace->until = min($this->trace->until, $entry['until']);
        $notices = $entry['notices'];
        $more = fn (array $args) => $this->moreButton($args, $tag, $source, $context, self::moreMark($view, $facts), $isAboutPage || $facts['page'] || $facts['section'] ? $page : null);
        $html = $this->join($this->fill($listParts ? self::showParts($entry['parts'], $notices, $more) : $entry['parts'], $source, $context), $depth + 1);
        if ($entry['parts']) {
            $this->addFiles($views, $entry['css'], $entry['js']);
            $this->questions += $entry['questions'];
            if ($this->trace && ($entry['css'] || $entry['js'] || $entry['questions'])) {
                $this->trace->files[] = ['css' => $entry['css'], 'js' => $entry['js'], 'questions' => $entry['questions']];
            }
            if ($entry['css'] || $entry['js'] || $entry['questions']) {
                $this->attach();
            }
        }

        return new BlockResult($html, $entry['empty'] ? 'empty' : 'ok', '', '', $notices, $cached, match (true) {
            $cached => '',
            $context->incomplete => 'блок вышел неполным из-за предела страницы',
            default => $rule ? '' : ($context->live ?: 'источник не хранится'),
        });
    }

    /**
     * Готовые части обёртки — на место, вместе со своими скриптами. Есть ли на сайте карта, решает этот показ, а не тот, что положил блок в кеш.
     *
     * @param list<string|BlockTag|PartHtml> $parts
     * @param list<array{0: string, 1: string}> $notices
     * @param callable(array): ?string $more кнопка «Показать ещё»: её ключ — этой страницы, а не той, что положила блок в кеш
     * @return list<string|BlockTag>
     */
    private static function showParts(array $parts, array &$notices, callable $more): array
    {
        foreach ($parts as $i => $part) {
            if ($part instanceof PartHtml) {
                $problem = $part->name === 'map' ? ListParts::mapProblem() : null;
                if ($part->name === 'more') {
                    $html = $more(json_decode($part->html, true, 4, JSON_THROW_ON_ERROR));
                    $html === null ? $notices[] = ['part.more.key', 'Кнопки «Показать ещё» нет: в настройках сайта не задан ключ cookieValidationKey, или у блока слишком длинные параметры'] : ListParts::register('more');
                    $parts[$i] = (string) $html;
                    continue;
                }
                $problem ? $notices[] = $problem : ListParts::register($part->name);
                $parts[$i] = $problem ? '' : $part->html;
            }
        }

        return $parts;
    }

    /** @param list<string|BlockTag> $parts @return list<string|BlockTag|ElementPlace> */
    private static function elementPlaces(array $parts, BlockHost $host): array
    {
        return array_merge(...array_map(fn ($part) => is_string($part) ? $host->split($part) : [$part], $parts));
    }

    /**
     * Рабочие элементы — на свои места: при каждом показе и из кеша тоже, потому что вид кнопки бывает у каждого посетителя свой.
     *
     * @param list<string|BlockTag|ElementPlace> $parts
     * @return list<string|BlockTag>
     */
    private function fill(array $parts, SourceInterface $source, SourceContext $context): array
    {
        $drawn = $this->drawn($parts, $source, $context);

        return $drawn === $parts ? $parts : self::glue($drawn);
    }

    /** @param list<string|BlockTag|ElementPlace> $parts @return list<string|BlockTag> те же части по одной: рабочие элементы нарисованы */
    private function drawn(array $parts, SourceInterface $source, SourceContext $context): array
    {
        $places = array_filter($parts, fn ($part) => $part instanceof ElementPlace);
        if (!$places) {
            return $parts;
        }
        $html = $source instanceof ElementSource ? $source->fill(array_values($places), $context, \Yii::$app->params['siteBlocks']['preview'] ?? ($this->isolated ? self::PREVIEW : null)) : [];
        if (count($html) !== count($places)) {
            throw new BlockError('element.fill', 'Источник нарисовал не все рабочие элементы');
        }
        $this->page->bytes(array_sum(array_map('strlen', $html)));

        return array_replace($parts, array_combine(array_keys($places), array_values($html)));
    }

    /** Рабочие элементы всех источников: имя тега => класс. Чужую запись элемент не примет. @return array<string, class-string<ElementTag>> */
    public function elements(): array
    {
        if ($this->elements === null) {
            $this->elements = [];
            foreach ($this->sourceConfig() as $config) {
                $class = is_array($config) ? $config['class'] ?? $config['__class'] ?? '' : $config;
                foreach (is_string($class) && is_a($class, ElementSource::class, true) ? $class::elements() : [] as $element) {
                    $this->elements[$element::tagName()] ??= $element;
                }
            }
        }

        return $this->elements;
    }

    /** Параметр берёт своё значение у открытой страницы: current и same. */
    private static function isAboutPage(array $params): bool
    {
        foreach ($params as $value) {
            if (array_intersect(is_array($value) ? $value : [$value], ['current', 'same'])) {
                return true;
            }
        }

        return false;
    }

    /** Больше обычного — только шаблону с картой или выбором. */
    private static function assertWide(SourceInterface $source, array $params, array $parts): void
    {
        foreach (array_diff_key($parts, ['more' => 1]) ? [] : $source->params() as $name => $param) {
            if ($param->wide && ($params[$name] ?? 0) > $param->max) {
                throw new BlockError('limit.items', "Параметр $name: не больше {$param->max}, а до {$param->wide} — если в обёртке шаблона стоит часть map или choices");
            }
        }
    }

    /**
     * Карточки списка, который собрала тема: раздел каталога, поиск, избранное, «похожие». Сам список, его порядок, сетку и подгрузку решает она,
     * отсюда берётся только вид карточки.
     *
     * @param string $source источник, для которого написан шаблон: product, brand, collection или section
     * @param list<ActiveRecord> $records записи списка по порядку, уже отобранные и прочитанные темой
     * @param bool $isKept готовые карточки можно хранить: такой же список увидят и другие. Поиск, фильтр и избранное — нельзя, сочетаний слишком много
     * @return array<int, string>|null номер записи => HTML; null — места нет или показать не вышло, и весь список выводит тема
     */
    public static function listCards(string $source, array $records, bool $isKept = false): ?array
    {
        return $records && self::hasLists() ? \Yii::$app->get('siteBlocks')->cards($source, $records, $isKept) : null;
    }

    /**
     * Назначена ли этим спискам открытой страницы своя карточка. Спрашивают до готового HTML темы и до загрузки того, что нужно только её карточке.
     * Да — ещё не обещание: показать может не выйти, тогда listCards() ответит null.
     */
    public static function hasListCard(string $source): bool
    {
        if (!self::hasLists()) {
            return false;
        }
        try {
            return (bool) \Yii::$app->get('siteBlocks')->listView($source);
        } catch (\Throwable) {
            return false; // причину запишет показ, если до него дойдёт
        }
    }

    /** Список есть почти на каждой странице магазина. Сайту без своей карточки это не стоит ни запроса, ни компонента. */
    private static function hasLists(): bool
    {
        $site = \Yii::$app->skeeks->site;
        if (!$site || !self::areListsEnabled()) {
            return false;
        }
        $blocks = \Yii::$app->has('siteBlocks', true) ? \Yii::$app->get('siteBlocks') : null;

        // За показ страницы спрашивают не раз. «Есть» помнить можно: место, выключенное с тех пор, listView() не найдёт.
        if ($blocks?->placeDrafts || $blocks?->listedSite === (int) $site->id) {
            return true;
        }
        if (!PlaceStore::hasLists((int) $site->id, \Yii::$app->cache)) {
            return false;
        }
        \Yii::$app->get('siteBlocks')->listedSite = (int) $site->id;

        return true;
    }

    /** Шаблон карточки, который действует на открытой странице; null — карточка темы. */
    private function listView(string $type): ?array
    {
        $site = \Yii::$app->skeeks->site;
        $page = $this->opened ?? CurrentPage::detect((int) $site->id);
        $tree = $page->element ? $page->element->cmsTree : $page->section;

        return $this->views($site)->places()->listFor($type, $tree && (int) $tree->cms_site_id === (int) $site->id ? PlaceStore::above($tree) : []);
    }

    /** Своя карточка в списках темы включена на всех сайтах, кроме быстрых: там скрипты выводятся иначе, и это отдельное решение. */
    public static function areListsEnabled(): bool
    {
        return (bool) (\Yii::$app->params['siteBlocks']['lists'] ?? !defined('QUICK_SITE'));
    }

    /** @param list<ActiveRecord> $records @return array<int, string>|null см. listCards() */
    public function cards(string $type, array $records, bool $isKept = false): ?array
    {
        $site = \Yii::$app->skeeks->site;
        $view = $before = null;
        $state = [$this->page, $this->pageLinks, $this->isAssembling];
        try {
            $view = $this->listView($type);
            if (!$view) {
                return null;
            }
            $page = $this->opened ?? CurrentPage::detect((int) $site->id);
            // Скрипт закрытия 18+ ядро подключает один раз на страницу. Не выйдет своя карточка — всё, что она подключила, отменят, а штатной он нужен.
            foreach ($records as $record) {
                $record instanceof CmsContentElement && \Yii::$app->has('adult') and \Yii::$app->adult->isBlocked($record);
            }
            $before = $this->remembered();
            $this->isAssembling = true;
            $this->page = $this->lists ??= new Budget($this->listLimits);
            $this->pageLinks = new LinkLimits($this->maxLinksInField, $this->maxLinks);
            $cards = $this->buildCards($type, $view, $records, $site, $page, $isKept && !$this->isolated && !$this->drafts && !$this->placeDrafts);
        } catch (\Throwable $error) {
            $before === null or $this->restore($before);
            $code = $error instanceof BlockError || $error instanceof TemplateError ? $error->issueCode : 'internal';
            $this->logList($type, $view, "[$code] ".($code === 'internal' ? get_class($error).': '.$error->getMessage().' '.basename($error->getFile()).':'.$error->getLine() : $error->getMessage()).'. Список показан с карточкой темы');

            return null;
        } finally {
            [$this->page, $this->pageLinks, $this->isAssembling] = $state;
        }
        $this->attach();

        return $cards;
    }

    /** @param list<ActiveRecord> $records @return array<int, string> */
    private function buildCards(string $type, array $view, array $records, CmsSite $site, CurrentPage $page, bool $isKept): array
    {
        $views = $this->views($site);
        $source = $this->source($type);
        $view = $views->published($view['code'], $type);
        $ids = array_map(fn ($record) => (int) $record->id, $records);
        $cache = new BlockCache($this->cache(), $this->cacheDuration);
        // Ошибка помнится вместе с составом: виновата бывает одна запись, а не шаблон.
        $errorKey = ['cards-error', (int) $site->id, $view['version'], $views->fragments(), $ids];
        if (($error = $cache->get($errorKey)) !== false) {
            throw new BlockError(...$error);
        }
        $tags = [DataTags::site(), $site->getCacheTag()];
        try {
            $facts = $this->facts($view, $source, $site, $cache, $page, true);
            $variables = $this->variables($facts, $page, new SourceContext($site, $cache, null, $page));
            $context = new SourceContext($site, $cache, $facts['uses'], $page, new LinkLimits($this->maxLinksInField, $this->maxLinks, $this->pageLinks));
            $signed = $source instanceof SignedSource ? $source : null;
            $rule = $isKept ? $context->ruleOf($source, []) : null;
            $load = fn () => $source instanceof RecordSource ? $source->loadRecords($records, $context) : throw new BlockError('source.list', "Списков темы у источника $type нет");
            $entry = false;
            if ($rule) {
                $key = ['cards', (int) $site->id, $view['version'], $facts['fragments'], $type, $ids, $rule->variant, array_diff_key($variables, ['site' => 1]),
                    $facts['year'] ? $variables['site']['year'] : 0, \Yii::$app->language, self::address(), self::imaging()];
                $entry = $cache->get($key);
                if ($entry && $signed && $entry['signature'] !== $signed->signature($ids, [], $context)) {
                    $entry = false;
                }
            }
            if ($entry) {
                $this->page->bytes($entry['bytes']);
            } elseif ($rule) {
                $dependency = $cache->depend([...$rule->tags, ...$tags, ...($facts['logo'] ? [DataTags::files(), DataTags::theme((int) $site->id)] : [])]);
                if ($signed) {
                    $signed->prepare([], $context);
                    Snapshot::run(\Yii::$app->db, $cache, function () use ($signed, $rule, $ids, $view, $variables, $facts, $context, &$entry) {
                        if ($context->ruleOf($signed, [])?->variant !== $rule->variant || ($signature = $signed->signature($ids, [], $context)) === null) {
                            return;
                        }
                        // Записи темы прочитаны до снимка: под подписью лежит только то, что прочитано вместе с ней.
                        $entry = $this->makeCards($view, $signed, $signed->loadIds($ids, [], $context), $ids, $variables, $facts, $context) + ['signature' => $signature];
                    });
                    $isSame = true;
                } else {
                    // Правку заметят метки, но сами записи источник читает заново: темой они прочитаны раньше меток.
                    $entry = $this->makeCards($view, $source, $load(), $ids, $variables, $facts, $context);
                    $isSame = !$context->isVaried() || $context->ruleOf($source, [])?->variant === $rule->variant;
                }
                $entry && $isSame && !$context->incomplete and $cache->set($key, $entry, $dependency, $entry['until']);
            }
            $entry = $entry ?: $this->makeCards($view, $source, $load(), $ids, $variables, $facts, $context);
        } catch (TemplateError|BlockError $error) {
            $cache->set($errorKey, [$error->issueCode, $error->getMessage()], $cache->depend([DataTags::schema(), ...$tags]), null, $this->errorDuration);
            throw $error;
        }
        $drawn = $this->drawn(array_merge(...$entry['cards']), $source, $context);
        $this->addFiles($views, $entry['css'], $entry['js']);
        foreach ($entry['notices'] as [$code, $message]) {
            $this->logList($type, $view, "[$code] $message", false);
        }
        $cards = [];
        $from = 0;
        foreach ($entry['cards'] as $i => $parts) {
            $cards[$ids[$i]] = $this->join(self::glue(array_slice($drawn, $from, count($parts))), $this->maxDepth + 1);
            $from += count($parts);
        }

        return $cards;
    }

    /**
     * @param list<int> $ids
     * @return array{cards: list<list<string|ElementPlace>>, until: int|null, bytes: int, css: list<array>, js: list<array>, notices: list<array{0: string, 1: string}>}
     */
    private function makeCards(array $view, SourceInterface $source, ItemList $list, array $ids, array $variables, array $facts, SourceContext $context): array
    {
        $count = count($list->items);
        if ($count !== count($ids)) {
            throw new BlockError('list.records', 'Источник отдал не все записи списка');
        }
        $parts = $this->text($view, $context->site);
        $engine = $this->engine($context->site, $parts);
        $blocks = TemplateBlocks::extract($parts['item'], $this->mark);
        if ($blocks->blocks) {
            throw new BlockError('list.block', 'В карточке стоит блок <sx-block>: в списках каталога его не бывает');
        }
        $template = self::template($view['code'], $blocks->source, 'item', $source->type([], $context));
        $variables = self::withLogos($variables, $facts, $context);
        $budget = new Budget($this->limits, $this->page);
        $host = new BlockHost($context, $source instanceof ElementSource ? $source::elements() : [], $this->mark);
        $notices = $fragments = $cards = [];
        foreach ($list->items as $i => $item) {
            $html = self::rendered($engine->render($template, ['item' => $item, 'loop' => ['index' => $i + 1, 'first' => $i === 0, 'last' => $i === $count - 1, 'count' => $count]] + $variables, $host, $budget), $notices, $fragments);
            $cards[] = $host->split(self::marked($html, $list, $i));
        }
        foreach ($context->notices as $notice) {
            $notices[$notice[0]] = $notice;
        }
        // Со следующей страницы подгрузка берёт одни карточки: стили и скрипты фрагмента, который понадобится только там, нужны уже сейчас.
        // Обёртки в списке нет, поэтому нет и скрипта шаблона: слайдер принялся бы перестраивать каталог.
        [$css, $js] = $this->files($view, ['js' => ''] + $parts, array_map('strval', array_keys($facts['fragments'])), $context->site);

        // Числа товаров считаются на срок, и карточка с числом живёт не дольше него.
        $until = min($list->until ?? PHP_INT_MAX, $context->until() ?? PHP_INT_MAX);

        return ['cards' => $cards, 'until' => $until === PHP_INT_MAX ? null : $until, 'bytes' => $budget->bytes, 'css' => $css, 'js' => $js, 'notices' => array_values($notices)];
    }

    private function logList(string $type, ?array $view, string $message, bool $isError = true): void
    {
        try {
            $site = (int) (\Yii::$app->skeeks->site->id ?? 0);
            if (!$this->isolated && \Yii::$app->cache->add([self::class, 'list-log', $site, $view['code'] ?? '', $message], 1, 600)) {
                $text = "$message. Карточка списков $type «".($view['code'] ?? '').'», сайт '.$site.', страница /'.(\Yii::$app->request instanceof \yii\web\Request ? \Yii::$app->request->pathInfo : '');
                $isError ? \Yii::error($text, self::LOG) : \Yii::warning($text, self::LOG);
            }
        } catch (\Throwable) {
            // Журнал не должен ронять страницу.
        }
    }

    // ---------- вставки в штатные страницы ----------

    /** Вставки включены на всех сайтах, кроме быстрых: там скрипты выводятся иначе, и это отдельное решение. */
    public static function areInsertsEnabled(): bool
    {
        return (bool) (\Yii::$app->params['siteBlocks']['inserts'] ?? !defined('QUICK_SITE'));
    }

    /** Где на этом сайте ставятся вставки: params['siteBlocks']['insertPlaces']. null — ни одна тема мест не даёт. */
    public function insertPlaces(): ?InsertPlaces
    {
        $config = \Yii::$app->params['siteBlocks']['insertPlaces'] ?? null;

        return $config ? $this->insertPlaces ??= \Yii::createObject($config) : null;
    }

    /**
     * Вставки одного места открытой страницы, по порядку. Спрашивает тема; сайту без вставок это не стоит ни запроса, ни компонента.
     *
     * @param ActiveRecord|null $record запись, чья это страница: товар вместе с выбранным вариантом
     * @param bool $isFiltered посетитель отобрал список: карточки в сетке тогда по умолчанию нет
     * @return list<array{html: string, after: int}> after — после какой карточки, 0 — место не в сетке
     */
    public static function inserts(string $place, ?ActiveRecord $record = null, bool $isFiltered = false): array
    {
        $site = \Yii::$app->skeeks->site;
        if (!$site || !self::areInsertsEnabled()) {
            return [];
        }
        $blocks = \Yii::$app->has('siteBlocks', true) ? \Yii::$app->get('siteBlocks') : null;

        // Компонента ещё нет — создавать его ради ответа «нет» незачем.
        $has = $blocks ? $blocks->placeDrafts || $blocks->hasInserts((int) $site->id) : PlaceStore::hasInserts((int) $site->id, \Yii::$app->cache);

        return $has ? \Yii::$app->get('siteBlocks')->showInserts($place, $record, $isFiltered) : [];
    }

    /** @param bool $isAsked false — базу не спрашивать: PlaceStore::hasInserts() */
    public function hasInserts(int $siteId, bool $isAsked = true): bool
    {
        $has = $this->insertSites[$siteId] ?? (self::areInsertsEnabled() && PlaceStore::hasInserts($siteId, \Yii::$app->cache, $isAsked));

        return $isAsked ? $this->insertSites[$siteId] = $has : $has;
    }

    /** @return list<array{html: string, after: int}> см. inserts() */
    private function showInserts(string $place, ?ActiveRecord $record, bool $isFiltered): array
    {
        $shown = [];
        try {
            $site = \Yii::$app->skeeks->site;
            $about = $this->insertPlaces()?->insertPlaces()[$place] ?? null;
            $this->inserts ??= $this->views($site)->places()->inserts();
            $rows = $about ? array_filter($this->inserts, fn ($row) => $row['place'] === $place) : [];
            if (!$rows) {
                return [];
            }
            $context = new SourceContext($site, $this->textCache ?? new BlockCache($this->cache(), $this->cacheDuration), null, $this->opened ?? (self::isErrorPage() ? CurrentPage::none() : CurrentPage::detect((int) $site->id)));
            foreach ($rows as $row) {
                $options = $row['options'];
                // Срок сверяется при каждом показе, до кеша и до остальных условий.
                if (!$options->isOpen($this->at ?? time()) || $isFiltered && !$options->withFilter || $options->when && !$this->insertPlaces()->isInsertOpen($options->when, $record, $context)) {
                    continue;
                }
                $html = $this->showInsert($row['view'], $about, $record, $context)->html;
                $html === '' or $shown[] = ['html' => $html, 'after' => $options->after];
            }
            $shown && ($about['isReloaded'] ?? false) and $this->tellReloaded(array_map(fn ($row) => $row['view']['code'], array_values($rows)));
        } catch (\Throwable $error) {
            $this->logInsert($place, null, get_class($error).': '.$error->getMessage().' '.basename($error->getFile()).':'.$error->getLine());
        }

        return $shown;
    }

    /**
     * Одна вставка. Не вышла — на её месте пусто, и следов на странице нет.
     *
     * @param array{id: int, code: string, source: string, purpose: string, version: int, active: bool} $view
     * @param array $about описание места: InsertPlaces::insertPlaces()
     */
    private function showInsert(array $view, array $about, ?ActiveRecord $record, SourceContext $context): BlockResult
    {
        $before = $this->remembered();
        $state = [$this->page, $this->pageLinks, $this->count, $this->blockLimit, $this->isAssembling, $this->isInsert, $this->inForm];
        try {
            $this->isAssembling = $this->isInsert = true;
            $this->inForm = false;
            $this->page = $this->insertBudget ??= new Budget($this->insertLimits);
            $this->pageLinks = new LinkLimits($this->maxLinksInField, $this->maxLinks);
            $this->count = 0;
            $this->blockLimit = $this->maxAreaBlocks;
            if (!$view['active'] || !$view['version'] || $view['purpose'] !== 'insert' || $view['source'] !== '' && ($view['source'] !== $about['source'] || !$record)) {
                throw new BlockError('insert.view', 'Шаблон не опубликован, выключен или этому месту не подходит');
            }
            $site = $context->site;
            $records = $view['source'] === '' ? null : $this->source($view['source']);
            $source = new InsertSource($records);
            $facts = $this->facts($view, $source, $site, $context->cache, $context->page);
            // Ни одного поля записи не названо — вставка одна на все страницы.
            if ($records && ($uses = array_values(array_filter($facts['uses'], fn ($use) => str_starts_with($use, 'item'))))) {
                $source = new InsertSource($records, $record, $this->insertPrint($view['source'], $record, $uses, $context));
            }
            // Сама вставка — часть страницы, а не блок: её блоки стоят на первом уровне, как в тексте, и могут вывести в своей обёртке ещё один, например форму.
            $tag = new BlockTag(['type' => 'insert', 'view' => $view['code']], '', "вставка «{$view['code']}»");
            $result = $this->showView($tag, "insert:{$view['source']}", $source, ['source' => 'insert'] + $view, [], '', false, $context, 0);
            [$html, $problem] = $this->closed([$result->html]);
            if ($problem) {
                throw new BlockError('insert.html', "HTML не закончен: {$problem[1]}");
            }
            if (SectionHtml::isBlank($html)) {
                $this->restore($before);

                return new BlockResult('', 'empty', '', '', $result->notices, $result->cached, $result->live);
            }
            $this->script->isOnce = true;
            self::noticeFaq($html);
            foreach ($result->notices as [$code, $message]) {
                $this->logInsert($view['code'], $view, "[$code] $message", false);
            }
            $result = new BlockResult(($about['isReloaded'] ?? false) ? self::ownLinks($html) : $html, 'ok', '', '', $result->notices, $result->cached, $result->live);
        } catch (\Throwable $error) {
            $this->restore($before);
            $code = $error instanceof BlockError || $error instanceof TemplateError ? $error->issueCode : 'internal';
            $message = $code === 'internal' ? get_class($error).': '.$error->getMessage().' '.basename($error->getFile()).':'.$error->getLine() : $error->getMessage();
            $this->logInsert($view['code'], $view, "[$code] $message");

            return new BlockResult('', 'error', $code, $message);
        } finally {
            [$this->page, $this->pageLinks, $this->count, $this->blockLimit, $this->isAssembling, $this->isInsert, $this->inForm] = $state;
        }
        $this->attach();

        return $result;
    }

    /**
     * Отпечаток полей открытой записи, какими их видит этот посетитель. Запись у вставок страницы одна, поэтому значения читаются один раз: по всем полям, какие называет хоть
     * одна из них. Страница — один запрос, и за него они не меняются.
     *
     * @param list<string> $uses поля самой этой вставки: в просмотре через API остальных нет
     */
    private function insertPrint(string $type, ActiveRecord $record, array $uses, SourceContext $context): string
    {
        $all = $this->insertUses[$type] ??= $this->insertUses($type, $context);
        $all = array_diff($uses, $all) ? array_values(array_unique([...$all, ...$uses])) : $all;

        return $this->insertPrints["$type:{$record->getPrimaryKey()}:".implode('|', $all)] ??= (function () use ($type, $record, $all, $context) {
            $own = new SourceContext($context->site, $context->cache, $all, $context->page);

            return hash('sha256', serialize([$this->source($type)->loadRecords([$record], $own)->items, $own->notices]));
        })();
    }

    /** @return list<string> поля записи, которые называют вставки этой страницы */
    private function insertUses(string $type, SourceContext $context): array
    {
        $uses = [];
        foreach ($this->inserts ?? [] as $row) {
            if ($row['view']['source'] === $type && $row['view']['active'] && $row['view']['version'] && $row['view']['purpose'] === 'insert') {
                try {
                    array_push($uses, ...$this->facts($row['view'], new InsertSource($this->source($type)), $context->site, $context->cache, $context->page)['uses']);
                } catch (TemplateError|BlockError) {
                    // Сломанная вставка о себе скажет сама, соседние от неё не зависят.
                }
            }
        }

        return array_values(array_unique(array_filter($uses, fn ($use) => str_starts_with($use, 'item'))));
    }

    /** Вставка по любой редакции, без места и условий: просмотр через API. */
    public function insertPreview(array $view, ?ActiveRecord $record): BlockResult
    {
        $site = \Yii::$app->skeeks->site;
        $context = new SourceContext($site, new BlockCache($this->cache(), $this->cacheDuration), null, $this->opened ?? CurrentPage::none());

        return $this->showInsert($view, ['source' => $view['source']], $record, $context);
    }

    /** Место перерисовывается запросом Pjax, а тот ловит щелчки по всем ссылкам внутри: без признака страница по ссылке открылась бы в колонке товара. */
    private static function ownLinks(string $html): string
    {
        $result = '';
        $from = 0;
        foreach (HtmlLexer::tokens($html) as $token) {
            if ($token['type'] === 'open' && $token['name'] === 'a' && !in_array('data-pjax', array_column($token['attributes'], 'name'), true)) {
                $result .= substr($html, $from, $token['nameEnd'] - $from).' data-pjax="0"';
                $from = $token['nameEnd'];
            }
        }

        return $result.substr($html, $from);
    }

    /** Ответ Pjax принёс новую разметку, а скрипты шаблонов уже выполнены: о ней они узнают из того же события, что и о новых карточках списка. @param list<string> $codes */
    private function tellReloaded(array $codes): void
    {
        $request = \Yii::$app->request;
        $view = \Yii::$app->get('view', false);
        if (!$view instanceof View || !$request instanceof \yii\web\Request || !$request->headers->get('X-Pjax')) {
            return;
        }
        $roots = json_encode(implode(',', array_map(fn ($code) => "[data-sx-block=\"insert:$code\"]", $codes)), JSON_THROW_ON_ERROR);
        $view->registerJs("document.querySelectorAll($roots).forEach(function(root){root.dispatchEvent(new CustomEvent('sx:block:update',{bubbles:true,detail:{shown:[]}}))});", View::POS_READY, 'sx-inserts');
    }

    private function logInsert(string $place, ?array $view, string $message, bool $isError = true): void
    {
        try {
            $site = (int) (\Yii::$app->skeeks->site->id ?? 0);
            if (!$this->isolated && \Yii::$app->cache->add([self::class, 'insert-log', $site, $place, $view['version'] ?? 0, $message], 1, 600)) {
                $text = "$message. Вставка «{$place}», сайт $site, страница ".(\Yii::$app->request instanceof \yii\web\Request ? '/'.\Yii::$app->request->pathInfo : 'консоль');
                $isError ? \Yii::error($text, self::LOG) : \Yii::warning($text, self::LOG);
            }
        } catch (\Throwable) {
            // Журнал не должен ронять страницу.
        }
    }

    /**
     * Проверка вставки: законченный HTML, поля записи — только у той, что сделана для её источника.
     *
     * @param array<string, array{text: string, params: array<string, string>}> $drafts
     * @return list<Issue>
     */
    public function checkInsert(string $sourceCode, array $parts, array $drafts = []): array
    {
        $issues = $this->checkWhole($parts, fn (string $source) => [$this->insertCheck($sourceCode, $parts, $source, $drafts)]);
        $text = (string) ($parts['item'] ?? '');
        if ($sourceCode !== '') {
            // Чужая кнопка и ссылка вокруг готовой: то же, что у карточки.
            try {
                $check = $this->insertCheck($sourceCode, $parts, TemplateBlocks::extract($text, $this->mark)->source, $drafts);
                array_push($issues, ...array_filter($this->elementIssues($text, $parts, $check, $this->source($sourceCode)->type(null, $this->plainContext())->name), fn (Issue $issue) => in_array($issue->code, ['element.button', 'element.nested'], true)));
            } catch (TemplateError|BlockError) {
                // Уже названа.
            }
        }
        if ($sourceCode === '' && Pcre::match('~\{[{%][^}]*\bitem\s*[.\[]~', $text)) {
            $issues[] = new Issue('insert.item', 'item бывает только у вставки, сделанной для записи: purpose=insert и source=product, её место — страница товара. Здесь есть page, section и site', 'item');
        }

        return $issues;
    }

    private function insertCheck(string $sourceCode, array $parts, string $source, array $drafts = []): CheckResult
    {
        $context = $this->plainContext();
        $type = $sourceCode === '' ? null : $this->source($sourceCode)->type(null, $context);

        return $this->checkEngine($parts, $drafts)->check(new Template('item', $source, ($type ? ['item' => $type] : []) + self::common()));
    }

    /** Готовый HTML источника. Кеша здесь нет ни у него, ни у ошибки: то, что он выводит, у каждого посетителя своё. */
    private function showHtml(HtmlSourceInterface $source, string $type, array $params, SourceContext $context): BlockResult
    {
        if ($this->inForm && stripos($source->sample(), '<form') !== false) {
            throw new BlockError('html.nested', self::NESTED);
        }
        $before = $this->remembered();
        $preview = \Yii::$app->params['siteBlocks']['preview'] ?? null;
        try {
            // Просмотр одного шаблона через API: страницы нет, а отправить из него форму тоже нельзя.
            $this->isolated and \Yii::$app->params['siteBlocks']['preview'] = $preview ?? self::PREVIEW;
            $html = trim(AuthorHtml::withoutReserved($source->html($params, $context)));
            $this->page->bytes(strlen($html));
        } catch (\Throwable $error) {
            $this->restore($before); // скрипты формы, которой на странице нет
            throw $error;
        } finally {
            $this->isolated and \Yii::$app->params['siteBlocks']['preview'] = $preview;
        }

        return new BlockResult($html === '' ? '' : Markup::mark($html, ['data-sx-block' => "$type:"]), $html === '' ? 'empty' : 'ok', '', '', $context->notices);
    }

    /**
     * Что нужно шаблону: поля, фрагменты, данные страницы. Зависит только от редакций и описания полей, поэтому хранится отдельно
     * от готового HTML и известно ещё до загрузки данных.
     *
     * @param bool $isCard только карточка: в списке темы обёртка шаблона не участвует
     * @return array{bare: bool, total: bool, uses: list<string>, page: bool, section: bool, site: bool, logo: bool, year: bool, fragments: array<string, int>, notices: list<array{0: string, 1: string}>, parts: array<string, array<string, string>>}
     */
    private function facts(array $view, SourceInterface $source, CmsSite $site, BlockCache $cache, CurrentPage $page, bool $isCard = false): array
    {
        $pointers = $this->views($site)->fragments();

        return $cache->remember([$isCard ? 'card-facts' : 'facts', (int) $site->id, $view['version'], array_column($pointers, 'version')], [DataTags::schema()], function () use ($view, $source, $site, $cache, $page, $pointers, $isCard) {
            $parts = $this->text($view, $site);
            $uses = $fragments = $notices = $listParts = [];
            $isBare = false;
            foreach ($isCard ? ['item'] : ['item', 'wrapper', 'empty'] as $part) {
                if (trim($parts[$part]) === '') {
                    continue;
                }
                $blocks = TemplateBlocks::extract($parts[$part], $this->mark);
                $engine = $part === 'wrapper' && ListParts::isIn($parts[$part]) ? $this->wrapperEngine($site, $parts) : $this->engine($site, $parts);
                $check = $engine->check(self::template($view['code'], $blocks->source, $part, $part === 'item' ? $source->type(null, new SourceContext($site, $cache, null, $page)) : null));
                if (!$check->parsed) {
                    throw self::error($check->issues[0]);
                }
                $uses += array_fill_keys($check->uses, true);
                $isBare = $isBare || $part === 'wrapper' && !in_array('items', $check->uses, true) && !$check->partArgs;
                $fragments += array_fill_keys($check->fragments, true);
                $listParts += array_map(fn ($places) => $places[0], $check->partArgs);
                array_push($notices, ...array_map(fn (Issue $issue) => [$issue->code, (string) $issue], $check->issues));
            }
            if (trim($parts['item']) === '' && !$isBare) {
                throw new BlockError('view.item', "В шаблоне «{$view['code']}» нет вида элемента");
            }
            ksort($fragments);

            return ['bare' => $isBare, 'total' => isset($uses['total'])] + self::named(array_keys($uses)) + ['fragments' => array_map(fn ($code) => $pointers[$code]['version'] ?? 0, array_combine(array_keys($fragments), array_keys($fragments))), 'notices' => $notices, 'parts' => $listParts];
        });
    }

    /** @param list<string> $uses @return array{uses: list<string>, page: bool, section: bool, site: bool, logo: bool, year: bool} какие данные страницы названы в шаблоне */
    private static function named(array $uses): array
    {
        $about = fn (string $name) => (bool) array_filter($uses, fn ($use) => $use === $name || str_starts_with($use, "$name."));

        return ['uses' => $uses, 'page' => $about('page'), 'section' => $about('section'), 'site' => $about('site'), 'logo' => (bool) array_filter(SiteLogos::NAMES, fn ($name) => $about("site.$name")), 'year' => $about('site.year')];
    }

    /** page, section и site — только названные в шаблоне: от них зависит, сколько разных кусков ляжет в кеш. */
    private function variables(array $facts, CurrentPage $page, SourceContext $context): array
    {
        $site = $context->site;

        return ($facts['page'] ? ['page' => $page->page()] : []) + ($facts['section'] ? ['section' => $page->section()] : [])
            + ($facts['site'] ? ['site' => ['name' => (string) $site->name, 'url' => (string) $site->url] + ($facts['year'] ? ['year' => (int) Period::now($this->at)] : [])] : []);
    }

    /** Логотипы ищутся, только если шаблон их назвал. */
    private static function withLogos(array $variables, array $facts, SourceContext $context): array
    {
        return $facts['logo'] ? array_replace_recursive($variables, ['site' => SiteLogos::of($context)]) : $variables;
    }

    /** @return array{0: array{parts: list<string|BlockTag>, empty: bool, notices: list<array{0: string, 1: string}>, css: list<array>, js: list<array>, questions: array<string, array>}, 1: int|null} */
    private function build(array $view, SourceInterface $source, array $params, int $minItems, array $variables, array $facts, SourceContext $context, ?ListParts $listParts = null, ?SignedList $signed = null): array
    {
        $site = $context->site;
        $parts = $this->text($view, $site);
        $engine = $this->engine($site, $parts);
        $listParts and $this->wrapperEngine($site, $parts);
        $itemBlocks = TemplateBlocks::extract($parts['item'], $this->mark);
        $itemTemplate = self::template($view['code'], $itemBlocks->source, 'item', $source->type($params, $context));
        $variables = self::withLogos($variables, $facts, $context);

        [$list, $total, $isMore] = $this->records($source, $params, $facts, $context, $signed, (bool) $listParts?->has('more'));
        $count = $facts['bare'] ? min(max(0, $total - ($params['skip'] ?? 0)), $params['limit'] ?? $total) : count($list->items);
        // Набралось меньше min-items — всё равно что ничего.
        $empty = $count < $minItems;
        $notices = $fragments = [];
        $host = new BlockHost($context, $source instanceof ElementSource ? $source::elements() : [], $this->mark);
        $budget = new Budget($this->limits, $this->page);
        $run = function (Template $template, array $data, ?PageHost $places = null) use ($engine, $host, $budget, $variables, &$notices, &$fragments): string {
            return self::rendered(($places ? $this->wrapperEngine : $engine)->render($template, $data + $variables, $places ?? $host, $budget), $notices, $fragments);
        };

        $questions = [];
        if (!$empty) {
            $items = [];
            foreach ($list->items as $i => $item) {
                $html = $run($itemTemplate, ['item' => $item, 'loop' => ['index' => $i + 1, 'first' => $i === 0, 'last' => $i === $count - 1, 'count' => $count]]);
                if (isset($list->questions[$i])) {
                    $question = self::question($list->questions[$i], VisibleText::of($html), $context);
                    $question === null or $questions[md5(serialize($question))] = $question;
                }
                // У вставки запись одна, и называет её сама страница: карточкой списка она не считается.
                $items[] = $source instanceof InsertSource ? trim($html) : self::marked($html, $list, $i);
            }
            $inner = $facts['bare'] ? [''] : self::elementPlaces($itemBlocks->split(implode("\n", $items)), $host);
        } else {
            $emptyBlocks = TemplateBlocks::extract($parts['empty'], $this->mark);
            $inner = trim($parts['empty']) === '' ? [] : $emptyBlocks->split(trim($run(self::template($view['code'], $emptyBlocks->source, 'empty'), [])));
        }
        // Нет элементов и нечего сказать о пустом списке — нет и обёртки с её заголовком и отступами.
        // Обёртка с одним числом места для текста о пустом списке не имеет: он выходит вместо неё.
        $result = $inner ? $this->wrap($view, $facts['bare'] && $empty ? '' : $parts['wrapper'], $inner, $empty ? 0 : $count, $total, $run, $budget, $listParts ? new PageHost($host, $this->mark) : null, fn (string $name) => $listParts->html($name, $empty ? new ItemList([]) : $list, $isMore && !$empty)) : [];
        foreach ($context->notices as $notice) {
            $notices[$notice[0]] = $notice;
        }

        // Порция приносит одни карточки: стили и скрипты фрагмента, который понадобится только ей, нужны уже сейчас.
        [$css, $js] = $this->files($view, $parts, $isMore ? array_map('strval', array_keys($facts['fragments'])) : array_keys($fragments), $site);

        return [['parts' => $result, 'empty' => $empty, 'notices' => array_values($notices), 'css' => $css, 'js' => $js, 'questions' => $questions], $list->until];
    }

    /** @param array<string, array{0: string, 1: string}> $notices @param array<string, true> $fragments */
    private static function rendered(RenderResult $result, array &$notices, array &$fragments): string
    {
        if ($result->error) {
            throw self::error($result->error);
        }
        foreach ($result->notices as $issue) {
            $notices[$issue->code] = [$issue->code, (string) $issue];
        }
        $fragments += array_fill_keys($result->fragments, true);

        // Признаки ставит платформа. Имя атрибута из значения собрать нельзя, но написать его в шаблоне можно.
        return AuthorHtml::withoutReserved($result->html);
    }

    /** Карточка записи с признаками платформы и штатным закрытием. */
    private static function marked(string $html, ItemList $list, int $i): string
    {
        $covered = isset($list->covers[$i]) ? Markup::cover(trim($html), $list->covers[$i]) : null;

        return Markup::mark($covered ?? trim($html), ['data-sx-item' => $list->origins[$i] ?? ''] + ($covered === null ? [] : ['data-sx-closed' => '']));
    }

    private function isSame(SignedSource $source, SignedList $kept, array $params, SourceContext $context): bool
    {
        $signature = $source->signature($kept->ids, $params, $context);

        return $signature !== null && $signature === $kept->signature;
    }

    /**
     * Состав и подпись для сборки, на снимке базы. Прежние записи все ещё подходят — состав остаётся со своим сроком: при частых обменах искать его заново
     * по всему каталогу незачем.
     */
    private function signedList(SignedSource $source, ?SignedList $kept, array $params, array $facts, SourceContext $context, bool $isKnown): SignedList
    {
        if ($kept?->ids && $source->visible($kept->ids, $params, $context) === $kept->ids) {
            return new SignedList($kept->ids, $kept->total, $kept->until, $isKnown ? $source->signature($kept->ids, $params, $context) : null, $kept->isMore);
        }
        // «Есть ли ещё» — одна лишняя запись в том же запросе, а не счёт всего списка.
        $hasMore = isset($facts['parts']['more']) && !$facts['bare'];
        $ids = $facts['bare'] ? [] : $source->ids(($hasMore ? ['limit' => $params['limit'] + 1] : []) + $params, $context);
        $isMore = $hasMore && count($ids) > $params['limit'];
        $ids = $isMore ? array_slice($ids, 0, $params['limit']) : $ids;
        $total = !$facts['bare'] && self::isWhole($source, $params, $facts, count($ids)) || !$source instanceof CountedSource ? ($params['skip'] ?? 0) + count($ids) : $source->total($params, $context);
        $signature = $isKnown ? $source->signature($ids, $params, $context) : null;
        $until = $signature === null ? $context->now : min($context->now + $this->listDuration, ContentRecords::nextChange($context) ?? PHP_INT_MAX);

        return new SignedList($ids, $total, $until, $signature, $isMore);
    }

    /**
     * Записи блока и сколько их всего. Обёртке, которая элементов не выводит, записи не нужны: их только считают.
     *
     * @param bool $hasMore в обёртке стоит «Показать ещё»
     * @return array{0: ItemList, 1: int, 2: bool} и есть ли записи дальше; это спрашивают только ради кнопки
     */
    private function records(SourceInterface $source, array $params, array $facts, SourceContext $context, ?SignedList $signed, bool $hasMore): array
    {
        if ($signed) {
            return [$facts['bare'] ? new ItemList([]) : $source->loadIds($signed->ids, $params, $context), $signed->total, $signed->isMore];
        }
        if ($facts['bare'] && $source instanceof CountedSource) {
            $total = $source->total($params, $context);

            return [new ItemList([], [], ContentRecords::nextChange($context)), $total, false];
        }
        $list = $source->load(($hasMore ? ['limit' => $params['limit'] + 1] : []) + $params, $context);
        $isMore = $hasMore && count($list->items) > $params['limit'];
        $list = $isMore ? self::first($list, $params['limit']) : $list;
        $count = count($list->items);

        return [$list, self::isWhole($source, $params, $facts, $count) ? ($params['skip'] ?? 0) + $count : $source->total($params, $context), $isMore];
    }

    private static function first(ItemList $list, int $count): ItemList
    {
        $cut = fn (array $values) => array_filter($values, fn ($i) => $i < $count, ARRAY_FILTER_USE_KEY);

        return new ItemList($cut($list->items), $cut($list->origins), $list->until, $cut($list->questions), $cut($list->covers));
    }

    // ---------- «Показать ещё» ----------

    /** От чего зависит вид карточки: сменилась редакция — половины старого и половины нового на странице не будет, кнопка предложит обновить её. */
    private static function moreMark(array $view, array $facts): string
    {
        return substr(hash('sha256', json_encode([$view['version'], $facts['fragments']], JSON_THROW_ON_ERROR)), 0, 16);
    }

    /** @param CurrentPage|null $page null — блок от открытой страницы не зависит @return string|null null — подписать нечем */
    private function moreButton(array $args, BlockTag $tag, SourceInterface $source, SourceContext $context, string $mark, ?CurrentPage $page): ?string
    {
        // Кнопки товара и закрытие 18+ могут впервые встретиться в порции, а скрипты страницы подключаются один раз.
        $source instanceof ElementSource and $source->fill([], $context, $this->isolated ? self::PREVIEW : null);
        // Просмотр через API — не страница, а из песочницы черновика к сайту не обратиться.
        if ($this->isolated && ($this->moreUrl === null || $this->sandbox)) {
            return ListParts::button($args, null, '');
        }
        $key = (new MoreKey($tag->attributes, $page?->reference(), $mark))->sign((int) $context->site->id);

        return $key === null ? null : ListParts::button($args, $key, $this->moreUrl ?? self::moreAddress());
    }

    public static function moreAddress(): string
    {
        return Url::to(['/cmsSiteBlocks/more/index']);
    }

    /**
     * Следующие карточки блока для того, кто их просит. Порция — первые по порядку из ещё не показанных: сколько бы состав ни менялся между нажатиями, запись не
     * повторится и не пропадёт.
     *
     * @param list<int> $shown номера уже показанных записей из запроса
     * @param int $portions сколько порций сразу: больше одной — возврат на страницу
     * @return Portion|null null — страница устарела: шаблон другой, или открытого на ней больше нет
     */
    public function portion(MoreKey $key, array $shown, int $portions = 1): ?Portion
    {
        $site = \Yii::$app->skeeks->site;
        $cache = new BlockCache($this->cache(), $this->cacheDuration);
        $page = $key->page === null ? CurrentPage::none() : CurrentPage::restore($key->page, new SourceContext($site, $cache, [], CurrentPage::none()));
        if (!$page || !Period::isOpen($key->attributes['from'] ?? null, $key->attributes['until'] ?? null, $this->at ?? time())) {
            return null;
        }
        $this->opened = $page;
        $type = $key->attributes['type'];
        $source = $this->source($type);
        $context = new SourceContext($site, $cache, null, $page);
        [$params, $pageKey] = self::atPage($source, $this->params($source, $key->attributes), $context);
        $views = $this->views($site);
        $code = $key->attributes['view'] ?? $views->placed($type, $source->placeScopes($params, $context));
        try {
            $view = $code === null ? null : $views->published($code, $type);
        } catch (BlockError) { // шаблон сняли
            return null;
        }
        $facts = $view ? $this->facts($view, $source, $site, $cache, $page) : null;
        if (!$facts || !isset($facts['parts']['more']) || !$source instanceof PagedSource || !hash_equals(self::moreMark($view, $facts), $key->mark)) {
            return null;
        }
        unset($params[self::MIN_ITEMS]);
        ksort($params);
        $listParts = ListParts::plan($facts['parts'], $source, $params, $context);
        $context = new SourceContext($site, $cache, [...$facts['uses'], ...$listParts->uses], $page, new LinkLimits($this->maxLinksInField, $this->maxPageLinks, $this->pageLinks));
        $rule = $context->ruleOf($source, $params);
        $signed = $source instanceof SignedSource ? $source : null;
        $tags = $rule ? [...$rule->tags, DataTags::site(), $site->getCacheTag(), ...($facts['logo'] ? [DataTags::files(), DataTags::theme((int) $site->id)] : [])] : [];

        $all = $this->moreIds($source, $type, $params, $rule, $tags, $pageKey, $context);
        // Номера из запроса только отсекают показанное. Чужой, скрытый и выдуманный не значат ничего: в списке этого посетителя их нет.
        $shown = array_values(array_intersect($all, $shown));
        $offset = count($shown);
        $want = min($params['limit'] * $portions, self::MORE_ITEMS - $offset);
        $rest = array_values(array_diff($all, $shown));
        $ids = [];
        // Перечень живёт до $listDuration, поэтому проданное с тех пор отсеивается, а на его место встаёт следующее.
        while ($rest && count($ids) < $want) {
            $next = array_splice($rest, 0, $want - count($ids));
            array_push($ids, ...($signed ? array_values(array_intersect($next, $signed->visible($next, ['limit' => self::MORE_ITEMS + 1] + $params, $context))) : $next));
        }
        if (!$ids) {
            return new Portion;
        }
        $isMore = $rest && $offset + count($ids) < self::MORE_ITEMS;
        // Хранится только порция, которую попросит всякий, кто просто нажимает кнопку. Иначе перечни из запроса раздули бы кеш.
        $isKept = $rule && $offset && $offset % $params['limit'] === 0 && ($portions === 1 || $offset === $params['limit']) && $shown === array_slice($all, 0, $offset);
        $variables = $this->variables($facts, $page, $context);
        $entry = $this->moreEntry($view, $source, $ids, $params, $isKept ? ['more', (int) $site->id, $type, $view['version'], $facts['fragments'], $params, $pageKey, $rule->variant, $ids, $offset, (bool) $isMore, ...self::look($variables, $facts)] : null, $tags, $variables, $facts, $context, $listParts, $offset, (bool) $isMore);

        return new Portion($this->join($this->fill($entry['parts'], $source, $context), $this->maxDepth + 1), $entry['count'], (bool) $isMore, $entry['added']);
    }

    /** Номера записей блока по порядку, до предела «Показать ещё»: один перечень на все порции. @return list<int> */
    private function moreIds(PagedSource $source, string $type, array $params, ?CacheRule $rule, array $tags, string $pageKey, SourceContext $context): array
    {
        $cache = $context->cache;
        $key = $rule ? ['more-ids', (int) $context->site->id, $type, array_diff_key($params, ['limit' => 1]), $rule->variant, $pageKey] : null;
        $ids = $key ? $cache->get($key) : false;
        if ($ids === false) {
            $dependency = $key ? $cache->depend([...$tags, DataTags::schema()]) : null;
            $ids = $source->ids(['limit' => self::MORE_ITEMS + 1] + $params, $context);
            $until = min(time() + ($source instanceof SignedSource ? $this->listDuration : $this->cacheDuration), ContentRecords::nextChange($context) ?? PHP_INT_MAX);
            $key and $cache->set($key, $ids, $dependency, $until);
        }

        return $ids;
    }

    /**
     * Карточки порции — по тем же правилам, что и блок: метки, подпись, вид посетителя. Ключа нет — собираются заново и не хранятся.
     *
     * @return array{parts: list<string|ElementPlace>, count: int, added: array}
     */
    private function moreEntry(array $view, SourceInterface&PagedSource $source, array $ids, array $params, ?array $key, array $tags, array $variables, array $facts, SourceContext $context, ListParts $listParts, int $offset, bool $isMore): array
    {
        $cache = $context->cache;
        $signed = $source instanceof SignedSource ? $source : null;
        $variant = $key ? $context->ruleOf($source, $params)?->variant : null;
        $entry = $key ? $cache->get($key) : false;
        if ($entry && (!$signed || $entry['signature'] === $signed->signature($ids, $params, $context))) {
            return $entry;
        }
        $make = fn () => $this->makePortion($view, $source, $ids, $params, $variables, $facts, $context, $listParts, $offset, $isMore);
        if (!$key) {
            return $make();
        }
        $dependency = $cache->depend($tags);
        $entry = null;
        if ($signed) {
            $signed->prepare($params, $context);
            $work = function () use ($signed, $variant, $ids, $params, $context, $make, &$entry) {
                $signature = $context->ruleOf($signed, $params)?->variant === $variant ? $signed->signature($ids, $params, $context) : null;
                $signature === null or $entry = $make() + ['signature' => $signature];
            };
            $this->isolated || $this->drafts ? $work() : Snapshot::run(\Yii::$app->db, $cache, $work);
            $isSame = true;
        } else {
            $entry = $make();
            $isSame = $context->ruleOf($source, $params)?->variant === $variant;
        }
        $entry && $isSame && !$context->incomplete and $cache->set($key, $entry, $dependency, until: $entry['until']);

        return $entry ?? $make();
    }

    private function makePortion(array $view, PagedSource $source, array $ids, array $params, array $variables, array $facts, SourceContext $context, ListParts $listParts, int $offset, bool $isMore): array
    {
        $parts = $this->text($view, $context->site);
        $this->engine($context->site, $parts);
        $this->moreEngine ??= new LiquidEngine($this->fragments, $this->whole($this->pageLimits), array_values($this->elements()));
        $blocks = TemplateBlocks::extract($parts['item'], $this->mark);
        if ($blocks->blocks) {
            throw new BlockError('part.more.block', 'В карточке стоит блок <sx-block>: в порции его не бывает');
        }
        $template = self::template($view['code'], $blocks->source, 'item', $source->type($params, $context));
        $variables = self::withLogos($variables, $facts, $context);
        $list = $source->loadIds($ids, $params, $context);
        $count = count($list->items);
        $budget = new Budget($this->whole($this->pageLimits), $this->page);
        $host = new BlockHost($context, $source instanceof ElementSource ? $source::elements() : [], $this->mark);
        $notices = $fragments = $cards = [];
        foreach ($list->items as $i => $item) {
            $loop = ['index' => $offset + $i + 1, 'first' => false, 'last' => !$isMore && $i === $count - 1, 'count' => $offset + $count];
            $cards[] = self::marked(self::rendered($this->moreEngine->render($template, ['item' => $item, 'loop' => $loop] + $variables, $host, $budget), $notices, $fragments), $list, $i);
        }
        $until = min($context->until() ?? PHP_INT_MAX, $list->until ?? PHP_INT_MAX);

        return ['parts' => self::elementPlaces([implode("\n", $cards)], $host), 'count' => $count, 'added' => $listParts->added($list), 'until' => $until === PHP_INT_MAX ? null : $until];
    }

    /** Считать отдельно незачем: выведено меньше предела — это и есть все, вместе с пропущенными. Не вывелось ничего — пропустили, может быть, больше, чем есть. */
    private static function isWhole(SourceInterface $source, array $params, array $facts, int $count): bool
    {
        return !$facts['total'] || !$source instanceof CountedSource || $count < ($params['limit'] ?? PHP_INT_MAX) && ($count || !($params['skip'] ?? 0));
    }

    private function addFiles(ViewStore $views, array $css, array $js): void
    {
        foreach ($css as [$order, $name, $viewId, $versionId]) {
            $this->stylesheets->add($order, $name, fn () => $views->parts($viewId, $versionId)['css']);
        }
        foreach ($js as [$order, $name, $viewId, $versionId]) {
            $this->script->add($order, $name, $viewId, $versionId);
        }
    }

    /**
     * Стили и скрипты выведенного шаблона и его фрагментов.
     *
     * @param list<string> $fragments
     * @return array{0: list<array>, 1: list<array>} по [порядок, имя, шаблон, редакция]
     */
    private function files(array $view, array $parts, array $fragments, CmsSite $site): array
    {
        $css = [];
        $pointers = $this->views($site)->fragments();
        foreach ($fragments as $code) {
            $text = $this->fragments->css($code);
            if (trim($text) !== '' && isset($pointers[$code])) {
                $css[] = [Stylesheets::FRAGMENT, Stylesheets::fileName($code, $pointers[$code]['version'], $text), $pointers[$code]['id'], $pointers[$code]['version']];
            }
        }
        if (trim($parts['css']) !== '') {
            $css[] = [Stylesheets::VIEW, Stylesheets::fileName($view['code'], $view['version'], $parts['css']), $view['id'], $view['version']];
        }

        $js = [];
        foreach ($fragments as $code) {
            if (isset($pointers[$code]) && trim($this->fragments->js($code)) !== '') {
                $js[] = [PageScript::FRAGMENT, $code, $pointers[$code]['id'], $pointers[$code]['version']];
            }
        }
        if (trim($parts['js']) !== '') {
            $js[] = [PageScript::VIEW, $view['code'], $view['id'], $view['version']];
        }

        return [$css, $js];
    }

    /**
     * В разметке для поисковиков — только то, что посетитель видит в этом элементе.
     *
     * @param string $visible его видимый текст
     * @param array{question: string, answers: list<string>} $candidate
     * @return array{question: string, answer: string}|null
     */
    private static function question(array $candidate, string $visible, SourceContext $context): ?array
    {
        $question = VisibleText::plain($candidate['question']);
        $answers = array_values(array_filter(array_map(VisibleText::of(...), $candidate['answers']), fn ($answer) => $answer !== ''));
        $answer = $question === '' ? null : VisibleText::answer($visible, $question, $answers);
        if ($answer === null) {
            $context->notice('schema.answer', 'Вопрос «'.mb_substr($question, 0, 80).'» в разметку не вошёл: '.($answers ? 'вопроса или полного ответа нет в том, что вывел шаблон' : 'у записи нет ответа'));

            return null;
        }

        return ['question' => $question, 'answer' => $answer];
    }

    /** Предел страницы исчерпан: ошибки и пропуски дальше — не от самого блока. */
    private function pageIsFull(): bool
    {
        return $this->page->isFull();
    }

    /** @return array<string, string> текст редакции: за показ он нужен не один раз */
    private function text(array $view, CmsSite $site): array
    {
        if (!isset($this->texts[$view['version']])) {
            // Не готов один блок — обычно не готовы и соседи: тексты всех названных шаблонов читаются одним запросом.
            $this->texts += $this->views($site)->texts([$view['version'] => $view['id']] + $this->named, array_keys($this->texts));
            $this->named = [];
        }

        return $this->texts[$view['version']] ?? throw new BlockError('view.version', 'Редакции шаблона нет');
    }

    /**
     * Обёртка вокруг элементов. Элементы на время показа обёртки заменяет метка: так видно, внутри какого тега они лежат.
     *
     * @param list<string|BlockTag> $inner
     * @param PageHost|null $places в обёртке стоят готовые части
     * @param callable(string): ?PartHtml $part
     * @return list<string|BlockTag|PartHtml>
     */
    private function wrap(array $view, string $wrapper, array $inner, int $count, int $total, callable $run, Budget $budget, ?PageHost $places, callable $part): array
    {
        $place = "<sx-{$this->mark}-items></sx-{$this->mark}-items>";
        $attributes = ['data-sx-block' => $view['source'].':'.$view['code']];
        if (trim($wrapper) === '') {
            $html = $place;
            $blocks = TemplateBlocks::extract('', $this->mark);
        } else {
            $blocks = TemplateBlocks::extract($wrapper, $this->mark);
            $html = trim($run(self::template($view['code'], $blocks->source, 'wrapper'), ['items' => $place, 'count' => $count, 'total' => $total], $places));
        }
        $times = substr_count($html, $place);
        $size = array_sum(array_map(fn ($part) => is_string($part) ? strlen($part) : 0, $inner));
        for ($i = 1; $i < $times; $i++) { // сами элементы уже посчитаны
            $budget->bytes($size);
        }
        $marked = Markup::markParent($html, $place, ['data-sx-list' => '']);
        $html = Markup::mark($marked ?? $html, $attributes, $marked === null ? ['data-sx-list' => ''] : []);

        $result = [];
        foreach (explode($place, $html) as $i => $piece) {
            array_push($result, ...($i ? $inner : []), ...$blocks->split($piece));
        }
        if ($places) {
            $pieces = $result;
            $result = [];
            foreach ($pieces as $piece) {
                foreach (is_string($piece) ? $places->split($piece) : [$piece] as $one) {
                    $one = $one instanceof PagePart ? $part($one->name) : $one;
                    $one instanceof PartHtml and $budget->bytes(strlen($one->html));
                    $one === null || $one === '' or $result[] = $one;
                }
            }
        }

        return self::glue($result);
    }

    /**
     * Проверка шаблона до публикации.
     *
     * @param array<string, string> $parts wrapper, item, empty, css, js
     * @param array<string, string> $attributes параметры блока, если шаблон делают под определённые данные
     * @param array<string, array{text: string, params: array<string, string>}> $drafts фрагменты вместо опубликованных
     * @return list<Issue>
     */
    public function checkParts(string $sourceCode, array $parts, array $attributes = [], array $drafts = []): array
    {
        $source = $this->source($sourceCode);
        $context = $this->plainContext();
        $params = $attributes ? $this->params($source, $attributes + ['type' => $sourceCode]) : null;
        $issues = $this->checkFiles($parts);
        $isBare = false;
        $engine = $this->checkEngine($parts, $drafts);
        foreach (['item', 'wrapper', 'empty'] as $part) {
            if (trim($parts[$part] ?? '') === '') {
                continue;
            }
            $hasParts = $part === 'wrapper' && ListParts::isIn($parts[$part]);
            try {
                $blocks = TemplateBlocks::extract($parts[$part], $this->mark);
                $check = ($hasParts ? $this->checkEngine($parts, $drafts, BlockPartTag::class) : $engine)->check(self::template('', $blocks->source, $part, $part === 'item' ? $source->type($params, $context) : null));
                array_push($issues, ...($part === 'item' ? $this->elementIssues($parts[$part], $parts, $check, $source->type(null, $context)->name) : $check->issues));
                if ($part === 'wrapper' && $check->ok() && !in_array('items', $check->uses, true)) {
                    $isBare = !$hasParts && array_intersect(['count', 'total'], $check->uses);
                    $isBare or $issues[] = new Issue('view.items', 'Обёртка не выводит ни элементы {{ items }}, ни их число: {{ count }} или {{ total }}', $part);
                }
                $problems = $hasParts ? ListParts::problems($check->partArgs, $source, $params, $context) : [];
                isset($check->partArgs['more']) and array_push($problems, ...ListParts::moreProblems($parts, str_contains($parts['item'] ?? '', '<'.AuthorHtml::TAG)));
                foreach ($problems as $problem) {
                    $issues[] = new Issue($problem[0], $problem[1], $part);
                }
                // Незакрытый тег обёртки увёл бы карту или кнопки в чужое место страницы. Обёртки без частей судят как раньше.
                foreach ($hasParts && $check->ok() ? $check->samples : [] as $sample) {
                    $error = (new SectionHtml($this->sampled($sample, $blocks), false))->error;
                    $error and $issues[] = new Issue($error[0], $error[1], $part, $error[2]);
                }
                foreach ($blocks->blocks as $i => $tag) {
                    $error = $this->checkTag($tag) ?? $this->placeError($tag, $part, $blocks->inForm[$i]);
                    $error and $issues[] = new Issue($error[0], $error[1].': '.mb_substr($tag->source, 0, 120), $part, self::lineOf($parts[$part], $tag->source));
                }
            } catch (TemplateError|BlockError $error) {
                $issues[] = new Issue($error->issueCode, $error->getMessage(), $part, $error instanceof TemplateError ? $error->lineNumber : null);
            }
        }
        if (trim($parts['item'] ?? '') === '' && !$isBare) {
            array_unshift($issues, new Issue('view.item', 'Нет вида элемента', 'item'));
        }

        return $issues;
    }

    /**
     * Чего списку темы мало в верном шаблоне блока: карточка есть, блоков в ней нет, каждый тег закрыт — незакрытый сдвинул бы весь каталог.
     *
     * @return list<Issue>
     */
    public function checkCard(string $sourceCode, array $parts): array
    {
        $item = (string) ($parts['item'] ?? '');
        if (trim($item) === '') {
            return [new Issue('list.item', 'Для списков магазина нужен вид одного элемента', 'item')];
        }
        $blocks = TemplateBlocks::extract($item, $this->mark);
        if ($blocks->blocks) {
            return [new Issue('list.block', 'В карточке для списков магазина блоков <sx-block> не бывает: он считался бы у каждого товара', 'item', self::lineOf($item, $blocks->blocks[0]->source))];
        }
        $check = $this->checkEngine($parts, [])->check(self::template('', $item, 'item', $this->source($sourceCode)->type(null, $this->plainContext())));
        foreach ($check->samples as $sample) {
            if ($error = (new SectionHtml($sample, false))->error) {
                return [new Issue($error[0], $error[1], 'item', $error[2])];
            }
        }

        return [];
    }

    /**
     * Проверка шаблона страницы записи. Разметка обязана быть законченной: незакрытый тег сломал бы подвал, и вместо каждой страницы вышла бы штатная.
     *
     * @param list<int|null> $contentIds виды содержимого, записи которых он показывает; null — вид ещё не выбран, поля берутся у всех
     * @param array<string, array{text: string, params: array<string, string>}> $drafts
     * @param string $of код источника: чьи это страницы
     * @return list<Issue>
     */
    public function checkPage(array $parts, array $contentIds = [null], array $drafts = [], string $of = 'content'): array
    {
        $owner = $this->pageSource($of) ?? throw new BlockError('view.source', PlaceStore::noPages($of));
        $checks = [];
        $issues = $this->checkWhole($parts, function (string $source) use ($parts, $contentIds, $drafts, $of, &$checks) {
            return $checks = $this->pageChecks($parts, $source, $contentIds, $drafts, $of);
        }, $contentIds ?: [null], $of);

        return $checks && $checks[0]->parsed ? [...$issues, ...$owner->pageProblems($checks[0], $this->views()->places()->theme())] : $issues;
    }

    /**
     * Проверка шаблона шапки (header) или подвала (footer): законченный HTML сам по себе, готовые части, разделы меню.
     *
     * @param array<string, array{text: string, params: array<string, string>}> $drafts
     * @return list<Issue>
     */
    public function checkArea(string $area, array $parts, array $drafts = []): array
    {
        $issues = [];
        $all = $this->checkWhole($parts, function (string $source) use ($parts, $drafts, &$issues) {
            $check = $this->areaCheck($parts, $source, $drafts);
            foreach ($check->partArgs as $name => $places) {
                foreach ($places as $args) {
                    $problem = AreaPart::problem($name, $args, (int) \Yii::$app->skeeks->site->id);
                    $problem === null or $issues[] = new Issue('part.argument', "Часть «{$name}», параметр «root»: $problem", 'item');
                }
            }

            return [$check];
        });
        $count = count($this->templateTags(['item' => (string) ($parts['item'] ?? '')]));
        if ($count > $this->maxAreaBlocks) {
            $issues[] = new Issue('limit.blocks', "Блоков $count, а в шапке и в подвале можно не больше {$this->maxAreaBlocks}", 'item');
        }

        return [...$all, ...$issues];
    }

    /** Один движок на проверку, советы и состав: черновик не должен запомниться как опубликованный. */
    private function areaCheck(array $parts, string $source, array $drafts = []): CheckResult
    {
        return $this->checkEngine($parts, $drafts, AreaPartTag::class)->check(self::areaTemplate('', $source));
    }

    /**
     * Что стоит поправить в шаблоне шапки или подвала, хотя работать он будет и так.
     *
     * @return list<Issue>
     */
    public function areaAdvice(string $area, array $parts): array
    {
        try {
            $blocks = TemplateBlocks::extract((string) ($parts['item'] ?? ''), $this->mark);
            $check = $this->areaCheck($parts, $blocks->source);
        } catch (TemplateError|BlockError) {
            return []; // об ошибке скажет проверка
        }

        return $check->parsed ? (new AreaAdvice($area, (string) $parts['item'], $check, $blocks->blocks, $this->views(), $this->plainContext()))->issues() : [];
    }

    /** @param callable(string): list<CheckResult> $checks получает текст, в котором вместо блоков стоят метки @param list<int|null> $contentIds @param string|null $of чьи это страницы; null — шапка и подвал: они стоят на любых @return list<Issue> */
    private function checkWhole(array $parts, callable $checks, array $contentIds = [], ?string $of = null): array
    {
        $issues = $this->checkFiles($parts);
        $text = (string) ($parts['item'] ?? '');
        if (trim($text) === '') {
            return [...$issues, new Issue('view.item', 'Шаблон пустой', 'item')];
        }
        try {
            $blocks = TemplateBlocks::extract($text, $this->mark);
            $broken = false;
            foreach ($checks($blocks->source) as $check) {
                array_push($issues, ...$check->issues);
                $broken = $broken || !$check->parsed || array_filter($check->issues, fn (Issue $issue) => str_starts_with($issue->code, 'html.'));
                foreach ($broken ? [] : $check->samples as $sample) {
                    // Ошибка та же, что у секций: тег закрывается там же, где открыт.
                    $error = (new SectionHtml($this->sampled($sample, $blocks)))->error;
                    $error and $issues[] = new Issue($error[0], $error[1], 'item', $error[2]);
                }
            }
            foreach ($blocks->blocks as $tag) {
                $error = $this->checkTag($tag, $contentIds) ?? ($of === null ? null : $this->currentProblem($tag, $of));
                $error and $issues[] = new Issue($error[0], $error[1].': '.mb_substr($tag->source, 0, 120), 'item', self::lineOf($text, $tag->source));
            }
        } catch (TemplateError|BlockError $error) {
            $issues[] = new Issue($error->issueCode, $error->getMessage(), 'item', $error instanceof TemplateError ? $error->lineNumber : null);
        }
        $unique = [];
        foreach ($issues as $issue) {
            $unique[(string) $issue] ??= $issue;
        }

        return array_values($unique);
    }

    /** Образец разметки, где на местах блоков — теги, которые они выведут. */
    private function sampled(string $sample, TemplateBlocks $blocks): string
    {
        return Pcre::replaceCallback("~<sx-{$this->mark}-(\\d+)(\\s*)></sx-{$this->mark}-\\d+>~", fn ($m) => ($this->sampleOf($blocks->blocks[(int) $m[1]]) ?: HtmlSamples::PLACE).$m[2], $sample);
    }

    /** @return list<CheckResult> по одному на вид содержимого */
    private function pageChecks(array $parts, string $source, array $contentIds, array $drafts, string $of): array
    {
        $owner = $this->pageSource($of) ?? throw new BlockError('view.source', PlaceStore::noPages($of));
        $engine = $this->checkEngine($parts, $drafts, $owner->partTag());

        return array_map(fn ($contentId) => $engine->check(self::pageTemplate('', $source, $owner, $contentId, $this->plainContext())), $contentIds ?: [null]);
    }

    /** @return list<string> готовые части, стоящие в шаблоне страницы */
    public function pageParts(array $parts, string $of = 'content'): array
    {
        try {
            return $this->pageChecks($parts, TemplateBlocks::extract((string) ($parts['item'] ?? ''), $this->mark)->source, [null], [], $of)[0]->parts;
        } catch (TemplateError|BlockError) {
            return [];
        }
    }

    /**
     * Что стоит поправить в шаблоне страницы, хотя работать он будет и так.
     *
     * @return list<Issue>
     */
    public function pageAdvice(array $parts, string $of = 'content'): array
    {
        try {
            $check = $this->pageChecks($parts, TemplateBlocks::extract((string) ($parts['item'] ?? ''), $this->mark)->source, [null], [], $of)[0];
        } catch (TemplateError|BlockError) {
            return []; // об ошибке скажет проверка
        }
        $advice = [];
        if (in_array('item.text', $check->raw, true)) {
            $advice[] = new Issue('page.text', 'item.text через raw выводится очищенным: без блоков, кнопок, форм и скриптов. Текст как на штатной странице — {% part "text" %}', 'item');
        }

        return [...$advice, ...$this->pageSource($of)->pageAdvice($check)];
    }

    /**
     * Что не так с самим блоком: источник, параметры, срок.
     *
     * @param list<int|null> $contentIds в шаблоне страницы — виды содержимого, записи которых на ней открыты
     * @return array{0: string, 1: string}|null
     */
    private function checkTag(BlockTag $tag, array $contentIds = []): ?array
    {
        try {
            $source = $this->anySource($tag->attributes['type'] ?? throw new BlockError('param.missing', 'У блока нет параметра type'));
            $params = $this->params($source, $tag->attributes);
            foreach ($source instanceof PageParams ? $contentIds : [] as $contentId) {
                $source->assertPage($params, $contentId, $this->plainContext());
            }
            Period::isOpen($tag->attributes['from'] ?? null, $tag->attributes['until'] ?? null, 0);
            $source instanceof CheckedParams and $source->check($params, $this->plainContext());
            if ($source instanceof HtmlSourceInterface) {
                $source->check($params, $this->plainContext());
            } elseif (($listParts = $this->listParts($tag, $source)) !== null) {
                self::assertWide($source, $params, $listParts);
                foreach ($listParts ? ListParts::problems(array_map(fn ($args) => [$args], $listParts), $source, $params, $this->plainContext()) : [] as $problem) {
                    return $problem;
                }
            }
        } catch (BlockError $error) {
            return [$error->issueCode, $error->getMessage()];
        }

        return null;
    }

    /** Готовые части в обёртке шаблона этого блока; null — какой шаблон, неизвестно или с ним самим что-то не так. @return array<string, array<string, string>>|null */
    private function listParts(BlockTag $tag, SourceInterface $source): ?array
    {
        if (!isset($tag->attributes['view'])) {
            return null;
        }
        try {
            $site = \Yii::$app->skeeks->site;
            $context = $this->plainContext();

            return $this->facts($this->views()->published($tag->attributes['view'], $tag->attributes['type']), $source, $site, $context->cache, $context->page)['parts'] ?? [];
        } catch (BlockError|TemplateError) {
            return null;
        }
    }

    /**
     * Советы к параметрам блока и к списку с картой или выбором: чего не хватает карте и все ли записи вошли.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function listAdvice(BlockTag $tag, SourceInterface $source): array
    {
        if ($source instanceof CheckedParams) {
            $checked = $source->check($this->params($source, $tag->attributes), $this->plainContext());
        }
        $advice = $checked ?? [];
        $listParts = $this->listParts($tag, $source);
        if (!$listParts) {
            return $advice;
        }
        $advice = isset($listParts['map']) ? array_filter([...$advice, ListParts::mapProblem()]) : $advice;
        $params = $this->params($source, $tag->attributes);
        $values = array_merge(...array_map(fn ($value) => (array) $value, array_values($params)));
        if (isset($listParts['more'])) {
            $total = $source instanceof CountedSource && !array_intersect(['current', 'same'], $values) ? $source->total($params, $this->plainContext()) - ($params['skip'] ?? 0) : 0;
            $total > self::MORE_ITEMS and $advice[] = ['part.more.limit', "Подходит записей: $total, а «Показать ещё» откроет ".self::MORE_ITEMS.': дальше кнопка пропадёт. Дайте рядом ссылку на раздел со всем списком или отберите записи параметрами блока'];

            return array_values($advice);
        }
        // Отбор по открытой странице до показа не сосчитать.
        if (($source instanceof ContentSource || $source instanceof SectionSource) && !in_array('current', $values, true) && !in_array('same', $values, true)) {
            $total = $source->total($params, $this->plainContext()) - ($params['skip'] ?? 0);
            $total > $params['limit'] and $advice[] = ['part.more', "Подходит записей: $total, а выводится {$params['limit']}: посетитель выбирает только из выведенных. Увеличьте limit (до {$source->params()['limit']->wide}) или отберите записи параметрами блока"];
        }

        return array_values($advice);
    }

    /** Готовый HTML ставится в обёртку: в карточке он повторился бы у каждой записи. @return array{0: string, 1: string}|null */
    private function placeError(BlockTag $tag, string $part, bool $inForm): ?array
    {
        $isHtml = $this->anySource($tag->attributes['type']) instanceof HtmlSourceInterface;

        return match (true) {
            $isHtml && $part === 'item' => ['block.place', 'Этот блок ставится в обёртку шаблона или рядом со списком: в карточке он вышел бы у каждой записи'],
            $isHtml && $part === 'empty' => ['block.place', 'Этот блок ставится в обёртку шаблона или рядом со списком, а не вместо пустого списка'],
            $inForm && stripos($this->sampleOf($tag), '<form') !== false => ['html.nested', self::NESTED],
            default => null,
        };
    }

    /** Теги, которые выведет блок: сам или готовый HTML в обёртке его шаблона. Пусто — ничего особенного. */
    private function sampleOf(BlockTag $tag, bool $isInner = false): string
    {
        try {
            $source = $this->anySource($tag->attributes['type'] ?? '');
            if ($source instanceof HtmlSourceInterface) {
                return $source->sample();
            }
            if (!$isInner && isset($tag->attributes['view'])) {
                $view = $this->views()->published($tag->attributes['view'], $tag->attributes['type']);
                foreach (TemplateBlocks::extract($this->text($view, \Yii::$app->skeeks->site)['wrapper'], $this->mark)->blocks as $inner) {
                    if ($sample = $this->sampleOf($inner, true)) {
                        return $sample;
                    }
                }
            }
        } catch (BlockError|TemplateError) {
            // О самом блоке скажет его проверка.
        }

        return '';
    }

    /**
     * Блоки, с которыми текст опубликовать нельзя: форма внутри формы.
     *
     * @return list<Issue>
     */
    public function textErrors(string $html, string $name): array
    {
        if (stripos($html, '<form') === false || stripos($html, '<'.AuthorHtml::TAG) === false) {
            return [];
        }
        $errors = [];
        $open = false;
        foreach (AuthorHtml::split($html) as $part) {
            if (is_string($part)) {
                $open = OpenForm::after($part, $open);
            } elseif ($open && stripos($this->sampleOf($part), '<form') !== false) {
                $errors[] = new Issue('html.nested', self::NESTED.': '.mb_substr($part->source, 0, 120), $name, self::lineOf($html, $part->source));
            }
        }

        return $errors;
    }

    /**
     * Советы к блокам с готовым HTML и к спискам с картой или выбором: публикации они не мешают.
     *
     * @param list<BlockTag> $tags
     * @return list<Issue>
     */
    private function htmlAdvice(array $tags, string $name, string $text): array
    {
        $advice = [];
        foreach ($tags as $tag) {
            try {
                $source = $this->anySource($tag->attributes['type'] ?? '');
                foreach ($source instanceof HtmlSourceInterface ? $source->check($this->params($source, $tag->attributes), $this->plainContext()) : $this->listAdvice($tag, $source) as [$code, $message]) {
                    $advice[] = new Issue($code, $message, $name, self::lineOf($text, $tag->source));
                }
            } catch (BlockError) {
                // Об ошибке скажет проверка.
            }
        }

        return $advice;
    }

    /** Советы к блокам шаблона, каким бы он ни был. @return list<Issue> */
    public function blockAdvice(array $parts): array
    {
        $advice = [];
        $wrapper = (string) ($parts['wrapper'] ?? '');
        if (ListParts::isIn($wrapper) && Pcre::match('~\{%-?\s*part\s*["\']map~', $wrapper) && ($problem = ListParts::mapProblem())) {
            $advice[] = new Issue($problem[0], $problem[1], 'wrapper');
        }
        foreach (['item', 'wrapper'] as $part) {
            array_push($advice, ...$this->htmlAdvice($this->templateTags([$part => $parts[$part] ?? '']), $part, (string) ($parts[$part] ?? '')));
        }

        return $advice;
    }

    private static function lineOf(string $text, string $piece): ?int
    {
        $at = $piece === '' ? false : strpos($text, $piece);

        return $at === false ? null : substr_count($text, "\n", 0, $at) + 1;
    }

    /** @return array{0: string, 1: string}|null */
    private function viewProblem(BlockTag $tag): ?array
    {
        try {
            isset($tag->attributes['view']) and $this->views()->published($tag->attributes['view'], $tag->attributes['type']);
        } catch (BlockError $error) {
            return [$error->issueCode, $error->getMessage()];
        }

        return null;
    }

    /**
     * Блоки в тексте страницы: то, из-за чего посетитель увидел бы запасной текст.
     *
     * @return list<Issue>
     */
    public function checkText(string $html, string $name): array
    {
        $issues = [];
        foreach (AuthorHtml::split($html) as $part) {
            if (!$part instanceof BlockTag) {
                continue;
            }
            $error = $this->checkTag($part);
            $error or array_push($issues, ...$this->htmlAdvice([$part], $name, $html));
            $error ??= $this->viewProblem($part);
            $error and $issues[] = new Issue($error[0], $error[1].': '.mb_substr($part->source, 0, 120), $name, self::lineOf($html, $part->source));
        }

        return $issues;
    }

    /** @return list<BlockTag> блоки, стоящие в тексте страницы */
    public static function tagsOf(string $html): array
    {
        return array_values(array_filter(AuthorHtml::split($html), fn ($part) => $part instanceof BlockTag));
    }

    /** @return list<BlockTag> блоки, стоящие в шаблоне */
    public function templateTags(array $parts): array
    {
        $tags = [];
        foreach (['item', 'wrapper', 'empty'] as $part) {
            try {
                array_push($tags, ...TemplateBlocks::extract((string) ($parts[$part] ?? ''), $this->mark)->blocks);
            } catch (TemplateError) {
                // Шаблон с такой ошибкой не публикуется.
            }
        }

        return $tags;
    }

    /**
     * Проверка фрагмента: текст, параметры, стили.
     *
     * @param array<string, string> $parts item, css, js
     * @param array<string, string> $params имя => вид
     * @return list<Issue>
     */
    public function checkFragment(string $code, array $parts, array $params, array $drafts = []): array
    {
        $issues = $this->checkFiles($parts);
        $text = (string) ($parts['item'] ?? '');
        if (trim($text) === '') {
            $issues[] = new Issue('view.item', 'Фрагмент пустой', $code);
        }
        // Сам он тоже в наборе: иначе фрагмент, который вставляет себя, нашёл бы прежнюю редакцию.
        $drafts += [$code => ['text' => $text, 'params' => $params]];
        try {
            $types = SiteFragments::types($params, $this, $this->plainContext());
            if (stripos($text, '<'.AuthorHtml::TAG) !== false) {
                throw new TemplateError('fragment.block', 'Блок во фрагменте не ставится: блоки ставятся в шаблоне, а во фрагмент передают готовые значения');
            }
            $check = $this->checkEngine($parts, $drafts)->check(new Template($code, $text, $types));
            array_push($issues, ...$this->elementIssues($text, $parts, $check, ...array_map(fn (Type $type) => $type->name, array_values($types))));
        } catch (TemplateError|BlockError $error) {
            $issues[] = new Issue($error->issueCode, $error->getMessage(), $code);
        }

        return $issues;
    }

    /**
     * Замечания к виду записи, у которой есть рабочие элементы. Кнопку корзины пробуют сделать сами: атрибутом onclick или своим <button> — ошибка называет готовый тег.
     *
     * @param string|null ...$kinds виды записей, которые есть в шаблоне
     * @return list<Issue>
     */
    private function elementIssues(string $text, array $parts, CheckResult $check, ?string ...$kinds): array
    {
        $elements = array_filter($this->elements(), fn (string $element) => in_array($element::RECORD, $kinds, true));
        if (!$elements) {
            return $check->issues;
        }
        $hint = 'Готовые кнопки: '.implode('; ', array_map(fn (string $name, string $element) => $element::TITLE." — {% $name item %}", array_keys($elements), $elements));
        $issues = array_map(fn (Issue $issue) => in_array($issue->code, ['html.handler', 'element.record'], true) ? new Issue($issue->code, "{$issue->message}. $hint", $issue->template, $issue->line) : $issue, $check->issues);
        $template = $issues ? $issues[0]->template : 'item';
        $isScript = trim((string) ($parts['js'] ?? '')) !== '';
        // Кнопка, которую оживит чужой скрипт, помечена data-…; popover, dialog и отправка формы работают сами.
        foreach ($isScript ? [] : HtmlLexer::tokens($text) as $token) {
            if ($token['type'] === 'open' && $token['name'] === 'button' && !array_filter($token['attributes'], fn ($attribute) => Pcre::match('~^(data-.+|popovertarget|commandfor|formaction|form)$~', $attribute['name'])
                || $attribute['name'] === 'type' && strtolower(trim($attribute['value'])) === 'submit')) {
                $issues[] = new Issue('element.button', "Своя кнопка без скрипта ничего не делает. $hint. Кнопке, которую оживляет скрипт сайта, нужен атрибут data-…", $template, substr_count($text, "\n", 0, $token['start']) + 1);
                break;
            }
        }
        // Ссылка в ссылке: браузер закрыл бы внешнюю раньше времени, и карточка развалилась бы.
        foreach ($check->ok() ? $check->samples : [] as $sample) {
            $open = [];
            foreach (HtmlLexer::tokens($sample) as $token) {
                if (in_array($token['name'] ?? '', ['a', 'button', 'label'], true)) {
                    $token['type'] === 'open' ? $open[] = $token['name'] : array_pop($open);
                } elseif (($token['name'] ?? '') === 'sx-element' && $token['type'] === 'open' && $open) {
                    $issues[] = new Issue('element.nested', 'Готовая кнопка стоит внутри <'.end($open).'>: ссылка или кнопка в другой не работает. Закройте внешний тег раньше', $template);
                    break 2;
                }
            }
        }

        return $issues;
    }

    /**
     * Фрагменты, до которых доходит шаблон: по разобранному тексту, а не по его записи — движок понимает и render"код" без пробела.
     *
     * @param string|null $sourceCode null — это не карточка и не страница: что именно, говорит $purpose
     * @return list<string>
     */
    public function fragmentsOf(?string $sourceCode, array $parts, array $params = [], string $purpose = 'card'): array
    {
        if ($purpose === 'page' || $purpose === 'insert' || isset(PlaceStore::AREAS[$purpose])) {
            try {
                $source = TemplateBlocks::extract((string) ($parts['item'] ?? ''), $this->mark)->source;
                $check = $purpose === 'page' ? $this->pageChecks($parts, $source, [null], [], $sourceCode ?? 'content')[0] : ($purpose === 'insert' ? $this->insertCheck((string) $sourceCode, $parts, $source) : $this->areaCheck($parts, $source));
                if ($check->parsed) {
                    return $check->fragments;
                }
            } catch (TemplateError|BlockError) {
                // Остаётся запись.
            }

            return SiteFragments::named((string) ($parts['item'] ?? ''));
        }
        $found = [];
        foreach (['item', 'wrapper', 'empty'] as $part) {
            $text = $parts[$part] ?? '';
            if (trim($text) === '') {
                continue;
            }
            try {
                $template = $sourceCode === null
                    ? new Template('fragment', $text, SiteFragments::types($params, $this, $this->plainContext()))
                    : self::template('', TemplateBlocks::extract($text, $this->mark)->source, $part, $part === 'item' ? $this->source($sourceCode)->type(null, $this->plainContext()) : null);
                $check = $this->checkEngine($parts, [], $part === 'wrapper' && ListParts::isIn($text) ? BlockPartTag::class : null)->check($template);
                $names = $check->parsed ? $check->fragments : null;
            } catch (TemplateError|BlockError) {
                $names = null;
            }
            // Шаблон не разбирается: остаётся его запись.
            $found += array_fill_keys($names ?? SiteFragments::named($text), true);
        }

        return array_map('strval', array_keys($found));
    }

    /** @return list<Issue> */
    public function checkFiles(array $parts): array
    {
        $issues = array_map(fn ($error) => new Issue($error[0], $error[1], 'css', $error[2]), CssCheck::errors((string) ($parts['css'] ?? '')));
        $error = JsCheck::error((string) ($parts['js'] ?? ''));
        $error and $issues[] = new Issue($error[0], $error[1], 'js', $error[2]);

        return $issues;
    }

    /**
     * Отдельный движок: проверка черновика не должна запомнить его как опубликованный фрагмент.
     *
     * @param class-string<PartTag>|null $partTag какие готовые части есть: у страницы записи свои, у шапки и подвала свои, у карточки никаких
     */
    private function checkEngine(array $parts, array $drafts, ?string $partTag = null): TemplateEngine
    {
        $fragments = new SiteFragments($this, $this->views()->fragments(), $this->plainContext(), $drafts);
        $fragments->preload($parts['item'] ?? '', $parts['wrapper'] ?? '', $parts['empty'] ?? '');

        return new LiquidEngine($fragments, in_array($partTag, [null, BlockPartTag::class], true) ? $this->limits : $this->whole($partTag === AreaPartTag::class ? $this->areaLimits : $this->pageLimits), [...($partTag === null ? [] : [$partTag]), ...array_values($this->elements())], collect: true);
    }

    private function plainContext(): SourceContext
    {
        return new SourceContext(\Yii::$app->skeeks->site, new BlockCache($this->cache(), $this->cacheDuration));
    }

    /** Новая редакция опубликована: разобранное до неё больше не годится. */
    public function forgetTemplates(): void
    {
        $this->engine = $this->areaEngine = $this->wrapperEngine = $this->fragments = $this->inserts = null;
        $this->pageEngines = $this->insertPrints = $this->insertUses = $this->insertSites = [];
    }

    /** Описание источника: параметры и поля с подписями. */
    public function describe(string $sourceCode, array $attributes = []): array
    {
        $source = $this->anySource($sourceCode);
        $context = $this->plainContext();
        $params = array_map(fn (Param $param) => ['title' => $param->title, 'kind' => $param->kind, 'values' => $param->values, 'default' => $param->default, 'required' => $param->required], $source->params());
        if ($source instanceof HtmlSourceInterface) {
            $attributes and $this->params($source, $attributes);

            return ['title' => $source->title(), 'params' => $params, 'fields' => []] + $source->offers($context);
        }
        $fields = function (Type $type, string $path = 'item') use (&$fields): array {
            $result = [];
            foreach ($type->names() as $name => $title) {
                $field = $type->fields()[$name];
                $result["$path.$name"] = trim($field->label().($field->kind === 'list' ? ' из: '.$field->item->label() : '').(($field->item ?? $field)->link ? ', связь' : '').($title === '' ? '' : ' — '.$title).($field->example === '' ? '' : ", например: {$field->example}"));
                $inner = $field->kind === 'list' ? $field->item : $field;
                // Вложенные разделы и пункты меню повторяют те же поля, а связанная запись — поля своего источника.
                if ($inner->isRecord() && !$inner->link && !($field->kind === 'list' && $inner->name === $type->name)) {
                    $result += $fields($inner, "$path.$name".($field->kind === 'list' ? '[]' : ''));
                }
            }

            return $result;
        };

        return [
            'title' => $source->title(),
            'params' => $params,
            'fields' => $fields($source->type($attributes ? $this->params($source, $attributes + ['type' => $sourceCode]) : null, $context)),
        ] + ($source instanceof ElementSource ? ['elements' => array_merge(...array_map(fn (string $element) => [$element::tagName() => ['title' => $element::TITLE,
            'tag' => '{% '.$element::tagName().' item'.implode('', array_map(fn ($name) => ", $name: \"…\"", $element::ARGS)).' %}']], $source::elements()))] : []);
    }

    /** @return array<string, mixed> */
    private function params(SourceInterface|HtmlSourceInterface $source, array $attributes): array
    {
        $isHtml = $source instanceof HtmlSourceInterface;
        if ($isHtml && isset($attributes['view'])) {
            throw new BlockError('param.view', 'У этого блока нет шаблона: он выводит готовый HTML. Уберите view, а вид задайте в CSS страницы');
        }
        $known = $source->params() + ($isHtml ? [] : [self::MIN_ITEMS => Param::int('Меньше стольких элементов — блок не выводится', 1, 60)]);
        $result = [];
        foreach ($attributes as $name => $text) {
            if (in_array($name, ['type', 'view', 'from', 'until'], true)) {
                continue;
            }
            $param = $known[$name] ?? null;
            foreach ($param ? [] : $known as $pattern => $family) {
                if (str_ends_with($pattern, '*') && str_starts_with($name, substr($pattern, 0, -1)) && strlen($name) >= strlen($pattern)) {
                    $param = $family;
                }
            }
            if (!$param) { // молча пропустить опечатку в limit или filter — показать не то
                throw new BlockError('param.unknown', 'Параметра '.mb_substr(mb_scrub((string) $name), 0, 64).' нет, есть: '.implode(', ', array_keys($known)));
            }
            $result[$name] = $param->parse($name, $text);
        }
        foreach ($known as $name => $param) {
            if (!isset($result[$name])) {
                if ($param->required) {
                    throw new BlockError('param.missing', "Не указан параметр $name: {$param->title}");
                }
                if ($param->default !== null) {
                    $result[$name] = $param->default;
                }
            }
        }
        if (!$isHtml && isset($result['limit']) && $result[self::MIN_ITEMS] > $result['limit']) {
            throw new BlockError('param.value', self::MIN_ITEMS.' больше limit: блок не вывелся бы никогда');
        }

        return $result;
    }

    /**
     * Раздел, бренд и коллекция current заменяются номером сразу: страницам с одним и тем же достаётся общий кусок кеша. Остальные current
     * источник читает сам, а ключ тогда зависит от страницы.
     *
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private static function resolveCurrent(SourceInterface|HtmlSourceInterface $source, array $params, CurrentPage $page): array
    {
        $matters = false;
        foreach ($source->params() as $name => $param) {
            if ($param->kind === 'section' && ($params[$name] ?? null) === 'current') {
                $params[$name] = (string) ($page->section?->id ?? throw new BlockError('current.missing', "Параметр $name=\"current\": на этой странице нет открытого раздела"));
            } elseif ($param->pages && ($params[$name] ?? null) === 'current') {
                $params[$name] = $page->idOf($name) ?? throw new BlockError('current.missing', self::notOpened($name, $param));
            }
        }
        foreach ($params as $value) {
            $matters = $matters || $value === 'current' || (is_array($value) && in_array('current', $value, true));
        }

        return [$params, $matters];
    }

    /**
     * Параметры с тем, что открыто на странице, и то, чем эта страница отличается от других в ключе кеша.
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private static function atPage(SourceInterface|HtmlSourceInterface $source, array $params, SourceContext $context): array
    {
        [$params, $pageMatters] = self::resolveCurrent($source, $params, $context->page);
        // Страницы бренда и коллекции для ядра одинаковы: различает их пакет, которому они принадлежат.
        $pageKey = $pageMatters ? $context->page->key().':'.MoreLinks::page($context) : '';

        return [$source instanceof PageParams ? $source->resolve($params, $context) : $params, $pageKey];
    }

    /** От чего, кроме данных, зависит вид готового куска. */
    private static function look(array $variables, array $facts): array
    {
        // Данные страницы, а не её номер: переименовали раздел — кусок другой, а страницам с одним разделом он общий. Год — потому что со сменой года
        // прежний кусок уже неверен.
        return [array_diff_key($variables, ['site' => 1]), $facts['year'] ? $variables['site']['year'] : 0, \Yii::$app->language, self::address(), self::imaging()];
    }

    private static function notOpened(string $name, Param $param): string
    {
        return "Параметр $name=\"current\" называет открытую запись и работает только здесь: ".implode(', ', array_map(fn ($page) => PlaceStore::PAGES[$page][0] ?? $page, $param->pages));
    }

    /** На странице этого источника current не сработал бы никогда: лучше сказать до публикации. @return array{0: string, 1: string}|null */
    private function currentProblem(BlockTag $tag, string $of): ?array
    {
        foreach ($this->anySource($tag->attributes['type'])->params() as $name => $param) {
            if ($param->pages && ($tag->attributes[$name] ?? null) === 'current' && !in_array($of, $param->pages, true)) {
                return ['current.missing', self::notOpened($name, $param)];
            }
        }

        return null;
    }

    private function engine(CmsSite $site, array $parts): TemplateEngine
    {
        // Один движок — один сайт: разобранные фрагменты живут в нём до конца страницы.
        if ($this->engine === null || $this->engineSite !== (int) $site->id) {
            $this->engineSite = (int) $site->id;
            $this->fragments = new SiteFragments($this, $this->views($site)->fragments(), $this->plainContext());
            $this->engine = new LiquidEngine($this->fragments, $this->limits, array_values($this->elements()));
            $this->areaEngine = $this->wrapperEngine = $this->moreEngine = null;
            $this->pageEngines = [];
        }
        $this->fragments->preload($parts['item'], $parts['wrapper'], $parts['empty']);

        return $this->engine;
    }

    /** Движок страниц — рядом с движком блоков: фрагменты у них общие. */
    private function pageEngine(CmsSite $site, array $parts, PageSource $owner): TemplateEngine
    {
        $this->engine($site, $parts);
        $tag = $owner->partTag();

        return $this->pageEngines[$tag] ??= new LiquidEngine($this->fragments, $this->whole($this->pageLimits), [$tag, ...array_values($this->elements())]);
    }

    /** Движок обёрток с готовыми частями: пределы у него — как у блока, фрагменты общие. */
    private function wrapperEngine(CmsSite $site, array $parts): TemplateEngine
    {
        $this->engine($site, $parts);

        return $this->wrapperEngine ??= new LiquidEngine($this->fragments, $this->limits, [BlockPartTag::class, ...array_values($this->elements())]);
    }

    private function areaEngine(CmsSite $site, array $parts): TemplateEngine
    {
        $this->engine($site, $parts);

        return $this->areaEngine ??= new LiquidEngine($this->fragments, $this->whole($this->areaLimits), [AreaPartTag::class, ...array_values($this->elements())]);
    }

    /** Шаблон страницы на странице один, поэтому предел у него — предел всей страницы, а не блока. То же с шапкой и подвалом. */
    private function whole(Limits $limits): Limits
    {
        return new Limits(...['steps' => $limits->steps, 'outputBytes' => $limits->outputBytes, 'seconds' => $limits->seconds] + get_object_vars($this->limits));
    }

    /** Данные шапки и подвала: только site, page и section. */
    private static function areaTemplate(string $code, string $source): Template
    {
        return new Template(ltrim("$code/item", '/'), $source, self::common());
    }

    /** Данные шаблона страницы: сама запись и то, что есть у любой страницы. */
    private static function pageTemplate(string $code, string $source, PageSource $owner, ?int $kind, SourceContext $context): Template
    {
        return new Template(ltrim("$code/item", '/'), $source, ['item' => $owner->pageType($kind, $context)] + self::common());
    }

    /** Закрытый перечень данных страницы, одинаковый во всех частях шаблона. Во фрагмент они сами не попадают. */
    private static function common(): array
    {
        static $types;

        return $types ??= [
            'page' => Type::object('page', ['name' => Type::string(), 'url' => Type::url(), 'kind' => Type::string()]),
            'section' => Type::object('current-section', ['id' => Type::int(), 'code' => Type::string(), 'name' => Type::string(), 'url' => Type::url()]),
            'site' => Type::object('site', ['name' => Type::string(), 'url' => Type::url(), 'logo' => Type::image(), 'footer_logo' => Type::image(), 'mobile_logo' => Type::image(), 'year' => Type::int()]),
        ];
    }

    private static function template(string $code, string $source, string $part, ?Type $item = null): Template
    {
        return new Template(ltrim("$code/$part", '/'), $source, match ($part) {
            'item' => ['item' => $item, 'loop' => Type::object('loop', ['index' => Type::int(), 'first' => Type::bool(), 'last' => Type::bool(), 'count' => Type::int()])],
            'wrapper' => ['items' => Type::markup(), 'count' => Type::int(), 'total' => Type::int()],
            default => [],
        } + self::common());
    }

    /** Стили и разметка для поисковиков выводятся один раз, когда вся страница уже собрана. */
    private function attach(): void
    {
        if ($this->isAssembling) {
            return;
        }
        $view = \Yii::$app->get('view', false);
        if (!$view instanceof View || $this->attached === $view || !\Yii::$app instanceof \yii\web\Application) {
            return;
        }
        $this->attached = $view;
        $view->on(View::EVENT_END_BODY, function () use ($view) {
            try {
                $this->stylesheets->register($view);
                echo $this->faq($view);
                echo $this->pageScript($view, (string) ob_get_contents());
            } catch (\Throwable $e) {
                \Yii::error('Стили и скрипты блоков не подключены: '.$e, self::LOG);
            }
        });
    }

    /** Показан ли на странице хоть один блок или секция со своими стилями: такой странице нужны палитра и общие файлы. */
    public function isUsed(): bool
    {
        return $this->count > 0 || $this->attached !== null;
    }

    /** @return array<string, array{id: int, version: int, name: string}> общие CSS и JS сайта */
    public function shared(): array
    {
        return SharedAssets::of((int) \Yii::$app->skeeks->site->id, $this->cache(), $this->drafts);
    }

    /**
     * Общие CSS и JS и палитра. Страница с блоками подключит их вместе со своими, в общем порядке; остальным это делается здесь.
     *
     * @param array<string, array{id: int, version: int, name: string}> $shared
     */
    public function finishPage(View $view, array $shared, string $html): void
    {
        $view->registerCss(Palette::css($view->theme ?: null), [], 'site-palette');
        $views = $this->views();
        if (isset($shared['css'])) {
            $this->stylesheets->add(Stylesheets::SHARED, $shared['css']['name'], fn () => $views->parts($shared['css']['id'], $shared['css']['version'])['css']);
        }
        if (isset($shared['js'])) {
            $this->script->add(PageScript::SHARED, SharedAssets::CODES['js'], $shared['js']['id'], $shared['js']['version']);
        }
        if ($this->attached !== $view) {
            $this->stylesheets->register($view);
            echo $this->pageScript($view, $html);
        }
    }

    /** Чем выводить скрипты: настройка сайта. null — настройка неверна, и скриптов нет: вывести их обычным способом было бы хуже. */
    public function scriptOutput(): ?ScriptOutput
    {
        // Быстрый сайт, который ещё не назвал свой способ: мимо его защиты скрипт достался бы и вошедшему.
        $class = \Yii::$app->params['siteBlocks']['scriptOutput'] ?? (defined('QUICK_SITE') ? PageMark::class : RegisterFile::class);
        try {
            $output = is_string($class) || is_array($class) ? \Yii::createObject($class) : null;
        } catch (\Throwable $error) {
            \Yii::error('scriptOutput: '.$error->getMessage(), self::LOG);
            $output = null;
        }

        return $output instanceof ScriptOutput ? $output : null;
    }

    /** Один файл на страницу. Имя зависит от редакций, а они не меняются. */
    private function pageScript(View $view, string $html): string
    {
        $pieces = $this->script->pieces();
        $isOnce = $this->script->isOnce;
        $this->script = new PageScript;
        if (!$pieces) {
            return '';
        }
        $text = function () use ($pieces, $isOnce): string {
            $texts = [];
            foreach ($pieces as $piece) {
                [$code, $ownerId, $versionId] = $piece;
                $texts[$code] = isset($piece[3]) ? (string) CmsSiteSectionVersion::find()->select('js')->andWhere(['id' => $versionId, 'cms_site_section_id' => $ownerId])->scalar() : $this->views()->parts($ownerId, $versionId)['js'];
            }

            return PageScript::compose($texts, $isOnce ? array_column($pieces, 2, 0) : null);
        };
        if ($this->sandbox) {
            $text = $text();

            return JsCheck::error($text) ? '' : "<script>$text</script>\n";
        }
        $output = $this->scriptOutput();
        if (!$output) {
            \Yii::error('Скрипты не выведены: params[siteBlocks][scriptOutput] — не класс ScriptOutput', self::LOG);

            return '';
        }
        $name = 'page-'.substr(hash('sha256', serialize([(int) \Yii::$app->skeeks->site->id, $pieces, PageScript::compose(['x' => 'x'], $isOnce ? ['x' => 0] : null)])), 0, 32).'.js';
        $file = \Yii::getAlias($this->cssPath).'/'.$name;
        $about = (new BlockCache($this->cache(), 86400))->remember(['script', $name], [DataTags::site()], function () use ($text) {
            $text = $text();

            return ['integrity' => PageScript::fingerprint($text), 'size' => strlen($text)];
        });
        if ($problem = self::overLimit($output, $about['size'], $html)) {
            \Yii::warning('Скрипты блоков не выведены: '.$problem.'. Страница /'.\Yii::$app->request->pathInfo, self::LOG);

            return '';
        }
        if (!is_file($file) || filesize($file) !== $about['size']) {
            Stylesheets::put($file, $text());
        }

        return is_file($file) ? $output->output($view, \Yii::getAlias($this->cssUrl).'/'.$name, $about['integrity']) : '';
    }

    /** Почему скрипт не поместится рядом с тем, что уже стоит на странице; null — поместится. */
    public static function overLimit(ScriptOutput $output, int $size, string $html): ?string
    {
        $limits = $output->limits();
        if (!$limits) {
            return null;
        }
        $placed = $output->placed($html);
        $total = $size;
        foreach ($placed as $src) {
            $total += (int) @filesize(\Yii::getAlias('@webroot').$src);
        }
        $kb = fn (int $bytes) => round($bytes / 1024, 1).' КБ';

        return match (true) {
            $size > $limits['file'] => 'скрипт '.$kb($size).', а на этом сайте можно '.$kb($limits['file']),
            count($placed) + 1 > $limits['files'] => 'на странице уже '.count($placed)." скрипта, а можно {$limits['files']}",
            $total > $limits['total'] => 'все скрипты страницы — '.$kb($total).', а можно '.$kb($limits['total']),
            default => null,
        };
    }

    /** Одна разметка FAQPage на страницу, сколько бы блоков её ни просили. */
    private function faq(View $view): string
    {
        $questions = array_values($this->questions);
        $this->questions = [];
        // Подгруженный кусок поисковик не читает, а разметку, написанную автором руками, платформа не повторяет.
        if (!$questions || !empty($view->params[self::OWN_FAQ]) || \Yii::$app->request->isAjax) {
            return '';
        }
        $json = json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($question) => [
            '@type' => 'Question', 'name' => $question['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $question['answer']],
        ], $questions)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        return "\n<script type=\"application/ld+json\">$json</script>\n";
    }

    private static function error(Issue $issue): TemplateError
    {
        return new TemplateError($issue->code, "{$issue->template}".($issue->line ? ":{$issue->line}" : '')." {$issue->message}", $issue->line);
    }

    /** Соседние куски текста — в один: их читают из кеша на каждой странице. */
    private static function glue(array $parts): array
    {
        $result = [];
        foreach ($parts as $part) {
            if (is_string($part) && $result && is_string(end($result))) {
                $result[array_key_last($result)] .= $part;
            } else {
                $result[] = $part;
            }
        }

        return $result;
    }

    /** Адреса внутри блока зависят от того, по какому адресу открыт сайт. */
    private static function address(): string
    {
        try {
            return \Yii::$app->urlManager->hostInfo.\Yii::$app->urlManager->baseUrl;
        } catch (\Throwable) {
            return '';
        }
    }

    /** Уменьшенные картинки различаются у телефона и компьютера: webp включается отдельно. */
    private static function imaging(): string
    {
        $seo = \Yii::$app->get('seo', false);
        if (!$seo) {
            return '';
        }
        $desktop = \Yii::$app->has('mobileDetect') && \Yii::$app->mobileDetect->isDesktop;

        return (int) ($desktop ? $seo->is_webp : $seo->is_mobile_webp).':'.(int) $seo->img_preview_quality;
    }

    /** Одинаковое — не чаще раза в 10 минут. */
    private function log(BlockTag $tag, BlockResult $result): void
    {
        \Yii::info($tag->source.': '.($result->status === 'error' ? 'ошибка' : ($result->cached ? 'из кеша' : ($result->live === '' ? 'собран и сохранён' : "собран, не хранится: {$result->live}"))), self::LOG.'\show');
        $lines = $result->status === 'error' ? [[$result->code, $result->message]] : $result->notices;
        foreach ($lines as [$code, $message]) {
            try {
                $site = (int) (\Yii::$app->skeeks->site->id ?? 0);
                if ($this->isolated || !\Yii::$app->cache->add([self::class, 'log', $site, $code, $message, $tag->source], 1, 600)) {
                    continue;
                }
                $page = \Yii::$app->request instanceof \yii\web\Request ? '/'.\Yii::$app->request->pathInfo : 'консоль';
                $text = "[$code] $message. Блок {$tag->source}, сайт $site, страница $page";
                $result->status === 'error' ? \Yii::error($text, self::LOG) : \Yii::warning($text, self::LOG);
            } catch (\Throwable) {
                // Журнал не должен ронять страницу.
            }
        }
    }
}
