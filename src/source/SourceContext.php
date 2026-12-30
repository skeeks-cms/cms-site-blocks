<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsSite;
use skeeks\cms\models\StorageFile;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\html\HtmlCleaner;

/** Один показ одного блока, каким его видит источник. */
final class SourceContext
{
    /** @var array<int, array{0: StorageFile, 1: string, 2: bool}> файлы, которые источник отдал в этом показе */
    private array $files = [];
    /** @var array<string, true> картинки, у которых файла нет: SourceContext::address() */
    private array $addresses = [];
    private int $cleaned = 0;

    /** @var list<array{0: string, 1: string}> показ состоялся, но автору стоит знать */
    public array $notices = [];

    /** Одно «сейчас» на весь блок: сроки публикации сверяются с ним. */
    public readonly int $now;
    public readonly CurrentPage $page;
    public readonly LinkLimits $links;
    /** Блок вышел неполным из-за предела страницы: хранить его для других страниц нельзя. */
    public bool $incomplete = false;
    /** Почему готовый блок не хранится; пусто — причины нет. */
    public string $live = '';
    /** @var array<int, true> */
    private array $watched = [];
    /** @var array<string, LinkSource|null> */
    private array $linkSources = [];
    /** @var array<string, true> чем сейчас отличаются данные, за которыми метки не уследят: vary() */
    private array $variants = [];
    /** До какой минуты верны данные блока; null — срока нет. */
    private ?int $until = null;

    /** @param list<string>|null $uses поля, названные в шаблоне: item.name, item.props.city. null — нужны все */
    public function __construct(
        public readonly CmsSite $site,
        /** для данных, которые нужны и при показе из кеша */
        public readonly BlockCache $cache,
        private readonly ?array $uses = null,
        ?CurrentPage $page = null,
        ?LinkLimits $links = null,
    ) {
        $this->now = time();
        $this->page = $page ?? CurrentPage::detect((int) $site->id);
        $this->links = $links ?? new LinkLimits(20, 500);
    }

    /** Источник записей другого пакета: один на блок, чтобы он мог помнить прочитанное. */
    public function linkSource(string $class): ?LinkSource
    {
        return array_key_exists($class, $this->linkSources) ? $this->linkSources[$class] : $this->linkSources[$class] = MoreLinks::source($class);
    }

    /** Вид содержимого, от сроков публикации которого зависит блок. */
    public function watch(int $contentId): void
    {
        $this->watched[$contentId] = true;
    }

    /** Данные верны до этого времени: готовый блок дольше не хранится. Срок источника с меткой времени, например посчитанного заранее числа. */
    public function expire(int $until): void
    {
        $this->until = min($until, $this->until ?? PHP_INT_MAX);
    }

    public function until(): ?int
    {
        return $this->until;
    }

    /** @return list<int> */
    public function watched(): array
    {
        return array_keys($this->watched);
    }

    /** Назвал ли шаблон это поле. Чего не назвал, того источник не загружает. */
    public function uses(string $path): bool
    {
        if ($this->uses === null) {
            return true;
        }
        foreach ($this->uses as $use) {
            // «item.props.city.*» — запись целиком получает рабочий элемент: ему может понадобиться любое её поле.
            if (str_ends_with($use, '.*') && str_starts_with("item.$path.", substr($use, 0, -1))) {
                return true;
            }
            if ($use === "item.$path" || str_starts_with($use, "item.$path.") || str_starts_with($use, "item.{$path}[")) {
                return true;
            }
        }

        return false;
    }

    /** Поле с HTML отдаётся только так: текст записи не должен ломать страницу после блока. */
    public function html(?string $html): ?string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return null;
        }
        $this->cleaned += strlen($html);
        if (strlen($html) > HtmlCleaner::MAX_BYTES || $this->cleaned > 4 * HtmlCleaner::MAX_BYTES) {
            throw new BlockError('limit.fields', 'Слишком много текста в полях записей: выводите краткий текст или меньше элементов');
        }

        $clean = HtmlCleaner::clean($html, $simple);
        $simple and $this->notice('html.simple', 'Поле с HTML выведено простым текстом: теги вложены слишком глубоко или у тега слишком много атрибутов');

        return $clean;
    }

    /**
     * Картинка для поля вида image. Уменьшить можно только ту, что прошла здесь.
     *
     * @param bool $isLogo прозрачный фон остаётся прозрачным: логотип ставят и на тёмное, а обычной картинке ядро закрашивает поля белым
     */
    public function image(?StorageFile $file, string $alt, string $fileName = '', bool $isLogo = false): ?array
    {
        if (!$file || !($src = (string) $file->src)) {
            return null;
        }
        $this->files[(int) $file->id] = [$file, $fileName, $isLogo];

        return ['file_id' => (int) $file->id, 'src' => $src, 'alt' => $alt, 'width' => (int) $file->image_width ?: null, 'height' => (int) $file->image_height ?: null];
    }

    /** Картинка, у которой есть только адрес: файл темы или чужой сайт. Выводится как есть, размеров нет, уменьшать нечего. */
    public function address(string $src, string $alt): array
    {
        $this->addresses[$src] = true;

        return ['file_id' => 0, 'src' => $src, 'alt' => $alt, 'width' => null, 'height' => null];
    }

    public function isAddress(string $src): bool
    {
        return isset($this->addresses[$src]);
    }

    /** @return array{0: StorageFile, 1: string, 2: bool}|null */
    public function file(int $id): ?array
    {
        return $this->files[$id] ?? null;
    }

    /** Готовый блок верен, пока эти данные такие же: отпечаток того, что меняется мимо моделей. Входит в ключ блока. */
    public function vary(string $mark): void
    {
        $mark === '' or $this->variants[$mark] = true;
    }

    /** Правило хранения вместе с отпечатками, которые источник назвал, пока его составлял. */
    public function ruleOf(SourceInterface $source, array $params): ?CacheRule
    {
        $this->variants = [];
        $rule = $source->cache($params, $this);
        ksort($this->variants);

        return $rule && $this->variants ? new CacheRule($rule->tags, $rule->variant.'|'.implode('|', array_keys($this->variants))) : $rule;
    }

    public function isVaried(): bool
    {
        return (bool) $this->variants;
    }

    /** Источник не дал хранить блок: причина видна в журнале и в просмотре через API, посетителю — нет. */
    public function live(string $why): null
    {
        $this->live = $why;

        return null;
    }

    public function notice(string $code, string $message): void
    {
        $this->notices[] = [$code, $message];
    }
}
