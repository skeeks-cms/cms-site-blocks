<?php
namespace skeeks\siteblocks\template\liquid;

use skeeks\siteblocks\Pcre;
use Keepsuit\Liquid\Attributes\Hidden;
use Keepsuit\Liquid\Filters\FiltersProvider;
use Keepsuit\Liquid\Support\UndefinedVariable;
use skeeks\siteblocks\template\LimitError;
use skeeks\siteblocks\template\TemplateError;

/**
 * Все функции шаблона. Размер результата считается до выполнения: превышение памяти в PHP перехватить нельзя.
 * Публичный метод без Hidden становится функцией шаблона, поэтому список сверяется с SIGNATURES в наборе испытаний.
 */
final class SiteFilters extends FiltersProvider
{
    /**
     * функция => [что принимает, что отдаёт, обязательные доводы, необязательные].
     * Виды: text — строка, число, дата, адрес; number; date; html; image; list; any. «=» — тот же вид, что на входе.
     */
    public const SIGNATURES = [
        'raw' => ['html', 'html', [], []],
        'thumb' => ['image', 'url', ['number', 'number'], ['text', 'text']],
        'default' => ['any', '=', ['any'], []],
        'append' => ['text', 'string', ['text'], []],
        'prepend' => ['text', 'string', ['text'], []],
        'replace' => ['text', 'string', ['text', 'text'], []],
        'truncate' => ['text', 'string', ['number'], ['text']],
        'strip_html' => ['html', 'string', [], []],
        'upcase' => ['text', 'string', [], []],
        'downcase' => ['text', 'string', [], []],
        'url_encode' => ['text', 'string', [], []],
        'date' => ['date', 'string', ['text'], []],
        'number' => ['number', 'string', [], ['number']],
        'plural' => ['number', 'string', ['text', 'text', 'text'], []],
        'plus' => ['number', '=', ['number'], []],
        'minus' => ['number', '=', ['number'], []],
        'modulo' => ['number', 'int', ['number'], []],
        'size' => ['list', 'int', [], []],
        'first' => ['list', 'item', [], []],
        'last' => ['list', 'item', [], []],
        'join' => ['list', 'string', ['text'], []],
    ];

    private const MONTHS = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];

    public function raw(mixed $value): ?HtmlValue
    {
        if ($value === null) {
            return null;
        }
        if (!$value instanceof HtmlValue) {
            throw new TemplateError('filter.raw', 'raw работает только с полями, которые источник отметил как HTML');
        }

        return $value->ready();
    }

    public const THUMB_MAX = 3000;
    /** Что остаётся после обрезки: середина или верх картинки. */
    public const THUMB_EDGES = ['center', 'top'];

    /** Что не так с размером и обрезкой; null — всё верно. Одно правило для проверки и показа. */
    public static function thumbError(mixed $width, mixed $height, mixed $mode, mixed $edge): ?string
    {
        foreach ([$width, $height] as $side) {
            if ($side !== null && ($side < 1 || $side > self::THUMB_MAX)) {
                return 'Размер картинки — от 1 до '.self::THUMB_MAX;
            }
        }
        if ($mode !== null && $mode !== 'crop') {
            return 'Третий параметр thumb — только "crop": обрезать точно по размеру. Без него картинка вписывается с полями';
        }
        if ($edge !== null && !in_array($edge, self::THUMB_EDGES, true)) {
            return 'Край в thumb: "'.implode('" или "', self::THUMB_EDGES).'"';
        }

        return null;
    }

    public function thumb(mixed $value, mixed $width, mixed $height, mixed $mode = null, mixed $edge = null): ?string
    {
        if ($value === null) {
            return null;
        }
        $scope = Scope::of($this->context);
        $image = $scope->record($value, 'image');
        $width = $this->int($width);
        $height = $this->int($height);
        $error = self::thumbError($width, $height, $mode, $edge);
        if ($error) {
            throw new TemplateError('filter.thumb', $error);
        }
        $scope->budget->steps(5);

        return $scope->host->thumb($image, $width, $height, $mode === null ? null : $edge ?? 'center');
    }

    public function default(mixed $value, mixed $default): mixed
    {
        return $value === null || $value === false || $value === '' || $value === [] || $value instanceof UndefinedVariable ? $default : $value;
    }

    public function append(mixed $value, mixed $suffix): string
    {
        $value = $this->text($value);
        $suffix = $this->text($suffix);
        $this->room(strlen($value) + strlen($suffix));

        return $value.$suffix;
    }

    public function prepend(mixed $value, mixed $prefix): string
    {
        return $this->append($prefix, $value);
    }

    public function replace(mixed $value, mixed $search, mixed $replacement): string
    {
        $value = $this->text($value);
        $search = $this->text($search);
        $replacement = $this->text($replacement);
        if ($search === '') {
            return $value;
        }
        $this->room(strlen($value) + substr_count($value, $search) * (strlen($replacement) - strlen($search)));

        return str_replace($search, $replacement, $value);
    }

    public function truncate(mixed $value, mixed $length, mixed $ellipsis = '…'): string
    {
        $value = $this->text($value, true);
        $length = $this->int($length);
        if ($length < 1 || mb_strlen($value, 'UTF-8') <= $length) {
            $this->room(strlen($value));

            return $value;
        }
        $cut = mb_substr($value, 0, $length, 'UTF-8');
        $this->room(strlen($cut));

        // По последнему пробелу, если он не слишком далеко.
        return rtrim(Pcre::replace('~\s+\S{0,20}$~u', '', $cut) ?: $cut, " \t\n,.;:—-").$this->text($ellipsis);
    }

    public function stripHtml(mixed $value): string
    {
        $value = $value instanceof HtmlValue ? $value->html() : $this->text($value, true);
        $this->charge(strlen($value), true);
        // Разбор тегов и пробелов на порядок дороже копирования.
        Scope::of($this->context)->budget->steps(intdiv(strlen($value), 128));
        // Граница тега — пробел: иначе соседние абзацы слипнутся.
        $plain = html_entity_decode(strip_tags(str_replace('<', ' <', $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(Pcre::replace('~[\s\x{00A0}]+~u', ' ', $plain));
    }

    public function upcase(mixed $value): string
    {
        return mb_strtoupper($this->text($value), 'UTF-8');
    }

    public function downcase(mixed $value): string
    {
        return mb_strtolower($this->text($value), 'UTF-8');
    }

    public function urlEncode(mixed $value): string
    {
        $value = $this->text($value);
        $this->room(strlen($value) * 3);

        return rawurlencode($value);
    }

    public function date(mixed $value, mixed $format): ?string
    {
        if ($value === null) {
            return null;
        }
        $format = $this->text($format);
        if (strlen($format) > 100) {
            throw new TemplateError('filter.date', 'Слишком длинный вид даты');
        }
        try {
            $date = new \DateTimeImmutable($this->text($value));
        } catch (\Exception) {
            throw new TemplateError('filter.date', 'Поле не похоже на дату');
        }

        return strtr($format, [
            '%d' => $date->format('d'), '%-d' => $date->format('j'), '%e' => $date->format('j'),
            '%m' => $date->format('m'), '%Y' => $date->format('Y'), '%y' => $date->format('y'),
            '%H' => $date->format('H'), '%M' => $date->format('i'), '%B' => self::MONTHS[$date->format('n') - 1],
        ]);
    }

    public function number(mixed $value, mixed $decimals = 0): ?string
    {
        return $value === null ? null : number_format($this->numeric($value), max(0, min(6, $this->int($decimals))), ',', "\u{00A0}");
    }

    public function plural(mixed $value, mixed $one, mixed $few, mixed $many): string
    {
        $n = abs((int) $this->numeric($value ?? 0));

        return $this->text(match (true) {
            $n % 10 === 1 && $n % 100 !== 11 => $one,
            $n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 12 || $n % 100 > 14) => $few,
            default => $many,
        });
    }

    public function plus(mixed $value, mixed $add): int|float
    {
        return $this->numeric($value ?? 0) + $this->numeric($add);
    }

    public function minus(mixed $value, mixed $sub): int|float
    {
        return $this->numeric($value ?? 0) - $this->numeric($sub);
    }

    public function modulo(mixed $value, mixed $by): int
    {
        $by = $this->int($by);
        if ($by === 0) {
            throw new TemplateError('filter.number', 'Делить на ноль нельзя');
        }

        return $this->int($value ?? 0) % $by;
    }

    public function size(mixed $value): int
    {
        return is_array($value) ? count($this->items($value)) : 0;
    }

    public function first(mixed $value): mixed
    {
        return is_array($value) ? ($this->items($value)[0] ?? null) : null;
    }

    public function last(mixed $value): mixed
    {
        return is_array($value) ? ($this->items($value)[count($value) - 1] ?? null) : null;
    }

    public function join(mixed $value, mixed $glue): string
    {
        $glue = $this->text($glue);
        $items = [];
        $size = 0;
        foreach (is_array($value) ? $this->items($value) : [] as $item) {
            $items[] = $item = $this->text($item);
            $size += strlen($item) + strlen($glue);
            $this->room($size, false);
        }
        $this->charge($size);

        return implode($glue, $items);
    }

    /** @return list<mixed> */
    private function items(array $value): array
    {
        return array_is_list($value) ? $value : throw new TemplateError('filter.list', 'Функция работает только со списком');
    }

    private function text(mixed $value, bool $long = false): string
    {
        $text = match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            $value === null, $value instanceof UndefinedVariable => '',
            $value instanceof HtmlValue => throw new TemplateError('filter.type', 'Поле с HTML сначала превращают в текст: strip_html'),
            default => throw new TemplateError('filter.type', 'Функция ждёт строку или число'),
        };
        $this->charge(strlen($text), $long);

        return $text;
    }

    private function numeric(mixed $value): int|float
    {
        return is_numeric($value) ? $value + 0 : throw new TemplateError('filter.number', 'Функция ждёт число');
    }

    private function int(mixed $value): int
    {
        $number = $this->numeric($value);

        return abs($number) < 1e15 ? (int) $number : throw new TemplateError('filter.number', 'Слишком большое число');
    }

    /** Работа со строкой стоит шагов по её длине, поэтому длинные строки в цикле упираются в предел шагов. */
    private function charge(int $bytes, bool $long = false): void
    {
        $budget = Scope::of($this->context)->budget;
        $budget->steps(1 + intdiv($bytes, 1024));
        $limit = $long ? $budget->limits->inputBytes : $budget->limits->stringBytes;
        if ($bytes > $limit) {
            throw new LimitError('limit.string', "Слишком длинная строка: больше $limit байт");
        }
    }

    private function room(int $bytes, bool $steps = true): void
    {
        $limit = Scope::of($this->context)->budget->limits->stringBytes;
        if ($bytes > $limit) {
            throw new LimitError('limit.string', "Функция создала бы строку длиннее $limit байт");
        }
        if ($steps) {
            Scope::of($this->context)->budget->steps(1 + intdiv($bytes, 1024));
        }
    }
}
