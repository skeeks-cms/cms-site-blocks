<?php
namespace skeeks\siteblocks\template\liquid\element;

use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Parse\TokenType;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\template\liquid\Scope;
use skeeks\siteblocks\template\TemplateError;

/**
 * Готовая часть страницы: {% part "breadcrumbs", class: "crumbs" %}. HTML собирает платформа, шаблон выбирает только место, класс и вид.
 *
 * Имя и параметры — строки, написанные прямо: значения сюда не попадают, поэтому всё известно ещё при проверке. Одна часть стоит на странице один раз (SafetyPass).
 */
final class PartTag extends Tag
{
    /** Имя => параметр => допустимые значения; null — класс CSS. Первое из перечисленных значений действует, если параметр не указан. */
    public const PARTS = ['text' => [], 'breadcrumbs' => ['class' => null], 'schema' => ['type' => ['article', 'news']]];

    public string $part = '';
    /** @var array<string, string> */
    public array $args = [];

    public static function tagName(): string
    {
        return 'part';
    }

    public function parse(TagParseContext $context): static
    {
        if ($context->getParseContext()->isPartial()) {
            throw new TemplateError('part.place', 'Готовая часть ставится в самом шаблоне страницы, а не во фрагменте');
        }
        $params = $context->params;
        $name = $params->isEnd() ? null : $params->expression();
        if (!is_string($name) || !isset(self::PARTS[$name])) {
            throw new TemplateError('part.unknown', (is_string($name) ? 'Готовой части «'.mb_substr($name, 0, 40).'» нет' : 'Имя готовой части пишется прямо, в кавычках').', есть: '.implode(', ', array_keys(self::PARTS)));
        }
        $this->part = $name;
        while (!$params->isEnd()) {
            $params->consumeOrFalse(TokenType::Comma);
            $argument = $params->consume(TokenType::Identifier)->data;
            if (!array_key_exists($argument, self::PARTS[$name]) || isset($this->args[$argument])) {
                throw new TemplateError('part.argument', "Часть «{$name}»: нет параметра «{$argument}» или он указан дважды".(self::PARTS[$name] ? ', есть: '.implode(', ', array_keys(self::PARTS[$name])) : ', параметров у неё нет'));
            }
            $params->consume(TokenType::Colon);
            $value = $params->expression();
            $values = self::PARTS[$name][$argument];
            if (!is_string($value) || !($values === null ? strlen($value) <= 200 && Pcre::match('~^[\w\- ]*$~D', $value) : in_array($value, $values, true))) {
                throw new TemplateError('part.argument', "Часть «{$name}», параметр «{$argument}»: ".($values === null ? 'класс CSS в кавычках, без вывода значений' : 'одно из '.implode(', ', $values).', в кавычках'));
            }
            $this->args[$argument] = $value;
        }
        foreach (self::PARTS[$name] as $argument => $values) {
            $values === null or $this->args[$argument] ??= $values[0];
        }

        return $this;
    }

    public function render(RenderContext $context): string
    {
        $html = Scope::of($context)->host->element(self::tagName(), [], ['name' => $this->part] + $this->args);
        Scope::of($context)->budget->bytes(strlen($html));

        return $html;
    }
}
