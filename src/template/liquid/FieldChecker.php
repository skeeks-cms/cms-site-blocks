<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Condition\Condition;
use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\Nodes\BodyNode;
use Keepsuit\Liquid\Nodes\BracketKey;
use Keepsuit\Liquid\Nodes\Literal;
use Keepsuit\Liquid\Nodes\Node;
use Keepsuit\Liquid\Nodes\RangeLookup;
use Keepsuit\Liquid\Nodes\Variable;
use Keepsuit\Liquid\Nodes\VariableLookup;
use Keepsuit\Liquid\ParsedTemplate;
use Keepsuit\Liquid\Tags;
use skeeks\siteblocks\template\CheckResult;
use skeeks\siteblocks\template\Issue;
use skeeks\siteblocks\template\Limits;
use skeeks\siteblocks\template\Template;
use skeeks\siteblocks\template\Type;
use skeeks\siteblocks\template\liquid\element\ElementTag;
use skeeks\siteblocks\template\liquid\element\PartTag;

/**
 * Проверка полей до публикации. Ничего не выполняет: проходит все ветви, знает вид переменных
 * цикла, присваиваний и параметров фрагментов. Заодно собирает поля, которые нужно загрузить.
 *
 * Значение внутри проверки — [Type|null, число пройденных связей, путь]. null — вид неизвестен (литерал nil).
 */
final class FieldChecker
{
    /** @var array<string, Issue> */
    private array $issues = [];
    /** @var array<string, true> */
    private array $uses = [];
    /** @var array<string, array<string, true>> поля фрагмента относительно его параметров */
    private array $fragmentUses = [];
    /** @var array<string, true> готовые части страницы */
    private array $parts = [];
    /** @var array<string, list<array<string, string>>> часть => её параметры в каждом месте, где она стоит */
    private array $partArgs = [];
    /** @var array<string, true> поля, выведенные через raw */
    private array $raw = [];
    private string $code = '';
    private ?int $line = null;
    private int $depth = 0;

    public function __construct(
        private readonly Environment $environment,
        private readonly FragmentStore $fragments,
        private readonly Limits $limits,
    ) {}

    public function check(Template $template, ParsedTemplate $parsed): CheckResult
    {
        $this->template($template, $parsed);
        $uses = array_keys($this->uses);
        sort($uses);

        return new CheckResult(array_values($this->issues), $uses, array_map('strval', array_keys($this->fragmentUses)), parts: array_keys($this->parts), raw: array_keys($this->raw), partArgs: $this->partArgs);
    }

    private function template(Template $template, ParsedTemplate $parsed): void
    {
        [$code, $line, $this->code, $this->line] = [$this->code, $this->line, $template->code, null];
        $env = ['data' => [], 'set' => []];
        foreach ($template->params as $name => $type) {
            $env['data'][$name] = [$type, 0, $name];
        }
        $this->body($parsed->root->body, $env);
        [$this->code, $this->line] = [$code, $line];
    }

    private function body(?BodyNode $body, array $env): array
    {
        foreach ($body?->children() ?? [] as $node) {
            $this->line = $node->lineNumber() ?? $this->line;
            $env = $this->node($node, $env);
        }

        return $env;
    }

    private function node(Node $node, array $env): array
    {
        $line = $this->line;
        switch (true) {
            case $node instanceof OutputNode:
                [$type] = $this->variable($node->variable, $env);
                if ($type?->kind === 'markup') {
                    if ($node->place !== 'text') {
                        $this->issue('output.raw', 'Готовый HTML выводится только между тегами');
                    }
                } elseif ($type !== null && !$type->isScalar() && $type->kind !== 'html') {
                    $this->issue('output.type', "Целиком не выводится: {$type->label()}");
                }

                return $env;

            case $node instanceof Tags\AssignTag:
                $name = Peek::at($node, 'to');
                $value = $this->variable(Peek::at($node, 'from'), $env);
                if (isset($env['data'][$name]) || in_array($name, ['forloop', 'tablerowloop', 'self'], true)) {
                    $this->issue('variable.taken', "Имя «{$name}» занято данными");
                } else {
                    $env['set'][$name] = $value;
                }

                return $env;

            case $node instanceof Tags\IfTag:
            case $node instanceof Tags\CaseTag:
                $ends = [$env];
                foreach ($node->parseTreeVisitorChildren() as $condition) {
                    if ($condition instanceof Condition) {
                        $this->line = $line;
                        $this->condition($condition, $env);
                        $ends[] = $this->body($condition->body, $env);
                    }
                }

                return $this->merge($ends);

            case $node instanceof Tags\ForTag:
                $item = $this->collection(Peek::at($node, 'collection'), $env);
                foreach (['from', 'limit'] as $bound) {
                    $this->number(Peek::at($node, $bound), $env);
                }
                [$body, $else] = $node->children() + [1 => null];

                return $this->loop($body, $else, $env, [Peek::at($node, 'variableName') => $item, 'forloop' => [self::forloop(), 0, 'forloop']]);

            case $node instanceof Tags\TableRowTag:
                $item = $this->collection(Peek::at($node, 'collectionName'), $env);
                foreach (Peek::at($node, 'attributes') as $name => $value) {
                    if (!in_array($name, ['cols', 'limit', 'offset'], true)) {
                        $this->issue('tag.argument', "У tablerow нет параметра «{$name}»");
                    }
                    $this->number($value, $env);
                }

                return $this->loop(Peek::at($node, 'body'), null, $env, [Peek::at($node, 'variableName') => $item, 'tablerowloop' => [self::rowloop(), 0, 'tablerowloop']]);

            case $node instanceof Tags\RenderTag:
                $this->fragment($node, $env);

                return $env;

            case $node instanceof PartTag:
                $this->parts[$node->part] = true;
                $this->partArgs[$node->part][] = $node->args;

                return $env;

            case $node instanceof ElementTag:
                [$type, , $path] = $this->lookup($node->record, $env);
                foreach ($path === '' ? [] : ($node::FIELDS ?? ['*']) as $field) { // «*» — элементу может понадобиться любое поле записи
                    $this->uses["$path.$field"] = true;
                }
                if ($type !== null && !($type->kind === 'object' && $type->name === $node::RECORD)) {
                    $this->issue('element.record', "{$node->debugLabel()} принимает запись «".$node::RECORD."», здесь {$type->label()}".($type->kind === 'object' ? '' : ". Запись передают целиком: {% {$node::tagName()} item %}"));
                }
                foreach ($node->args as $name => $value) {
                    [$type] = $this->expression($value, $env);
                    if ($type !== null && !$type->isScalar()) {
                        $this->issue('element.argument', "Параметр «{$name}» — строка, здесь {$type->label()}");
                    }
                }
        }

        return $env;
    }

    /** @param array<string, array> $variables */
    private function loop(?BodyNode $body, ?BodyNode $else, array $env, array $variables): array
    {
        $inside = $env;
        // Два захода: присвоенное в конце тела видно в начале следующего повтора.
        for ($pass = 0; $pass < 2; $pass++) {
            $end = $this->body($body, ['data' => $variables + $inside['data'], 'set' => array_diff_key($inside['set'], $variables)]);
            $inside = $this->merge([$inside, ['data' => $env['data'], 'set' => $end['set']]]);
        }

        return $this->merge([$inside, $this->body($else, $env)]);
    }

    private function merge(array $ends): array
    {
        $result = array_shift($ends);
        foreach ($ends as $end) {
            foreach ($end['set'] as $name => $value) {
                $known = $result['set'][$name] ?? $value;
                $same = $known[0] === null || $value[0] === null || $known[0]->same($value[0]) || ($known[0]->isNumber() && $value[0]->isNumber());
                $result['set'][$name] = $same ? ($known[0] === null ? $value : $known) : ['mixed', 0, $name];
            }
        }

        return $result;
    }

    private function condition(?Condition $condition, array $env): void
    {
        for (; $condition !== null; $condition = Peek::at($condition, 'childCondition')) {
            if ($condition->else()) {
                return;
            }
            $operator = Peek::at($condition, 'operator');
            [$left] = $this->expression(Peek::at($condition, 'left'), $env);
            [$right] = $this->expression(Peek::at($condition, 'right'), $env);
            if ($operator === null || $left === null || $right === null) {
                continue;
            }
            $ok = match ($operator) {
                // Движок на разных видах бросает ошибку, и блок пропал бы целиком.
                '<', '>', '<=', '>=' => ($left->isNumber() && $right->isNumber()) || ($left->kind === 'date' && $right->kind === 'date'),
                'contains' => ($left->kind === 'list' ? ($left->item === null || $left->item->isScalar()) : in_array($left->kind, ['string', 'url', 'html'], true)) && $right->isScalar(),
                default => ($left->isScalar() || $left->kind === 'html') && ($right->isScalar() || $right->kind === 'html'),
            };
            if (!$ok) {
                $this->issue('condition.type', "Так не сравнивают: {$left->label()} $operator {$right->label()}".(self::hint($left) ?: self::hint($right)));
            }
        }
    }

    private function fragment(Tags\RenderTag $node, array $env): void
    {
        $name = Peek::at($node, 'templateNameExpression');
        if (Peek::at($node, 'variableNameExpression') !== null || Peek::at($node, 'aliasName') !== null) {
            $this->issue('fragment.form', 'Во фрагмент передают именованные параметры: {% render "код", имя: значение %}');
        }
        $fragment = $this->fragments->get($name);
        $given = [];
        foreach (Peek::at($node, 'attributes') as $param => $value) {
            $value = $this->expression($value, $env);
            $expected = $fragment->params[$param] ?? null;
            if ($expected === null) {
                $this->issue('fragment.param', "У фрагмента «{$name}» нет параметра «{$param}», есть: ".implode(', ', array_keys($fragment->params)));
            } elseif ($value[0] !== null && !self::fits($expected, $value[0])) {
                $this->issue('fragment.param', "Фрагмент «{$name}», параметр «{$param}»: нужна {$expected->label()}, передано {$value[0]->label()}");
            } else {
                $given[$param] = $value;
            }
        }
        foreach ($fragment->params as $param => $type) {
            if (!$type->optional && !array_key_exists($param, Peek::at($node, 'attributes'))) {
                $this->issue('fragment.param', "Фрагменту «{$name}» не передан параметр «{$param}»");
            }
        }
        if ($this->depth >= $this->limits->fragmentDepth) {
            $this->issue('fragment.depth', "Фрагменты вложены глубже {$this->limits->fragmentDepth}");

            return;
        }

        if (!isset($this->fragmentUses[$name])) {
            $outer = $this->uses;
            $this->uses = [];
            $this->depth++;
            $this->template($fragment, $this->environment->templatesCache->get($name));
            $this->depth--;
            $this->fragmentUses[$name] = $this->uses;
            $this->uses = $outer;
        }
        // Поля фрагмента — это поля того, что в него передали.
        foreach ($this->fragmentUses[$name] as $use => $_) {
            $param = substr($use, 0, strcspn($use, '.['));
            if (isset($given[$param]) && $given[$param][2] !== '') {
                $this->uses[$given[$param][2].substr($use, strlen($param))] = true;
            }
        }
    }

    private static function fits(Type $expected, Type $given): bool
    {
        return $expected->same($given)
            || ($expected->isNumber() && $given->isNumber())
            || ($expected->kind === 'string' && $given->isScalar())
            || ($expected->kind === 'url' && $given->kind === 'string');
    }

    /** @return array{0: ?Type, 1: int, 2: string} элемент списка */
    private function collection(mixed $expression, array $env): array
    {
        $value = $this->expression($expression, $env);
        if ($value[0]?->kind === 'list') {
            return [$value[0]->item, $value[1] + ($value[0]->item?->link ? 1 : 0), $value[2] === '' ? '' : $value[2].'[]'];
        }
        if ($value[0] !== null || !$expression instanceof VariableLookup) {
            $this->issue('loop.type', 'Цикл идёт по списку'.($value[0] ? ", здесь {$value[0]->label()}" : ''));
        }

        return [null, 0, ''];
    }

    private function number(mixed $expression, array $env): void
    {
        if ($expression === null) {
            return;
        }
        [$type] = $this->expression($expression, $env);
        if ($type !== null && !$type->isNumber()) {
            $this->issue('loop.bound', "Границы цикла — числа, здесь {$type->label()}");
        }
    }

    /** @return array{0: ?Type, 1: int, 2: string} */
    private function variable(Variable $variable, array $env): array
    {
        $value = $this->expression($variable->name, $env);
        foreach ($variable->filters as [$name, $args, $named]) {
            $signature = SiteFilters::SIGNATURES[$name] ?? null;
            if ($signature === null) {
                $this->issue('filter.unknown', "Функции «{$name}» нет".($name === 'escape' || $name === 'h' ? ': экранирование выполняется само' : '. Есть: '.implode(', ', array_keys(SiteFilters::SIGNATURES))).($value[0] ? self::hint($value[0]) : ''));

                return [null, 0, ''];
            }
            [$input, $output, $required, $optional] = $signature;
            if ($value[0] !== null && !self::accepts($input, $value[0])) {
                $this->issue('filter.type', "Функция «{$name}» не работает с этим видом: {$value[0]->label()}".self::hint($value[0]));
            }
            if ($named !== [] || count($args) < count($required) || count($args) > count($required) + count($optional)) {
                $this->issue('filter.arguments', "Функция «{$name}»: неверное число параметров");
            }
            foreach (array_values($args) as $i => $arg) {
                [$type] = $this->expression($arg, $env);
                $kind = [...$required, ...$optional][$i] ?? 'any';
                if ($type !== null && !self::accepts($kind, $type)) {
                    $this->issue('filter.type', "Функция «{$name}», параметр ".($i + 1).": не подходит {$type->label()}");
                }
            }
            if ($name === 'raw' && $value[2] !== '') {
                $this->raw[$value[2]] = true;
            }
            if ($name === 'thumb') { // написанное прямо видно сразу, остальное сверяется при показе
                $literal = fn (int $i, string $is) => $is(array_values($args)[$i] ?? null) ? array_values($args)[$i] : null;
                $error = SiteFilters::thumbError($literal(0, 'is_int'), $literal(1, 'is_int'), $literal(2, 'is_scalar'), $literal(3, 'is_scalar'));
                $error and $this->issue('filter.thumb', $error);
            }
            $value = match ($output) {
                '=' => $value,
                'item' => [$value[0]?->item, $value[1] + ($value[0]?->item?->link ? 1 : 0), $value[2] === '' ? '' : $value[2].'[]'],
                'int' => [Type::int(), 0, ''],
                'url' => [Type::url(), 0, ''],
                'html' => [Type::html(), 0, ''],
                default => [Type::string(), 0, ''],
            };
        }

        return $value;
    }

    private static function hint(Type $type, string $name = ''): string
    {
        return isset($type->hints[$name]) ? '. '.$type->hints[$name] : '';
    }

    private static function accepts(string $kind, Type $type): bool
    {
        return match ($kind) {
            'text' => $type->isScalar() && $type->kind !== 'bool',
            'number' => $type->isNumber(),
            default => $kind === 'any' || $type->kind === $kind,
        };
    }

    /** @return array{0: ?Type, 1: int, 2: string} */
    private function expression(mixed $expression, array $env): array
    {
        if ($expression instanceof VariableLookup) {
            return $this->lookup($expression, $env);
        }
        if ($expression instanceof RangeLookup) {
            $this->number($expression->start, $env);
            $this->number($expression->end, $env);

            return [Type::list(Type::int()), 0, ''];
        }

        return [match (true) {
            is_string($expression) => Type::string(),
            is_int($expression) => Type::int(),
            is_float($expression) => Type::float(),
            is_bool($expression) => Type::bool(),
            default => null, // nil, empty, blank
        }, 0, ''];
    }

    /** @return array{0: ?Type, 1: int, 2: string} */
    private function lookup(VariableLookup $lookup, array $env): array
    {
        $nothing = [null, 0, ''];
        $value = $env['data'][$lookup->name] ?? $env['set'][$lookup->name] ?? null;
        if ($value === null) {
            $this->issue('field.unknown', "Нет значения «{$lookup->name}», есть: ".implode(', ', array_keys($env['data'] + $env['set'])));

            return $nothing;
        }
        [$type, $links, $path] = $value;
        if ($type === 'mixed') {
            $this->issue('variable.mixed', "«{$lookup->name}» в разных ветвях хранит разное");

            return $nothing;
        }
        $shown = $lookup->name;
        foreach ($lookup->lookups as $key) {
            if ($type === null) {
                return $nothing;
            }
            if ($key instanceof VariableLookup) {
                $this->issue('field.dynamic', "Имя поля после «{$shown}» пишется прямо, а не берётся из значения");

                return $nothing;
            }
            $name = (string) $key;
            if ($type->kind === 'list') {
                if ($name === 'size' && !$key instanceof BracketKey) {
                    // Названо только число — список всё равно нужен: иначе источник его не загрузит, и выйдет ноль.
                    $path === '' || str_starts_with($path, 'forloop') || str_starts_with($path, 'tablerowloop') || $this->uses[$path] = true;
                    [$type, $links] = [Type::int(), 0];
                    $path = '';
                    $shown .= '.size';
                    continue;
                }
                if (is_int($key) || (in_array($name, ['first', 'last'], true) && !$key instanceof BracketKey)) {
                    $type = $type->item;
                    $next = $path === '' ? '' : $path.'[]';
                } else {
                    $this->issue('field.unknown', "У списка «{$shown}» нет «{$name}», есть size, first, last");

                    return $nothing;
                }
            } else {
                $fields = $type->isRecord() ? $type->fields() : [];
                if (!isset($fields[$name])) {
                    $this->issue('field.unknown', $fields ? "У «{$shown}» нет поля «{$name}», есть: ".implode(', ', array_keys($type->names())).self::hint($type, strtolower((string) $name)) : "«{$shown}» — {$type->label()}, полей у него нет");

                    return $nothing;
                }
                $type = $fields[$name];
                $next = $path === '' ? '' : "$path.$name";
            }
            $path = $next;
            $shown .= ".$name";
            $links += $type?->link ? 1 : 0;
            if ($links > $this->limits->links) {
                $this->issue('field.depth', "«{$shown}» — дальше {$this->limits->links} связей от записи");

                return $nothing;
            }
        }
        if ($path !== '' && !str_starts_with($path, 'forloop') && !str_starts_with($path, 'tablerowloop')) {
            $this->uses[$path] = true;
        }

        return [$type, $links, $path];
    }

    private static function forloop(): Type
    {
        return Type::object('forloop', fn () => [
            'first' => Type::bool(), 'last' => Type::bool(), 'index' => Type::int(), 'index0' => Type::int(),
            'rindex' => Type::int(), 'rindex0' => Type::int(), 'length' => Type::int(), 'parentloop' => self::forloop(),
        ]);
    }

    private static function rowloop(): Type
    {
        return Type::object('tablerowloop', array_fill_keys(['col', 'col0', 'index', 'index0', 'rindex', 'rindex0', 'length', 'row'], Type::int())
            + array_fill_keys(['col_first', 'col_last', 'first', 'last'], Type::bool()));
    }

    private function issue(string $code, string $message): void
    {
        $this->issues["$code:{$this->code}:{$this->line}:$message"] ??= new Issue($code, $message, $this->code, $this->line);
    }
}
