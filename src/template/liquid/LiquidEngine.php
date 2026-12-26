<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\ErrorHandlers\RethrowErrorHandler;
use Keepsuit\Liquid\Exceptions\LiquidException;
use Keepsuit\Liquid\Exceptions\ResourceLimitException;
use Keepsuit\Liquid\Exceptions\StackLevelException;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Exceptions\UndefinedFilterException;
use Keepsuit\Liquid\ParsedTemplate;
use Keepsuit\Liquid\Render\RenderContextOptions;
use Keepsuit\Liquid\Render\ResourceLimits;
use skeeks\siteblocks\template\Budget;
use skeeks\siteblocks\template\CheckResult;
use skeeks\siteblocks\template\FragmentSource;
use skeeks\siteblocks\template\Issue;
use skeeks\siteblocks\template\Limits;
use skeeks\siteblocks\template\RenderHost;
use skeeks\siteblocks\template\RenderResult;
use skeeks\siteblocks\template\Template;
use skeeks\siteblocks\template\TemplateEngine;
use skeeks\siteblocks\template\TemplateError;

/** keepsuit/liquid за интерфейсом SkeekS. Один объект — один сайт; разобранное живёт в памяти запроса. */
final class LiquidEngine implements TemplateEngine
{
    private Environment $environment;
    private FragmentStore $fragments;
    /** @var array<string, ParsedTemplate> */
    private array $parsed = [];

    /** @param list<class-string<element\ElementTag>> $elements */
    public function __construct(
        private readonly FragmentSource $source,
        private readonly Limits $limits = new Limits,
        private readonly array $elements = [],
    )
    {
        $this->reset();
    }

    private function reset(): void
    {
        $this->fragments = new FragmentStore($this->source, $this->limits);
        // Не EnvironmentFactory: она сама подключает стандартные теги и функции.
        $this->environment = new Environment(
            fileSystem: $this->fragments,
            errorHandler: new RethrowErrorHandler,
            defaultRenderContextOptions: new RenderContextOptions(strictFilters: true, rethrowErrors: true, lazyParsing: false),
            extensions: [new SiteExtension($this->limits->tagDepth, $this->elements)],
        );
    }

    public function check(Template $template): CheckResult
    {
        try {
            $parsed = $this->parse($template);
            $checker = new FieldChecker($this->environment, $this->fragments, $this->limits);

            return $checker->check($template, $parsed);
        } catch (\Throwable $error) {
            return new CheckResult([$this->issue($error, $template->code)], [], [], false);
        }
    }

    public function render(Template $template, array $data, RenderHost $host, ?Budget $budget = null): RenderResult
    {
        $budget ??= new Budget($this->limits);
        $steps = $budget->steps;
        $bytes = $budget->bytes;
        $scope = new Scope($budget, $host, $template->code);
        $html = '';
        $error = null;
        $budget->start();
        try {
            $parsed = $this->parse($template);
            $context = $this->environment->newRenderContext(
                data: (new ValuePreparer($scope, $this->limits->links))->all($template->params, $data),
                registers: $scope->registers(),
                // Второй рубеж: свои счётчики срабатывают раньше.
                resourceLimits: new ResourceLimits(
                    renderLengthLimit: $this->limits->outputBytes,
                    renderScoreLimit: $this->limits->steps * 4,
                    assignScoreLimit: $this->limits->outputBytes * 16,
                ),
            );
            $html = $parsed->render($context);
        } catch (\Throwable $e) {
            $error = $this->issue($e, $template->code);
        } finally {
            $budget->stop();
        }

        return new RenderResult($error ? '' : $html, $error, array_values($scope->notices), $budget->steps - $steps, $budget->bytes - $bytes, array_map('strval', array_keys($scope->fragments)));
    }

    private function parse(Template $template): ParsedTemplate
    {
        $key = $template->code."\0".md5($template->source);
        if (!isset($this->parsed[$key])) {
            self::checkSource($template, $this->limits);
            try {
                $this->parsed[$key] = $this->environment->parseString($template->source, $template->code);
            } catch (\Throwable $e) {
                // Недочитанные фрагменты не должны остаться «читаемыми сейчас».
                $this->reset();
                throw $e;
            }
        }

        return $this->parsed[$key];
    }

    public static function checkSource(Template $template, Limits $limits): void
    {
        if (strlen($template->source) > $limits->templateBytes) {
            throw new TemplateError('limit.template', "Шаблон «{$template->code}» больше {$limits->templateBytes} байт");
        }
        if (!mb_check_encoding($template->source, 'UTF-8') || preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', $template->source)) {
            throw new TemplateError('source.encoding', "В шаблоне «{$template->code}» есть управляющие символы или неверная кодировка");
        }
    }

    private function issue(\Throwable $error, string $code): Issue
    {
        $line = $error instanceof LiquidException ? $error->lineNumber : null;
        $name = $error instanceof LiquidException ? ($error->templateName ?? $code) : $code;
        for ($e = $error; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof TemplateError) {
                return new Issue($e->issueCode, $e->getMessage(), $e->templateName ?? $name, $e->lineNumber ?? $line);
            }
        }
        if ($error instanceof SyntaxException && $error->tagName !== null && str_starts_with($error->getMessage(), 'Unknown tag')) {
            $hint = SiteExtension::HINTS[$error->tagName] ?? null;

            return new Issue('tag.forbidden', "Тега «{$error->tagName}» нет".($hint ? ": $hint" : ''), $name, $line);
        }

        return match (true) {
            $error instanceof ResourceLimitException => new Issue('limit.engine', 'Превышен предел движка', $name, $line),
            $error instanceof StackLevelException => new Issue('limit.depth', 'Слишком глубокая вложенность', $name, $line),
            $error instanceof UndefinedFilterException => new Issue('filter.unknown', 'Нет такой функции: '.$error->getMessage(), $name, $line),
            $error instanceof SyntaxException => new Issue('syntax', 'Ошибка записи: '.$error->getMessage(), $name, $line),
            default => new Issue('internal', get_class($error->getPrevious() ?? $error).': '.($error->getPrevious() ?? $error)->getMessage(), $name, $line),
        };
    }
}
