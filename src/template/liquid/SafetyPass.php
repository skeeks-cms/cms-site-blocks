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
use skeeks\siteblocks\page\MoreParts;
use skeeks\siteblocks\template\Issue;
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

    /** @var array<string, Issue>|null найденное проверкой; null — это показ, и первая же ошибка его прекращает */
    private ?array $issues = null;
    private ?\Closure $report = null;
    private string $code = '';

    /** @param bool $collect проверка до публикации: назвать все ошибки сразу. Показывать разобранное так нельзя */
    public function __construct(private readonly int $maxDepth, private readonly bool $collect = false)
    {
        if ($collect) {
            $this->issues = [];
            $this->report = function (TemplateError $error): void {
                $this->issues["{$error->issueCode}:{$this->code}:{$error->lineNumber}:{$error->getMessage()}"] ??= new Issue($error->issueCode, $error->getMessage(), $this->code, $error->lineNumber);
            };
        }
    }

    /** @return list<Issue> */
    public function takeIssues(): array
    {
        $issues = array_values($this->issues ?? []);
        $this->issues = $this->collect ? [] : null;

        return $issues;
    }

    /** Показ на этом кончается, проверка запоминает и идёт дальше. */
    private function fail(TemplateError $error): void
    {
        $this->report ? ($this->report)($error) : throw $error;
    }

    public function enterNode(Node $node): void
    {
        if (!$node instanceof Document) {
            return;
        }
        $this->code = (string) $node->name;
        $this->places = new \SplObjectStorage;
        $this->seen = new \SplObjectStorage;
        $end = $this->body($node->body, HtmlState::text(), null);
        if ($end !== null && !$end->isText()) {
            $this->fail(new TemplateError('html.syntax', "HTML шаблона обрывается внутри тега <{$end->tag}>"));
        }
        $this->once($node->body, []);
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
                $this->fail(new TemplateError('flow.dead', 'После break или continue ничего не выполняется', $node->lineNumber()));

                return null;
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
                return $state->feed($node->value, $line, $this->report);

            case $node instanceof Tags\RawTag:
                return $state->feed($node->getBody()->value, $line, $this->report);

            case $node instanceof Variable:
                try {
                    [$place, $next] = $state->output($line);
                } catch (TemplateError $error) {
                    $this->fail($error);
                    [$place, $next] = ['text', $state];
                }
                if ($place !== 'text' && in_array('raw', array_column($node->filters, 0), true)) {
                    $this->fail(new TemplateError('output.raw', 'Готовый HTML (raw) выводится только между тегами', $line));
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
                        $this->fail($this->branches($node));
                        break;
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
                    $this->fail(new TemplateError('flow.outside', 'break и continue работают только внутри for', $line));
                } elseif ($state->join($loop) != $loop) {
                    $this->fail($this->branches($node));
                }

                return null;

            case $node instanceof Tags\AssignTag:
                return $state;

            case $node instanceof Tags\RenderTag:
            case $node instanceof element\ElementTag:
            case $node instanceof element\PartTag:
                $this->requireText($state, $node);

                return $state;
        }

        throw new TemplateError('tag.unknown', 'Проверка не знает узла '.get_class($node), $line);
    }

    /**
     * Готовая часть на странице одна; части других пакетов (MoreParts) повторять можно, но не в цикле. В разных ветвях одного условия её можно поставить дважды: выведется одна.
     *
     * @param array<string, true> $seen уже стоящие к этому месту
     * @return array<string, true>
     */
    private function once(?BodyNode $body, array $seen, bool $inLoop = false): array
    {
        foreach ($body?->children() ?? [] as $node) {
            if ($node instanceof element\PartTag) {
                if ($inLoop || isset($seen[$node->part]) && !isset(MoreParts::all()[$node->part])) {
                    $this->fail(new TemplateError('part.twice', "Готовая часть «{$node->part}» стоит на странице один раз".($inLoop ? ', а не в цикле' : ': в другой ветви — только через else того же условия'), $node->lineNumber()));
                }
                $seen[$node->part] = true;
                continue;
            }
            $inner = $seen;
            foreach (self::parts($node) as $part) {
                $part = $part instanceof Condition ? $part->body : $part;
                if ($part instanceof BodyNode) {
                    $inner += $this->once($part, $seen, $inLoop || $node instanceof Tags\ForTag || $node instanceof Tags\TableRowTag);
                }
            }
            $seen = $inner;
        }

        return $seen;
    }

    /** @param list<HtmlState|null> $states */
    private function merge(array $states, Node $node): ?HtmlState
    {
        $result = null;
        foreach ($states as $state) {
            if ($state !== null) {
                $joined = $result === null ? $state : $result->join($state);
                if ($joined === null) {
                    $this->fail($this->branches($node));

                    return HtmlState::text();
                }
                $result = $joined;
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
            $this->fail(new TemplateError('html.place', "Тег {$node->debugLabel()} ставится только между тегами HTML", $node->lineNumber()));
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
            // До вывода после break проход не дошёл: проверка об этом уже сказала, а показ остановился раньше.
            if ($child instanceof Variable && (isset($this->places[$child]) || $this->collect)) {
                $child = new OutputNode($child, $this->places[$child] ?? 'text');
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
