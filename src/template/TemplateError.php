<?php
namespace skeeks\siteblocks\template;

use Keepsuit\Liquid\Exceptions\LiquidException;

/**
 * Ошибка шаблона с постоянным кодом. Наследует исключение движка, чтобы пройти через него
 * без обёртки; наружу интерфейса не выходит — там Issue.
 */
class TemplateError extends LiquidException
{
    public function __construct(public readonly string $issueCode, string $message, ?int $line = null)
    {
        parent::__construct($message);
        $this->lineNumber = $line;
    }
}
