<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Extensions\Extension;
use Keepsuit\Liquid\Tags;

/** Закрытый список: чего здесь нет, того в шаблоне нет. Стандартное расширение движка не подключается. */
final class SiteExtension extends Extension
{
    /** {% comment %} движок убирает сам, до разбора тегов. */
    public const TAGS = [
        Tags\AssignTag::class,
        Tags\BreakTag::class,
        Tags\CaseTag::class,
        Tags\ContinueTag::class,
        Tags\ForTag::class,
        Tags\IfTag::class,
        Tags\RawTag::class,
        SiteRenderTag::class,
        Tags\TableRowTag::class,
        Tags\UnlessTag::class,
    ];

    /** Чем заменить то, что напишут по привычке. */
    public const HINTS = [
        'capture' => 'соберите значение функциями append и prepend, а повторяемый HTML вынесите во фрагмент',
        'echo' => 'используйте {{ … }}',
        'liquid' => 'каждый тег пишется отдельно',
        'cycle' => 'используйте forloop.index и функцию modulo',
        'ifchanged' => 'сравните значения в if',
        'increment' => 'используйте forloop.index',
        'decrement' => 'используйте forloop.rindex',
        'include' => 'используйте render',
        'doc' => 'используйте comment',
        'part' => 'готовые части ставятся в шаблоне страницы записи, шапки и подвала, а map и choices — в обёртке (wrapper) шаблона блока',
    ];

    /** @param list<class-string<element\ElementTag>> $elements рабочие элементы пакетов: корзина, избранное */
    public function __construct(private readonly int $maxDepth, private readonly array $elements = [], private readonly bool $collect = false) {}

    private ?SafetyPass $pass = null;

    /** Один проход на движок: проверка забирает из него найденное. */
    public function pass(): SafetyPass
    {
        return $this->pass ??= new SafetyPass($this->maxDepth, $this->collect);
    }

    public function getTags(): array
    {
        return [...self::TAGS, ...$this->elements];
    }

    public function getFiltersProviders(): array
    {
        return [SiteFilters::class];
    }

    public function getNodeVisitors(): array
    {
        return [$this->collect ? $this->pass() : new SafetyPass($this->maxDepth)];
    }
}
