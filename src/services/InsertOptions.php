<?php
namespace skeeks\siteblocks\services;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\Period;
use skeeks\siteblocks\source\InsertPlaces;
use skeeks\siteblocks\source\Param;
use skeeks\siteblocks\source\SourceContext;

/** Настройки одной вставки: порядок, номер карточки, условия показа. Хранятся в самом месте и в каждой записи его истории. */
final class InsertOptions
{
    public const ORDER = 100;
    private const MAX_ORDER = 100000;
    private const MAX_AFTER = 60;
    private const DATES = ['from', 'until'];

    /** @param array<string, list<string|int>> $when условия места, кроме сроков */
    private function __construct(
        public readonly int $order = self::ORDER,
        /** после какой карточки стоит; 0 — место не в сетке */
        public readonly int $after = 0,
        public readonly bool $withFilter = false,
        public readonly array $when = [],
        /** время сайта, словами автора: 2026-10-01 00:00 */
        public readonly ?string $from = null,
        public readonly ?string $until = null,
    ) {}

    public static function read(?string $json): self
    {
        $data = json_decode((string) $json, true) ?: [];

        return new self((int) ($data['order'] ?? self::ORDER), (int) ($data['after'] ?? 0), (bool) ($data['with_filter'] ?? false), (array) ($data['when'] ?? []), $data['from'] ?? null, $data['until'] ?? null);
    }

    public function json(): string
    {
        return json_encode(['order' => $this->order] + ($this->after ? ['after' => $this->after] : []) + ($this->withFilter ? ['with_filter' => true] : []) + ($this->when ? ['when' => $this->when] : [])
            + array_filter(['from' => $this->from, 'until' => $this->until]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Чего в вызове нет, остаётся как у $was; when заменяется целиком.
     *
     * @param array{order?: int, after?: int, with_filter?: bool, section?: string, when?: array<string, string>} $change
     * @param array{title: string, source: string, when: list<string>, isGrid?: bool} $about описание места: InsertPlaces::insertPlaces()
     */
    public static function changed(?self $was, array $change, array $about, InsertPlaces $places, SourceContext $context): self
    {
        $was ??= new self;
        $isGrid = $about['isGrid'] ?? false;
        if (!$isGrid && (isset($change['after']) || isset($change['with_filter']))) {
            throw new BlockError('insert.after', 'after и with_filter бывают только у карточки внутри сетки, place=catalog-ad');
        }
        $order = $change['order'] ?? $was->order;
        $after = $change['after'] ?? $was->after;
        if ($order < 0 || $order > self::MAX_ORDER) {
            throw new BlockError('insert.order', 'order — число от 0 до '.self::MAX_ORDER.': меньше — раньше');
        }
        if ($isGrid && ($after < 1 || $after > self::MAX_AFTER)) {
            throw new BlockError('insert.after', 'Нужен after — после какой карточки поставить, от 1 до '.self::MAX_AFTER);
        }
        $texts = $change['when'] ?? null;
        $section = array_key_exists('section', $change) ? ($change['section'] === '' ? [] : ['section' => $change['section']]) : null;
        if (isset($texts['section'])) {
            throw new BlockError('insert.when', 'Раздел называют параметром section, рядом с when');
        }
        [$from, $until] = $texts === null ? [$was->from, $was->until] : array_map(fn ($name) => Period::stored($name, $texts[$name] ?? null), self::DATES);
        if ($from !== null && $until !== null && $from >= $until) {
            throw new BlockError('insert.when', 'from не раньше until: вставка не показалась бы никогда');
        }
        $texts = $texts === null ? null : array_diff_key($texts, array_flip(self::DATES));
        foreach (array_keys(($texts ?? []) + ($section ?? [])) as $name) {
            if (!array_filter($about['when'], fn ($known) => $known === $name || str_ends_with($known, '*') && str_starts_with($name, substr($known, 0, -1)) && strlen($name) >= strlen($known))) {
                throw new BlockError('insert.when', "Условия «{$name}» у места «{$about['title']}» нет, есть: ".implode(', ', [...$about['when'], ...self::DATES]));
            }
        }
        $read = fn (array $texts) => $places->storedWhen(array_map(fn ($name) => self::values($name, (string) $texts[$name]), array_combine(array_keys($texts), array_keys($texts))), $context);
        $when = ($section === null ? array_intersect_key($was->when, ['section' => 1]) : $read($section)) + ($texts === null ? array_diff_key($was->when, ['section' => 1]) : $read($texts));
        ksort($when);

        return new self($order, $isGrid ? $after : 0, $change['with_filter'] ?? $was->withFilter, $when, $from, $until);
    }

    /** @return list<string> */
    private static function values(string $name, string $text): array
    {
        $values = Param::values('')->parse($name, $text);
        if (array_intersect($values, ['current', 'same'])) {
            throw new BlockError('insert.when', "Условие $name: назовите само значение. current и same бывают только в теге блока");
        }

        return $values;
    }

    public function isOpen(int $now): bool
    {
        return Period::includes($this->from, $this->until, Period::now($now));
    }

    /** Для ответа API. @return array{0: array, 1: string|null} и почему вставка не покажется никогда */
    public function describe(?InsertPlaces $places, SourceContext $context): array
    {
        [$when, $problem] = $places ? $places->writtenWhen($this->when, $context) : [[], null];
        $section = $when['section'] ?? null;
        unset($when['section']);
        $when += array_filter(['from' => $this->from, 'until' => $this->until]);
        if ($problem === null && $this->until !== null && $this->until <= Period::now()) {
            $problem = "срок показа вышел {$this->until}";
        }

        return [['order' => $this->order] + ($this->after ? ['after' => $this->after, 'with_filter' => $this->withFilter] : []) + ['section' => $section, 'when' => (object) $when], $problem];
    }
}
