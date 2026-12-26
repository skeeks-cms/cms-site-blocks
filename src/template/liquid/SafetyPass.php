<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Condition\Condition;
use Keepsuit\Liquid\Contracts\HasParseTreeVisitorChildren;
use Keepsuit\Liquid\Contracts\NodeVisitor;
use Keepsuit\Liquid\Nodes\BodyNode;
use Keepsuit\Liquid\Nodes\Document;
use Keepsuit\Liquid\Nodes\Node;
use Keepsuit\Liquid\Nodes\Raw;
use Keepsuit\Liquid\Nodes\Text;
use Keepsuit\Liquid\Nodes\Variable;
use Keepsuit\Liquid\Tags;
use skeeks\siteblocks\template\TemplateError;

/**
 * Обязательный проход по разобранному шаблону: для каждого вывода выясняет место в HTML по всем
 * ветвям, ставит экранирующий узел и счётчик расхода. Подключён штатным расширением движка,
 * поэтому фрагменты проходят его сами. Незнакомый узел — ошибка, а не пропуск.
 */
final class SafetyPass implements NodeVisitor
{
    /** @var \SplObjectStorage<Variable, string> */
    private \SplObjectStorage $places;
    /** @var \SplObjectStorage<object, null> до тела ветви ведут два пути, обработать его нужно один раз */
    private \SplObjectStorage $seen;

    private int $depth = 0;

    public function __construct(private readonly int $maxDepth) {}

    public function enterNode(Node $node): void
    {
        if (!$node instanceof Document) {
            return;
        }
        $this->places = new \SplObjectStorage;
        $this->seen = new \SplObjectStorage;
        $end = $this->body($node->body, HtmlState::text(), null);
        if ($end !== null && !$end->isText()) {
            throw new TemplateError('html.syntax', "HTML шаблона обрывается внутри тега <{$end->tag}>");
        }
        $this->rewrite($node);
        $this->seen = new \SplObjectStorage;
        $this->sweep($node);
    }

    public function leaveNode(Node $node): void {}

    /** @return HtmlState|null null — дальше выполнение не идёт (break, continue) */
    private function body(?BodyNode $body, HtmlState $state, ?HtmlState $loop): ?HtmlState
    {
        // Движок сам ограничивает не все теги: 2000 вложенных if он разбирал и показывал.
        if ($this->depth >= $this->maxDepth) {
            throw new TemplateError('limit.depth', "Теги вложены глубже {$this->maxDepth}");
        }
        $this->depth++;
        try {
            return $this->nodes($body, $state, $loop);
        } finally {
            $this->depth--;
        }
    }

    private function nodes(?BodyNode $body, HtmlState $state, ?HtmlState $loop): ?HtmlState
    {
        foreach ($body?->children() ?? [] as $node) {
            if ($state === null) {
                if ($node instanceof Text && trim($node->value) === '') {
                    continue;
                }
                throw new TemplateError('flow.dead', 'После break или continue ничего не выполняется', $node->lineNumber());
            }
            $state = $this->node($node, $state, $loop);
        }

        return $state;
    }

    private function node(Node $node, HtmlState $state, ?HtmlState $loop): ?HtmlState
    {
        $line = $node->lineNumber();
        switch (true) {
            case $node instanceof Text:
            case $node instanceof Raw:
                return $state->feed($node->value, $line);

            case $node instanceof Tags\RawTag:
                return $state->feed($node->getBody()->value, $line);

            case $node instanceof Variable:
                [$place, $next] = $state->output($line);
                if ($place !== 'text' && in_array('raw', array_column($node->filters, 0), true)) {
                    throw new TemplateError('output.raw', 'Готовый HTML (raw) выводится только между тегами', $line);
                }
                $this->places[$node] = $place;

                return $next;

            case $node instanceof Tags\IfTag: // и unless: он наследник
            case $node instanceof Tags\CaseTag:
                $ends = [];
                $hasElse = false;
                foreach ($node->parseTreeVisitorChildren() as $condition) {
                    if ($condition instanceof Condition) {
                        $ends[] = $this->body($condition->body, $state, $loop);
                        $hasElse = $hasElse || $condition->else();
                    }
                }
                if (!$hasElse) {
                    $ends[] = $state;
                }

                return $this->merge($ends, $node);

            case $node instanceof Tags\ForTag:
                $blocks = $node->children();
                $start = $state;
                // Второй заход, если после тела состояние строже, чем до него.
                for ($pass = 0; ; $pass++) {
                    $end = $this->merge([$start, $this->body($blocks[0], $start, $start)], $node);
                    if ($end == $start) {
                        break;
                    }
                    if ($pass > 0) {
                        throw $this->branches($node);
                    }
                    $start = $end;
                }

                return $this->merge([$start, $this->body($blocks[1] ?? null, $state, $loop)], $node);

            case $node instanceof Tags\TableRowTag: // сам печатает <tr> и <td>
                $this->requireText($state, $node);
                foreach ($node->parseTreeVisitorChildren() as $child) {
                    if ($child instanceof BodyNode) {
                        $this->requireText($this->body($child, $state, $state) ?? $state, $node);
                    }
                }

                return $state;

            case $node instanceof Tags\BreakTag:
            case $node instanceof Tags\ContinueTag:
                if ($loop === null) {
                    throw new TemplateError('flow.outside', 'break и continue работают только внутри for', $line);
                }
                if ($state->join($loop) != $loop) {
                    throw $this->branches($node);
                }

                return null;

            case $node instanceof Tags\AssignTag:
                return $state;

            case $node instanceof Tags\RenderTag:
            case $node instanceof element\ElementTag:
                $this->requireText($state, $node);

                return $state;
        }

        throw new TemplateError('tag.unknown', 'Проверка не знает узла '.get_class($node), $line);
    }

    /** @param list<HtmlState|null> $states */
    private function merge(array $states, Node $node): ?HtmlState
    {
        $result = null;
        foreach ($states as $state) {
            if ($state !== null) {
                $result = $result === null ? $state : ($result->join($state) ?? throw $this->branches($node));
            }
        }

        return $result;
    }

    private function branches(Node $node): TemplateError
    {
        return new TemplateError('html.branches', 'Ветви условия или повторы цикла обрывают HTML в разных местах: тег и кавычки закрываются в той же ветви', $node->lineNumber());
    }

    private function requireText(HtmlState $state, Node $node): void
    {
        if (!$state->isText()) {
            throw new TemplateError('html.place', "Тег {$node->debugLabel()} ставится только между тегами HTML", $node->lineNumber());
        }
    }

    /** Замена узлов вывода и счётчики. */
    private function rewrite(object $node): void
    {
        if (isset($this->seen[$node])) {
            return;
        }
        $this->seen[$node] = null;
        foreach (self::parts($node) as $part) {
            $this->rewrite($part);
        }
        if (!$node instanceof BodyNode) {
            return;
        }
        $steps = 1;
        $bytes = 0;
        $children = [];
        foreach ($node->children() as $child) {
            if ($child instanceof Text || $child instanceof Raw) {
                $bytes += strlen($child->value);
            } elseif ($child instanceof Tags\RawTag) {
                $bytes += strlen($child->getBody()->value);
            } else {
                $steps += self::weight($child);
            }
            if ($child instanceof Variable && isset($this->places[$child])) {
                $child = new OutputNode($child, $this->places[$child]);
            }
            $children[] = $child;
        }
        $node->setChildren([new GuardNode($steps, $bytes), ...$children]);
    }

    /** Сколько выражений считает узел за один проход, без вложенных тел: у них свой счётчик. */
    private static function weight(mixed $node): int
    {
        $weight = 1;
        foreach (self::parts($node) as $part) {
            $weight += $part instanceof BodyNode ? 0 : self::weight($part);
        }

        return $weight;
    }

    /**
     * Вложенное узла по обоим путям движка: по одному из них часть тегов своё тело не отдаёт.
     *
     * @return list<object>
     */
    private static function parts(mixed $node): array
    {
        $parts = [];
        foreach ([$node instanceof Node ? $node->children() : [], $node instanceof HasParseTreeVisitorChildren ? $node->parseTreeVisitorChildren() : []] as $list) {
            foreach ($list as $part) {
                if (is_object($part)) {
                    $parts[spl_object_id($part)] = $part;
                }
            }
        }

        return array_values($parts);
    }

    /** Последняя сверка: ни одного тела без счётчика и ни одного вывода без экранирования. */
    private function sweep(object $node): void
    {
        if (isset($this->seen[$node])) {
            return;
        }
        $this->seen[$node] = null;
        if ($node instanceof BodyNode) {
            foreach ($node->children() as $i => $child) {
                if ($child instanceof Variable || ($i === 0) !== ($child instanceof GuardNode)) {
                    throw new TemplateError('internal.sweep', 'Вывод или тело шаблона прошло мимо экранирования', $child->lineNumber());
                }
            }
        }
        foreach (self::parts($node) as $part) {
            $this->sweep($part);
        }
    }
}
