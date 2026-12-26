<?php
namespace skeeks\siteblocks;

/** Блок показать нельзя: посетитель видит запасной текст, причина уходит в журнал и в результат показа. */
final class BlockError extends \RuntimeException
{
    public function __construct(public readonly string $issueCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
