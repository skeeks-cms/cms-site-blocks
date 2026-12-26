<?php
namespace skeeks\siteblocks;

use skeeks\cms\models\CmsSite;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\html\AuthorHtml;
use skeeks\siteblocks\html\BlockTag;
use skeeks\siteblocks\html\Markup;
use skeeks\siteblocks\html\TemplateBlocks;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\source\Param;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\source\SourceInterface;
use skeeks\siteblocks\template\ArrayFragments;
use skeeks\siteblocks\template\Budget;
use skeeks\siteblocks\template\Issue;
use skeeks\siteblocks\template\Limits;
use skeeks\siteblocks\template\liquid\LiquidEngine;
use skeeks\siteblocks\template\Template;
use skeeks\siteblocks\template\TemplateEngine;
use skeeks\siteblocks\template\TemplateError;
use skeeks\siteblocks\template\Type;
use yii\base\Component;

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
    /** Сколько помнится ошибка шаблона: блок, который упёрся в предел, не должен тратить этот предел на каждой странице. */
    public int $errorDuration = 60;
    /** @var Limits|array пределы одного блока */
    public $limits = [];
    /** @var Limits|array общий расход страницы */
    public $pageLimits = ['steps' => 200000, 'outputBytes' => 4194304, 'seconds' => 3.0];

    private Budget $page;
    private int $count = 0;
    private string $mark;
    private ?TemplateEngine $engine = null;
    /** @var array<string, SourceInterface> */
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
        $this->mark = bin2hex(random_bytes(12));
        $this->beginPage();
    }

    /** Фильтр ядра: Skeeks::$trustedHtmlFilters. */
    public static function filter(string $html): string
    {
        // Обычная страница ничего не создаёт: ни компонента, ни движка.
        return AuthorHtml::isPlain($html) ? $html : \Yii::$app->get('siteBlocks')->prepare($html);
    }

    /** Новый счёт расхода. На сайте страница — это запрос; нужно там, где в одном процессе показывают много страниц. */
    public function beginPage(): void
    {
        $this->page = new Budget($this->pageLimits);
        $this->count = 0;
        $this->results = [];
    }

    /** Доверенный HTML с выполненными блоками. Без блоков — тот же текст, байт в байт. */
    public function prepare(string $html): string
    {
        return $this->join(AuthorHtml::split($html), 1);
    }

    /** @return list<BlockResult> показанное с начала страницы, вложенные — раньше своего блока */
    public function results(): array
    {
        return $this->results;
    }

    public function views(CmsSite|int|null $site = null): ViewStore
    {
        $id = (int) ($site instanceof CmsSite ? $site->id : ($site ?? \Yii::$app->skeeks->site->id));

        return $this->stores[$id] ??= new ViewStore($this, $id);
    }

    /** @return list<string> */
    public function sourceCodes(): array
    {
        return array_keys($this->sourceConfig());
    }

    public function source(string $code): SourceInterface
    {
        if (!isset($this->created[$code])) {
            $config = $this->sourceConfig()[$code] ?? throw new BlockError('source.unknown', 'Источника «'.mb_substr($code, 0, 64).'» нет, есть: '.implode(', ', $this->sourceCodes()));
            $source = \Yii::createObject($config);
            $this->created[$code] = $source instanceof SourceInterface ? $source : throw new BlockError('source.class', "Источник «{$code}» не реализует SourceInterface");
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
            } catch (\Throwable) {
                // Та же ошибка вернётся у самого блока и попадёт в журнал с его тегом.
            }
        }
        $html = '';
        foreach ($parts as $part) {
            $html .= $part instanceof BlockTag ? $this->render($part, $depth)->html : $part;
        }

        return $html;
    }

    public function render(BlockTag $tag, int $depth = 1): BlockResult
    {
        try {
            if (++$this->count > $this->maxBlocks) {
                throw new BlockError('limit.blocks', "На странице больше {$this->maxBlocks} блоков");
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
        }
        $this->log($tag, $result);

        return $this->results[] = $result;
    }

    private function show(BlockTag $tag, int $depth): BlockResult
    {
        $site = \Yii::$app->skeeks->site ?? throw new BlockError('site.unknown', 'Сайт не определён');
        $type = $tag->attributes['type'] ?? throw new BlockError('param.missing', 'У блока нет параметра type');
        $source = $this->source($type);
        $params = $this->params($source, $tag->attributes);
        $cache = new BlockCache(\Yii::$app->cache, $this->cacheDuration);
        $context = new SourceContext($site, $cache);

        $views = $this->views($site);
        $code = $tag->attributes['view'] ?? $views->placed($type, $source->placeScopes($params, $context))
            ?? throw new BlockError('view.missing', 'Не указан шаблон (view), а места для этого источника не заданы');
        $view = $views->published($code, $type);

        $rule = $source->cache($params, $context);
        $key = null;
        $entry = false;
        if ($rule) {
            ksort($params);
            $key = ['block', (int) $site->id, $view['version'], $type, $params, $rule->variant, \Yii::$app->language, self::address(), self::imaging()];
            $entry = $cache->get($key);
        }
        $cached = $entry !== false;
        if ($cached) {
            if (isset($entry['error'])) {
                throw new BlockError(...$entry['error']);
            }
            $this->page->bytes(array_sum(array_map(fn ($part) => is_string($part) ? strlen($part) : 0, $entry['parts'])));
        } else {
            $dependency = $rule ? $cache->depend([...$rule->tags, DataTags::site(), $site->getCacheTag()]) : null;
            try {
                [$entry, $until] = $this->build($view, $source, $params, $site, $cache);
            } catch (TemplateError|BlockError $error) {
                if ($dependency) {
                    $cache->set($key, ['error' => [$error->issueCode, $error->getMessage()]], $dependency, null, $this->errorDuration);
                }
                throw $error;
            }
            if ($dependency) {
                $cache->set($key, $entry, $dependency, $until);
            }
        }

        return new BlockResult($this->join($entry['parts'], $depth + 1), $entry['empty'] ? 'empty' : 'ok', '', '', $entry['notices'], $cached);
    }

    /** @return array{0: array{parts: list<string|BlockTag>, empty: bool, notices: list<array{0: string, 1: string}>}, 1: int|null} */
    private function build(array $view, SourceInterface $source, array $params, CmsSite $site, BlockCache $cache): array
    {
        $parts = $this->views($site)->parts($view['id'], $view['version']);
        if (trim($parts['item']) === '') {
            throw new BlockError('view.item', "В шаблоне «{$view['code']}» нет вида элемента");
        }
        $engine = $this->engine();
        $type = $source->type($params, new SourceContext($site, $cache));
        $itemBlocks = TemplateBlocks::extract($parts['item'], $this->mark);
        $itemTemplate = self::template($view['code'], $itemBlocks->source, 'item', $type);

        // Поля, названные в шаблоне: остальное источник не загружает.
        $check = $engine->check($itemTemplate);
        if ($check->issues && !$check->uses) {
            throw self::error($check->issues[0]);
        }
        $notices = array_map(fn (Issue $issue) => [$issue->code, (string) $issue], $check->issues);

        $context = new SourceContext($site, $cache, $check->uses);
        $list = $source->load($params, $context);
        $host = new BlockHost($context);
        $budget = new Budget($this->limits, $this->page);
        $run = function (Template $template, array $data) use ($engine, $host, $budget, &$notices): string {
            $result = $engine->render($template, $data, $host, $budget);
            if ($result->error) {
                throw self::error($result->error);
            }
            foreach ($result->notices as $issue) {
                $notices[$issue->code] = [$issue->code, (string) $issue];
            }

            // Признаки ставит платформа. Имя атрибута из значения собрать нельзя, но написать его в шаблоне можно.
            return AuthorHtml::withoutReserved($result->html);
        };

        $count = count($list->items);
        $result = [];
        if ($count) {
            $items = [];
            foreach ($list->items as $i => $item) {
                $html = $run($itemTemplate, ['item' => $item, 'loop' => ['index' => $i + 1, 'first' => $i === 0, 'last' => $i === $count - 1, 'count' => $count]]);
                $items[] = Markup::mark(trim($html), ['data-sx-item' => $list->origins[$i] ?? '']);
            }
            $inner = $itemBlocks->split(implode("\n", $items));
        } else {
            $emptyBlocks = TemplateBlocks::extract($parts['empty'], $this->mark);
            $inner = trim($parts['empty']) === '' ? [] : $emptyBlocks->split(trim($run(self::template($view['code'], $emptyBlocks->source, 'empty'), [])));
        }
        if ($inner) {
            $result = $this->wrap($view, $parts['wrapper'], $inner, $count, $run, $budget);
        }
        foreach ($context->notices as $notice) {
            $notices[$notice[0]] = $notice;
        }

        return [['parts' => $result, 'empty' => $count === 0, 'notices' => array_values($notices)], $list->until];
    }

    /**
     * Обёртка вокруг элементов. Элементы на время показа обёртки заменяет метка: так видно, внутри какого тега они лежат.
     *
     * @param list<string|BlockTag> $inner
     * @return list<string|BlockTag>
     */
    private function wrap(array $view, string $wrapper, array $inner, int $count, callable $run, Budget $budget): array
    {
        $place = "<sx-{$this->mark}-items></sx-{$this->mark}-items>";
        $attributes = ['data-sx-block' => $view['source'].':'.$view['code']];
        if (trim($wrapper) === '') {
            $html = $place;
            $blocks = TemplateBlocks::extract('', $this->mark);
        } else {
            $blocks = TemplateBlocks::extract($wrapper, $this->mark);
            $html = trim($run(self::template($view['code'], $blocks->source, 'wrapper'), ['items' => $place, 'count' => $count]));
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

        return self::glue($result);
    }

    /**
     * Проверка шаблона до публикации.
     *
     * @param array<string, string> $parts wrapper, item, empty, css, js
     * @param array<string, string> $attributes параметры блока, если шаблон делают под определённые данные
     * @return list<Issue>
     */
    public function checkParts(string $sourceCode, array $parts, array $attributes = []): array
    {
        $source = $this->source($sourceCode);
        $site = \Yii::$app->skeeks->site;
        $context = new SourceContext($site, new BlockCache(\Yii::$app->cache, $this->cacheDuration));
        $params = $attributes ? $this->params($source, $attributes + ['type' => $sourceCode]) : null;
        $issues = [];
        if (trim($parts['item'] ?? '') === '') {
            $issues[] = new Issue('view.item', 'Нет вида элемента', 'item');
        }
        foreach (['item', 'wrapper', 'empty'] as $part) {
            if (trim($parts[$part] ?? '') === '') {
                continue;
            }
            try {
                $blocks = TemplateBlocks::extract($parts[$part], $this->mark);
                $check = $this->engine()->check(self::template('', $blocks->source, $part, $part === 'item' ? $source->type($params, $context) : null));
                array_push($issues, ...$check->issues);
                if ($part === 'wrapper' && $check->ok() && !in_array('items', $check->uses, true)) {
                    $issues[] = new Issue('view.items', 'Обёртка не выводит элементы: {{ items }}', $part);
                }
                foreach ($blocks->blocks as $tag) {
                    $this->params($this->source($tag->attributes['type'] ?? ''), $tag->attributes);
                }
            } catch (TemplateError|BlockError $error) {
                $issues[] = new Issue($error->issueCode, $error->getMessage(), $part, $error instanceof TemplateError ? $error->lineNumber : null);
            }
        }

        return $issues;
    }

    /** Описание источника: параметры и поля с подписями. */
    public function describe(string $sourceCode, array $attributes = []): array
    {
        $source = $this->source($sourceCode);
        $context = new SourceContext(\Yii::$app->skeeks->site, new BlockCache(\Yii::$app->cache, $this->cacheDuration));
        $fields = function (Type $type, string $path = 'item') use (&$fields): array {
            $result = [];
            foreach ($type->fields() as $name => $field) {
                $result["$path.$name"] = trim($field->label().($field->kind === 'list' ? ' из: '.$field->item->label() : '').($field->title === '' ? '' : ' — '.$field->title));
                $inner = $field->kind === 'list' ? $field->item : $field;
                // Вложенные разделы и пункты меню повторяют те же поля.
                if ($inner->isRecord() && !($field->kind === 'list' && $inner->name === $type->name)) {
                    $result += $fields($inner, "$path.$name".($field->kind === 'list' ? '[]' : ''));
                }
            }

            return $result;
        };

        return [
            'title' => $source->title(),
            'params' => array_map(fn (Param $param) => ['title' => $param->title, 'kind' => $param->kind, 'values' => $param->values, 'default' => $param->default, 'required' => $param->required], $source->params()),
            'fields' => $fields($source->type($attributes ? $this->params($source, $attributes + ['type' => $sourceCode]) : null, $context)),
        ];
    }

    /** @return array<string, mixed> */
    private function params(SourceInterface $source, array $attributes): array
    {
        $known = $source->params();
        $result = [];
        foreach ($attributes as $name => $text) {
            if ($name === 'type' || $name === 'view') {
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

        return $result;
    }

    private function engine(): TemplateEngine
    {
        // Фрагменты появятся в Ш2-2б: пока render внутри шаблона отвечает «фрагмента нет».
        return $this->engine ??= new LiquidEngine(new ArrayFragments, $this->limits);
    }

    private static function template(string $code, string $source, string $part, ?Type $item = null): Template
    {
        return new Template(ltrim("$code/$part", '/'), $source, match ($part) {
            'item' => ['item' => $item, 'loop' => Type::object('loop', ['index' => Type::int(), 'first' => Type::bool(), 'last' => Type::bool(), 'count' => Type::int()])],
            'wrapper' => ['items' => Type::markup(), 'count' => Type::int()],
            default => [],
        });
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
        $lines = $result->status === 'error' ? [[$result->code, $result->message]] : $result->notices;
        foreach ($lines as [$code, $message]) {
            try {
                $site = (int) (\Yii::$app->skeeks->site->id ?? 0);
                if (!\Yii::$app->cache->add([self::class, 'log', $site, $code, $message, $tag->source], 1, 600)) {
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
