<?php
namespace skeeks\siteblocks\cache;

use yii\db\Connection;
use yii\db\Transaction;

/**
 * Одно состояние базы на всю сборку блока. Без него подпись и расчёт читали бы базу в разные моменты: остаток обнулили и вернули, пока блок собирался, —
 * подпись снова совпала бы, а карточка осталась бы «нет в наличии» до конца срока.
 *
 * Обычное чтение в REPEATABLE READ ничего не блокирует и никого не ждёт.
 */
final class Snapshot
{
    /**
     * @param callable $work выполняется один раз; писать в базу ему нельзя
     * @return bool false — снимка не получить (открыта чужая транзакция, база не та): работа не выполнялась
     */
    public static function run(Connection $db, BlockCache $cache, callable $work): bool
    {
        if ($db->driverName !== 'mysql' || $db->getTransaction() !== null || $db->pdo?->inTransaction()) {
            return false;
        }
        $transaction = $db->beginTransaction(Transaction::REPEATABLE_READ);
        // Снимок старше меток, которые прочтутся внутри него: сохранённое отсюда в общий кеш осталось бы старым под новой меткой.
        [$isQueryCache, $db->enableQueryCache, $cache->isReadOnly] = [$db->enableQueryCache, false, true];
        $isDone = false;
        try {
            $work();
            $isDone = true;
        } finally {
            [$db->enableQueryCache, $cache->isReadOnly] = [$isQueryCache, false];
            if ($transaction->getIsActive()) {
                $isDone ? $transaction->commit() : $transaction->rollBack();
            }
        }

        return true;
    }
}
