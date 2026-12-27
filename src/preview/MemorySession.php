<?php
namespace skeeks\siteblocks\preview;

use yii\web\Session;

/** Сессия на один показ: ничего не читает у посетителя, не сохраняет и куку не ставит. */
final class MemorySession extends Session
{
    public function init()
    {
        $_SESSION = [];
    }

    public function open() {}
    public function close() {}

    public function getIsActive()
    {
        return true;
    }

    public function destroy()
    {
        $_SESSION = [];
    }

    public function regenerateID($deleteOldSession = false) {}

    public function getId()
    {
        return 'preview';
    }

    public function getHasSessionId()
    {
        return false;
    }
}
