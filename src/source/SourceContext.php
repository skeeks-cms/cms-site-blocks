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
    /** @var array<int, array{0: StorageFile, 1: string}> файлы, которые источник отдал в этом показе */
    private array $files = [];
    private int $cleaned = 0;

    /** @var list<array{0: string, 1: string}> показ состоялся, но автору стоит знать */
    public array $notices = [];

    /** @param list<string>|null $uses поля, названные в шаблоне: item.name, item.props.city. null — нужны все */
    public function __construct(
        public readonly CmsSite $site,
        /** для данных, которые нужны и при показе из кеша */
        public readonly BlockCache $cache,
        private readonly ?array $uses = null,
    ) {}

    /** Назвал ли шаблон это поле. Чего не назвал, того источник не загружает. */
    public function uses(string $path): bool
    {
        if ($this->uses === null) {
            return true;
        }
        foreach ($this->uses as $use) {
            // Запись целиком получает рабочий элемент: ему может понадобиться любое поле.
            if ($use === 'item' || $use === "item.$path" || str_starts_with($use, "item.$path.") || str_starts_with($use, "item.{$path}[")) {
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

        return HtmlCleaner::clean($html);
    }

    /** Картинка для поля вида image. Уменьшить можно только ту, что прошла здесь. */
    public function image(?StorageFile $file, string $alt, string $fileName = ''): ?array
    {
        if (!$file || !($src = (string) $file->src)) {
            return null;
        }
        $this->files[(int) $file->id] = [$file, $fileName];

        return ['file_id' => (int) $file->id, 'src' => $src, 'alt' => $alt, 'width' => (int) $file->image_width ?: null, 'height' => (int) $file->image_height ?: null];
    }

    /** @return array{0: StorageFile, 1: string}|null */
    public function file(int $id): ?array
    {
        return $this->files[$id] ?? null;
    }

    public function notice(string $code, string $message): void
    {
        $this->notices[] = [$code, $message];
    }
}
