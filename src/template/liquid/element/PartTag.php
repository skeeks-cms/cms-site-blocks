<?php
namespace skeeks\siteblocks\template\liquid\element;

use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Parse\TokenType;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;
use skeeks\siteblocks\page\MoreParts;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\template\liquid\HtmlSamples;
use skeeks\siteblocks\template\liquid\Scope;
use skeeks\siteblocks\template\TemplateError;

/**
 * Готовая часть страницы: {% part "breadcrumbs", class: "crumbs" %}. HTML собирает платформа, шаблон выбирает только место, класс и вид.
 *
 * Имя и параметры — строки, написанные прямо: значения сюда не попадают, поэтому всё известно ещё при проверке. Одна часть стоит на странице один раз (SafetyPass).
 */
class PartTag extends Tag
{
    /** Подпись: простой текст. */
    public const TEXT = 'text';
    /** Да или нет: true и false без кавычек. */
    public const FLAG = 'flag';
    /** Раздел сайта: код, путь или номер. */
    protected const SECTION = 'section';
    /** Дополнительное поле записи: код. */
    protected const FIELD = 'field';
    private const LABEL = 60;

    /** Имя => параметр => допустимые значения; null — класс CSS, TEXT, SECTION, FIELD. Первое из перечисленных значений действует, если параметр не указан. */
    public const PARTS = ['text' => [], 'breadcrumbs' => ['class' => null], 'schema' => ['type' => ['article', 'news']]];
    /** @var array<string, string> части, которые здесь не ставятся => почему */
    protected const ELSEWHERE = ['search' => self::AREA, 'login' => self::AREA, 'mobile-menu' => self::AREA, 'map' => self::WRAPPER, 'choices' => self::WRAPPER, 'more' => self::WRAPPER, 'catalog' => self::RECORDS];
    protected const RECORDS = 'ставится только на странице бренда или коллекции: шаблон с purpose=page и source=brand или collection';
    protected const WRAPPER = 'ставится только в обёртке (wrapper) шаблона блока';
    private const AREA = 'ставится только в шаблоне шапки или подвала';

    public string $part = '';
    /** @var array<string, string|bool> */
    public array $args = [];

    public static function tagName(): string
    {
        return 'part';
    }

    /** Части, которые ставятся здесь: имя => параметры. */
    public static function parts(): array
    {
        return static::PARTS;
    }

    /** Почему часть здесь не ставится; null — такой нет вовсе. */
    protected static function elsewhere(string $name): ?string
    {
        return static::ELSEWHERE[$name] ?? (isset(MoreParts::all()[$name]) ? self::AREA : null);
    }

    public function parse(TagParseContext $context): static
    {
        if ($context->getParseContext()->isPartial()) {
            throw new TemplateError('part.place', 'Готовая часть ставится в самом шаблоне, а не во фрагменте');
        }
        $params = $context->params;
        $name = $params->isEnd() ? null : $params->expression();
        $parts = static::parts();
        if (is_string($name) && !isset($parts[$name]) && ($why = static::elsewhere($name)) !== null) {
            throw new TemplateError('part.unknown', "Готовая часть «{$name}» $why");
        }
        if (!is_string($name) || !isset($parts[$name])) {
            throw new TemplateError('part.unknown', (is_string($name) ? 'Готовой части «'.mb_substr($name, 0, 40).'» нет' : 'Имя готовой части пишется прямо, в кавычках').', есть: '.implode(', ', array_keys($parts)));
        }
        $this->part = $name;
        while (!$params->isEnd()) {
            $params->consumeOrFalse(TokenType::Comma);
            $argument = $params->consume(TokenType::Identifier)->data;
            if (!array_key_exists($argument, $parts[$name]) || isset($this->args[$argument])) {
                throw new TemplateError('part.argument', "Часть «{$name}»: нет параметра «{$argument}» или он указан дважды".($parts[$name] ? ', есть: '.implode(', ', array_keys($parts[$name])) : ', параметров у неё нет'));
            }
            $params->consume(TokenType::Colon);
            $value = $params->expression();
            $values = $parts[$name][$argument];
            if ($values === self::FLAG ? !is_bool($value) : !is_string($value) || !self::fits($value, $values)) {
                throw new TemplateError('part.argument', "Часть «{$name}», параметр «{$argument}»: ".match ($values) {
                    null => 'класс CSS в кавычках, без вывода значений',
                    self::TEXT => 'простой текст в кавычках, от 1 до '.self::LABEL.' знаков, без HTML и вывода значений',
                    self::SECTION => 'код, путь или номер раздела в кавычках. Открытый раздел (current) здесь не годится: шапка одна на все страницы',
                    self::FLAG => 'true или false, без кавычек',
                    self::FIELD => 'код дополнительного поля в кавычках, без props',
                    default => 'одно из '.implode(', ', $values).', в кавычках',
                });
            }
            $this->args[$argument] = $value;
        }
        foreach ($parts[$name] as $argument => $values) {
            is_array($values) and $this->args[$argument] ??= $values[0];
        }

        return $this;
    }

    private static function fits(string $value, array|string|null $values): bool
    {
        return match ($values) {
            null => strlen($value) <= 200 && Pcre::match('~^[\w\- ]*$~D', $value),
            self::TEXT => trim($value) !== '' && mb_strlen($value) <= self::LABEL && !Pcre::match('~[<>\p{Cc}]~u', $value),
            self::SECTION => strlen($value) <= 255 && $value !== 'current' && Pcre::match('~^[\w-][\w.-]*(/[\w-][\w.-]*)*$~Du', $value),
            self::FIELD => strlen($value) <= 100 && Pcre::match('~^[a-zA-Z]\w*$~D', $value),
            default => in_array($value, $values, true),
        };
    }

    /** Чем часть станет в образце разметки (HtmlSamples): что встанет на страницу записи, решает показ. */
    public function sample(): string
    {
        return HtmlSamples::PLACE;
    }

    public function render(RenderContext $context): string
    {
        $html = Scope::of($context)->host->element(self::tagName(), [], ['name' => $this->part] + $this->args);
        Scope::of($context)->budget->bytes(strlen($html));

        return $html;
    }
}
