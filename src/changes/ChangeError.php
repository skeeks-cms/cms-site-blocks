<?php
namespace skeeks\siteblocks\changes;

use yii\base\UserException;

/** Отказ: ничего не изменено. $reason — для программы, текст — для человека, $details — что именно мешает. */
final class ChangeError extends UserException
{
    /** @param list<string> $details */
    public function __construct(public readonly string $reason, string $message, public readonly array $details = [])
    {
        parent::__construct($message.($details ? ":\n— ".implode("\n— ", $details) : ''));
    }
}
