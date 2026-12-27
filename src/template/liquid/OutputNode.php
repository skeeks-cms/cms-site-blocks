<?php
namespace skeeks\siteblocks\template\liquid;

use skeeks\siteblocks\Pcre;
use Keepsuit\Liquid\Contracts\HasParseTreeVisitorChildren;
use Keepsuit\Liquid\Nodes\Node;
use Keepsuit\Liquid\Nodes\Variable;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Support\UndefinedVariable;
use skeeks\siteblocks\template\TemplateError;

/** Заменяет узел вывода движка. Экранирует по месту, а не по просьбе шаблона. */
final class OutputNode extends Node implements HasParseTreeVisitorChildren
{
    public function __construct(public readonly Variable $variable, public readonly string $place)
    {
        $this->setLineNumber($variable->lineNumber());
    }

    public function parseTreeVisitorChildren(): array
    {
        return $this->variable->parseTreeVisitorChildren();
    }

    public function render(RenderContext $context): string
    {
        $scope = Scope::of($context);
        $value = $this->variable->evaluate($context);

        if ($value instanceof HtmlValue) {
            if ($value->isReady()) {
                if ($this->place !== 'text') {
                    throw new TemplateError('output.raw', 'Готовый HTML выводится только между тегами', $this->lineNumber());
                }
                $scope->budget->bytes(strlen($value->html()));

                return $value->html();
            }
            $value = $value->html();
        }

        $text = match (true) {
            is_string($value) => $value,
            is_int($value) => (string) $value,
            is_float($value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.'),
            is_bool($value) => $value ? 'true' : 'false',
            $value === null, $value instanceof UndefinedVariable => '',
            default => throw new TemplateError('output.type', 'Список или запись целиком не выводятся', $this->lineNumber()),
        };

        if ($this->place === 'url' && !self::isSafeUrl($text)) {
            $scope->notice('url.unsafe', 'Опасный адрес заменён на «#»', $this->lineNumber());
            $text = '#';
        }

        // До экранирования: результат не больше чем вшестеро длиннее исходного.
        $scope->budget->bytes(strlen($text));
        $html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $scope->budget->bytes(strlen($html) - strlen($text));

        return $html;
    }

    public static function isSafeUrl(string $url): bool
    {
        // Браузер выбрасывает управляющие символы и пробелы: java\nscript: — тоже javascript:
        $plain = Pcre::replace('~[\x00-\x20\x7F]+|\xC2[\x80-\xA0]~', '', $url);
        $stop = strcspn($plain, ':/?#');

        return ($plain[$stop] ?? '') !== ':' || in_array(strtolower(substr($plain, 0, $stop)), HtmlState::SCHEMES, true);
    }
}
