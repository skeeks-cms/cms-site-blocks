<?php
namespace skeeks\siteblocks\template\liquid\element;

use skeeks\siteblocks\Pcre;
use Keepsuit\Liquid\Contracts\HasParseTreeVisitorChildren;
use Keepsuit\Liquid\Nodes\VariableLookup;
use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Parse\TokenType;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Support\UndefinedVariable;
use Keepsuit\Liquid\Tag;
use skeeks\siteblocks\template\liquid\Scope;
use skeeks\siteblocks\template\TemplateError;

/** Рабочий элемент платформы: {% cart_button item class: "…" %}. Меняются класс и подпись, поведение — нет. */
abstract class ElementTag extends Tag implements HasParseTreeVisitorChildren
{
    /** вид записи, которую принимает элемент */
    public const RECORD = '';
    /** @var list<string> */
    public const ARGS = ['class', 'label'];
    /** Что это, для описания источника и подсказок. */
    public const TITLE = '';
    /** @var list<string>|null поля записи, которые нужны элементу: остальные источник не загружает, и в готовый блок они не попадают. null — вся запись */
    public const FIELDS = null;

    public ?VariableLookup $record = null;
    /** @var array<string, mixed> */
    public array $args = [];

    public function parse(TagParseContext $context): static
    {
        $params = $context->params;
        $record = $params->isEnd() ? null : $params->expression();
        if (!$record instanceof VariableLookup) {
            throw new TemplateError('element.record', static::tagName().': первой указывается запись, например item');
        }
        $this->record = $record;
        while (!$params->isEnd()) {
            $params->consumeOrFalse(TokenType::Comma);
            $name = $params->consume(TokenType::Identifier)->data;
            if (!in_array($name, static::ARGS, true) || isset($this->args[$name])) {
                throw new TemplateError('element.argument', static::tagName().": нет параметра «{$name}» или он указан дважды, есть: ".implode(', ', static::ARGS));
            }
            $params->consume(TokenType::Colon);
            $this->args[$name] = $params->expression();
        }

        return $this;
    }

    public function parseTreeVisitorChildren(): array
    {
        return [$this->record, ...array_values($this->args)];
    }

    public function render(RenderContext $context): string
    {
        $scope = Scope::of($context);
        $record = $context->evaluate($this->record);
        if ($record === null || $record instanceof UndefinedVariable) { // записи не передали — нет и кнопки
            return '';
        }
        $record = $scope->record($record, static::RECORD);
        $record = static::FIELDS === null ? $record : array_intersect_key($record, array_flip(static::FIELDS));
        $args = [];
        foreach ($this->args as $name => $value) {
            $value = $context->evaluate($value);
            if ($value === null || $value instanceof UndefinedVariable) {
                continue;
            }
            if (!is_scalar($value) || strlen((string) $value) > 200 || ($name === 'class' && !Pcre::match('~^[\w\- ]*$~', (string) $value))) {
                throw new TemplateError('element.argument', static::tagName().": недопустимое значение параметра «{$name}»", $this->lineNumber());
            }
            $args[$name] = (string) $value;
        }
        $html = $scope->host->element(static::tagName(), $record, $args);
        $scope->budget->bytes(strlen($html));

        return $html;
    }
}
