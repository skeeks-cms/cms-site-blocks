<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Condition\Condition;
use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\Nodes\BodyNode;
use Keepsuit\Liquid\Nodes\Node;
use Keepsuit\Liquid\Nodes\Raw;
use Keepsuit\Liquid\Nodes\Text;
use Keepsuit\Liquid\ParsedTemplate;
use Keepsuit\Liquid\Tags;
use skeeks\siteblocks\template\liquid\element\ElementTag;
use skeeks\siteblocks\template\liquid\element\PartTag;

/**
 * Каким выйдет HTML шаблона, если пойти по первым ветвям всех условий, по вторым и так далее. Данных нет: вместо значений стоит «x».
 * По этим образцам до публикации видно, что шаблон не закрыл тег. Номера строк — те же, что в шаблоне.
 */
final class HtmlSamples
{
    /** На месте готовой части и блока: что там встанет, решает показ. */
    public const PLACE = '<sx-block></sx-block>';
    /** На месте рабочего элемента: ссылка или кнопка. */
    public const ELEMENT = '<sx-element></sx-element>';
    private const MAX = 10;

    private int $branches = 1;
    private int $line = 1;
    private int $depth = 0;

    private function __construct(private readonly Environment $environment, private readonly int $choice, private readonly int $maxDepth) {}

    /** @return list<string> */
    public static function of(ParsedTemplate $parsed, Environment $environment, int $maxDepth): array
    {
        $samples = [];
        for ($i = 0, $count = 1; $i < $count; $i++) {
            $walk = new self($environment, $i, $maxDepth);
            $samples[$walk->body($parsed->root->body)[0]] = true;
            $count = min(self::MAX, max($count, $walk->branches));
        }

        return array_map('strval', array_keys($samples));
    }

    /** @return array{0: string, 1: bool} HTML и «дальше выполнение не идёт» */
    private function body(?BodyNode $body): array
    {
        $html = '';
        foreach ($body?->children() ?? [] as $node) {
            [$piece, $stop] = $this->node($node);
            $html .= $piece;
            if ($stop) {
                return [$html, true];
            }
        }

        return [$html, false];
    }

    /** @return array{0: string, 1: bool} */
    private function node(Node $node): array
    {
        switch (true) {
            case $node instanceof Text:
            case $node instanceof Raw:
                return [$this->text($node->value, $node->lineNumber()), false];

            case $node instanceof Tags\RawTag:
                return [$this->text($node->getBody()->value, $node->getBody()->lineNumber()), false];

            case $node instanceof OutputNode:
                return ['x', false];

            case $node instanceof ElementTag:
                return [self::ELEMENT, false];

            case $node instanceof PartTag:
                return [$node->sample(), false];

            case $node instanceof Tags\IfTag: // и unless
            case $node instanceof Tags\CaseTag:
                $bodies = [];
                $else = false;
                foreach ($node->parseTreeVisitorChildren() as $condition) {
                    if ($condition instanceof Condition) {
                        $bodies[] = $condition->body;
                        $else = $else || $condition->else();
                    }
                }

                return $this->choose($else ? $bodies : [...$bodies, null]);

            case $node instanceof Tags\ForTag:
                [$body, $else] = $node->children() + [1 => null];

                return [$this->choose([$body, $else])[0], false]; // break кончает цикл, а не шаблон

            case $node instanceof Tags\TableRowTag:
                return ['<tr><td>'.$this->body(Peek::at($node, 'body'))[0].'</td></tr>', false];

            case $node instanceof Tags\RenderTag:
                $fragment = $this->depth < $this->maxDepth ? $this->environment->templatesCache->get(Peek::at($node, 'templateNameExpression')) : null;
                if (!$fragment instanceof ParsedTemplate) {
                    return ['', false];
                }
                $this->depth++;
                $html = $this->body($fragment->root->body)[0];
                $this->depth--;

                return [$this->depth ? $html : str_replace("\n", ' ', $html), false];

            case $node instanceof Tags\BreakTag:
            case $node instanceof Tags\ContinueTag:
                return ['', true];
        }

        return ['', false];
    }

    /** @param list<BodyNode|null> $bodies */
    private function choose(array $bodies): array
    {
        $this->branches = max($this->branches, count($bodies));

        return $this->body($bodies[$this->choice % count($bodies)]);
    }

    /** Пропущенные ветви и теги шаблона занимали строки: добавляем их, чтобы ошибка указала на свою. У фрагмента строки свои. */
    private function text(string $text, ?int $line): string
    {
        if ($this->depth) {
            return $text;
        }
        $gap = $line === null ? 0 : max(0, $line - $this->line);
        $this->line += $gap + substr_count($text, "\n");

        return str_repeat("\n", $gap).$text;
    }
}
