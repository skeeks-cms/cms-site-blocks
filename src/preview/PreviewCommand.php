<?php
namespace skeeks\siteblocks\preview;

use skeeks\siteblocks\Pcre;
use yii\db\Command;

/**
 * Записи при показе — счётчик, журнал, корзина нового посетителя — пропускаются молча: страница из-за них падать не должна.
 * Это удобство, а не защита: всё, что прошло мимо, отвергает сама база (ReadOnlyDatabase).
 */
final class PreviewCommand extends Command
{
    public function execute()
    {
        $sql = self::plain((string) $this->getSql());
        if (Pcre::match('~^(SELECT|SHOW|DO|SAVEPOINT|RELEASE\s+SAVEPOINT|ROLLBACK)\b~i', $sql) || (Pcre::match('~^SET\b~i', $sql) && !Pcre::match('~transaction|read_only|autocommit|\bGLOBAL\b~i', $sql))) {
            return parent::execute();
        }
        \Yii::debug('Предпросмотр: запись пропущена', __METHOD__);
        $this->cancel();

        // Тот, кто пишет, считает, что получилось: иначе он показал бы посетителю ошибку.
        return Pcre::match('~^(INSERT|UPDATE|DELETE|REPLACE)\b~i', $sql) ? 1 : 0;
    }

    /** Замок строки в режиме чтения — отказ базы, а читать её можно и без замка. */
    public function setSql($sql)
    {
        return parent::setSql(is_string($sql) ? self::unlocked($sql) : $sql);
    }

    public function setRawSql($sql)
    {
        return parent::setRawSql(is_string($sql) ? self::unlocked($sql) : $sql);
    }

    private static function unlocked(string $sql): string
    {
        return Pcre::replace('~\s+(FOR\s+UPDATE|LOCK\s+IN\s+SHARE\s+MODE|FOR\s+SHARE)(\s+(NOWAIT|SKIP\s+LOCKED))?\s*;?\s*$~i', '', $sql);
    }

    private static function plain(string $sql): string
    {
        // Исполняемый комментарий /*! … */ остаётся на месте: такая команда не похожа ни на что разрешённое.
        return ltrim(Pcre::replace('~^(\s+|/\*(?!!|M!).*?\*/|--\s[^\n]*\n|\#[^\n]*\n)+~s', '', $sql));
    }
}
