<?php
namespace skeeks\siteblocks\page;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\html\AuthorHtml;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\source\CurrentPage;
use skeeks\siteblocks\source\MenuSource;
use skeeks\siteblocks\source\SourceContext;

/**
 * Собранная шапка или подвал в кеше: куски HTML, а между ними места — поиск, вход, меню для телефона и блоки, которые хранить нельзя.
 *
 * Чтений два. Первое отвечает, от чего вид зависит: какие шаблоны и меню участвуют, берёт ли шаблон данные страницы. Второе — сама шапка по этим
 * значениям. Поэтому у шапки без данных страницы копия одна на весь сайт, а не своя на каждый адрес.
 */
final class AreaCache
{
    /** @param array $base то, что известно до чтения: сайт, шаблон и его редакция, язык, адрес сайта, webp, пределы */
    public function __construct(private readonly BlockCache $cache, private readonly array $base, private readonly ViewStore $views, private readonly SourceContext $context, private readonly int $year) {}

    /** @return array{pieces: list<string|array>, bytes: int, count: int, faq: bool, filled: bool, notices: list<array>}|null */
    public function find(): ?array
    {
        $needs = $this->cache->get(['area-needs', ...$this->base]);
        $entry = $needs === false ? false : $this->cache->get($this->key($needs));

        return $entry === false ? null : $entry;
    }

    /** @param array{page: bool, section: bool, site: bool, year: bool} $facts что назвал сам шаблон шапки */
    public function put(array $entry, AreaTrace $trace, array $facts, int $duration): void
    {
        if ($trace->isLive) {
            return;
        }
        $needs = ['views' => $trace->views, 'menus' => $trace->menus, 'page' => $facts['page'], 'section' => $facts['section'], 'site' => $facts['site'], 'year' => $facts['year'] || $trace->year];
        // Страницы с разными данными выводят разные блоки. Перечень только растёт, иначе они вытесняли бы друг друга.
        $known = $this->cache->get(['area-needs', ...$this->base]);
        foreach ($needs as $name => $value) {
            $needs[$name] = is_array($value) ? $value + ($known[$name] ?? []) : $value || ($known[$name] ?? false);
            is_array($value) and ksort($needs[$name]);
        }
        $dependency = $trace->dependency();
        $needs === $known or $this->cache->set(['area-needs', ...$this->base], $needs, $dependency, null, $duration);
        $this->cache->set($this->key($needs), $entry, $dependency, $trace->until, $duration);
    }

    private function key(array $needs): array
    {
        $page = $this->context->page;
        $site = $this->context->site;
        $states = [];
        foreach ($needs['views'] as $code => $true) {
            $states[$code] = $this->views->state((string) $code);
        }

        return ['area', ...$this->base, $needs, $states, array_map($this->branch(...), $needs['menus']), $needs['page'] ? $page->page() : 0, $needs['section'] ? $page->section() : 0,
            // Запись сайта прочитана в начале запроса: соседний процесс мог её уже сменить, и сброс кеша этому показу не поможет.
            $needs['site'] ? [(string) $site->name, (string) $site->url, (int) $site->image_id] : 0, $needs['year'] ? $this->year : 0];
    }

    /** Какая ветка меню открыта на этой странице. */
    private function branch(array $params): string
    {
        try {
            return (new MenuSource)->branch($params, $this->context);
        } catch (BlockError) { // раздел меню выключили: сам блок в такой шапке остаётся местом
            return '-';
        }
    }

    /**
     * Соседние куски текста — в один. Стык закрывается так же, как при сборке страницы, поэтому готовая шапка не меняется ни на знак.
     *
     * @param list<string|array|object> $pieces @return list<string|array|object>
     */
    public static function glue(array $pieces): array
    {
        $result = [];
        foreach ($pieces as $piece) {
            $last = array_key_last($result);
            if (is_string($piece) && $last !== null && is_string($result[$last])) {
                $result[$last] = AuthorHtml::seal($result[$last]).$piece;
            } else {
                $result[] = $piece;
            }
        }

        return $result;
    }
}
