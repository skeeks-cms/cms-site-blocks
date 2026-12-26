<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Contracts\AsLiquidValue;

/**
 * Значение поля, которое источник отметил как HTML. Внутренний класс обёртки: источники
 * отдают строку. Без raw выводится как обычный текст, свойств для шаблона нет.
 */
final class HtmlValue implements AsLiquidValue
{
    public function __construct(private readonly string $html, private readonly bool $ready = false) {}

    /** Результат raw: печатается как есть и только между тегами. */
    public function ready(): self
    {
        return new self($this->html, true);
    }

    public function isReady(): bool
    {
        return $this->ready;
    }

    public function html(): string
    {
        return $this->html;
    }

    public function toLiquidValue(): string
    {
        return $this->html;
    }
}
