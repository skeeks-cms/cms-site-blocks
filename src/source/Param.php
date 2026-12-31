<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\BlockError;

/** Параметр блока: что в нём пишут и как это прочитать. */
final class Param
{
    private function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly array $values = [],
        public readonly mixed $default = null,
        public readonly bool $required = false,
        public readonly int $max = 0,
        /** принимает значение current: то, что открыто */
        public readonly bool $current = false,
        /** принимает значение same: то же, что у открытой записи */
        public readonly bool $same = false,
        /** предел, если в обёртке шаблона есть готовая часть (карта, выбор); 0 — тот же */
        public readonly int $wide = 0,
        /** наименьшее число */
        public readonly int $min = 1,
        /** @var list<string> на чьих страницах current называет запись этого параметра: brand, collection. У раздела пусто: он бывает открыт на любой */
        public readonly array $pages = [],
    ) {}

    /**
     * Символьный код, путь раздела или номер.
     *
     * @param list<string> $pages на чьих страницах можно написать current: источник получит номер записи (int) или 0 — связи нет. Имя параметра — код её источника
     */
    public static function code(string $title, array $pages = []): self { return new self('code', $title, current: (bool) $pages, pages: $pages); }

    /** Раздел: код, путь, номер или current. */
    public static function section(string $title): self { return new self('section', $title, [], null, false, 0, true); }

    /** Разделы по одному, через «|», в том порядке, в каком названы. */
    public static function sections(string $title, int $max): self { return new self('sections', $title, [], null, false, $max); }

    /** Простой текст: подпись, код с любыми знаками. HTML в нём — тоже текст: экранирует его источник. */
    public static function text(string $title, int $max): self { return new self('text', $title, [], null, false, $max); }

    /**
     * @param int|null $default null — параметр не указан, и в ключ кеша он не входит
     * @param int $wide предел для шаблона с картой или выбором: там посетитель отбирает сам, и записей нужно больше
     */
    public static function int(string $title, ?int $default, int $max, int $wide = 0, int $min = 1): self { return new self('int', $title, [], $default, false, $max, wide: $wide, min: $min); }

    /** Номера через запятую. */
    public static function ids(string $title, int $max, bool $current = false): self { return new self('ids', $title, [], null, false, $max, $current); }

    /** @param list<string> $values */
    public static function enum(string $title, array $values, ?string $default = null): self { return new self('enum', $title, $values, $default); }

    public static function bool(string $title, bool $default): self { return new self('bool', $title, ['yes', 'no'], $default); }

    /** Несколько значений через «|». Имя такого параметра в описании источника кончается на «*»: filter-*. */
    public static function values(string $title, bool $same = false): self { return new self('values', $title, [], null, false, 0, true, $same); }

    public function required(): self { return new self($this->kind, $this->title, $this->values, $this->default, true, $this->max, $this->current, $this->same, $this->wide, $this->min, $this->pages); }

    public function parse(string $name, string $text): mixed
    {
        $text = trim($text);
        if (strlen($text) > 1000) {
            throw new BlockError('param.value', "Параметр $name слишком длинный");
        }
        switch ($this->kind) {
            case 'code':
            case 'section':
                if (!mb_check_encoding($text, 'UTF-8') || !Pcre::match('~^[\w-]+(/[\w-]+)*$~uD', $text)) {
                    throw new BlockError('param.value', "Параметр $name: ожидается символьный код или номер");
                }

                return $text;

            case 'sections':
                $refs = array_values(array_unique(array_filter(array_map('trim', explode('|', $text)), fn ($ref) => $ref !== '')));
                foreach ($refs as $ref) {
                    if (!mb_check_encoding($ref, 'UTF-8') || !Pcre::match('~^[\w-]+(/[\w-]+)*$~uD', $ref) || $ref === 'current') {
                        throw new BlockError('param.value', "Параметр $name: коды или пути разделов через «|», например uslugi|blog/novosti");
                    }
                }
                if (!$refs || count($refs) > $this->max) {
                    throw new BlockError('limit.items', "Параметр $name: от 1 до {$this->max} разделов");
                }

                return $refs;

            case 'text':
                if ($text === '' || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > $this->max || Pcre::match('~\p{Cc}~u', $text)) {
                    throw new BlockError('param.value', "Параметр $name: текст в одну строку, от 1 до {$this->max} знаков");
                }

                return $text;

            case 'int':
                if (!Pcre::match('~^(0|[1-9]\d{0,8})$~D', $text) || (int) $text < $this->min) {
                    throw new BlockError('param.value', "Параметр $name: ожидается число от {$this->min}");
                }
                if ((int) $text > max($this->max, $this->wide)) {
                    throw new BlockError('limit.items', "Параметр $name: не больше ".max($this->max, $this->wide));
                }

                return (int) $text;

            case 'ids':
                $current = $this->current && Pcre::match('~(^|,)\s*current\s*(,|$)~', $text);
                if ($current && Pcre::match('~^\s*current\s*$~', $text)) {
                    return ['current'];
                }
                $text = $current ? trim(Pcre::replace('~(^|,)\s*current\s*(?=,|$)~', '', $text), ', ') : $text;
                if (!Pcre::match('~^\d{1,10}(\s*,\s*\d{1,10})*$~D', $text)) {
                    throw new BlockError('param.value', "Параметр $name: номера через запятую, например 101,205");
                }
                $ids = array_values(array_unique(array_map('intval', explode(',', $text))));
                if (count($ids) > $this->max) {
                    throw new BlockError('limit.items', "Параметр $name: не больше {$this->max} номеров");
                }

                return $current ? [...$ids, 'current'] : $ids;

            case 'bool':
                return match (strtolower($text)) {
                    'yes', '1', 'true' => true,
                    'no', '0', 'false' => false,
                    default => throw new BlockError('param.value', "Параметр $name: yes или no"),
                };

            case 'enum':
                return in_array($text, $this->values, true) ? $text
                    : throw new BlockError('param.value', "Параметр $name: есть ".implode(', ', $this->values));
        }
        $values = array_values(array_filter(array_map('trim', explode('|', $text)), fn ($value) => $value !== ''));
        if (!$values || count($values) > 50 || !mb_check_encoding($text, 'UTF-8')) {
            throw new BlockError('param.value', "Параметр $name: значение или несколько через «|», не больше 50");
        }
        if (in_array('same', $values, true) && (!$this->same || count($values) > 1)) {
            throw new BlockError('param.value', $this->same ? "Параметр $name: same — «как у открытой записи» — ставится один, без других значений" : "Параметр $name: same работает только у блока content");
        }

        return $values;
    }
}
