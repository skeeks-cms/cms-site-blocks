<?php
namespace skeeks\siteblocks\page;

use skeeks\siteblocks\BlockResult;
use skeeks\siteblocks\cache\FixedTagDependency;
use skeeks\siteblocks\html\BlockTag;

/**
 * От чего зависит и что подключил один блок шапки вместе с вложенными. Пишется, пока он показывается: по записи решают, можно ли хранить его
 * вместе с шапкой. $isLive — нельзя: блок остаётся местом и выполняется при каждом показе. Сомнение всегда решается в пользу места.
 */
final class AreaTrace
{
    public bool $isLive = false;
    /** @var array<string, true> шаблоны и фрагменты, из которых собран вывод */
    public array $views = [];
    /** @var array<string, array> параметры выведенных меню: открытую ветку сверяет каждый показ */
    public array $menus = [];
    /** Выводится год. */
    public bool $year = false;
    /** Время, после которого вывод уже другой. */
    public int $until = PHP_INT_MAX;
    /** @var list<array{css: list<array>, js: list<array>, questions: array<string, array>}> стили, скрипты и вопросы в том порядке, в каком их подключают */
    public array $files = [];
    /** @var list<array{0: BlockTag, 1: BlockResult}> результаты без HTML: он уже в шапке */
    public array $results = [];
    /** @var array<string, array{0: string, 1: mixed}> метка данных => её ключ и время сброса, какими их видели до чтения данных */
    private array $stamps = [];

    /** Одну метку видели разной — данные менялись, пока шапка собиралась: хранить такую нельзя. */
    public function depend(FixedTagDependency $dependency): void
    {
        foreach (array_map(null, array_keys($dependency->data), array_values($dependency->data), array_values($dependency->tags)) as [$key, $time, $tag]) {
            $this->isLive = $this->isLive || ($this->stamps[$tag] ?? [$key, $time]) !== [$key, $time];
            $this->stamps[$tag] ??= [$key, $time];
        }
    }

    public function add(self $trace): void
    {
        foreach ($trace->stamps as $tag => $stamp) {
            $this->isLive = $this->isLive || ($this->stamps[$tag] ?? $stamp) !== $stamp;
            $this->stamps[$tag] ??= $stamp;
        }
        $this->views += $trace->views;
        $this->menus += $trace->menus;
        $this->year = $this->year || $trace->year;
        $this->until = min($this->until, $trace->until);
    }

    /** Зависимость на все метки сразу, со временем первого чтения. */
    public function dependency(): FixedTagDependency
    {
        return new FixedTagDependency(['tags' => array_map('strval', array_keys($this->stamps)), 'data' => array_column($this->stamps, 1, 0)]);
    }
}
