<?php
namespace skeeks\siteblocks\preview;

use yii\base\Event;
use yii\db\Connection;

/**
 * База предпросмотра — только для чтения, и держит это она сама: SET SESSION TRANSACTION READ ONLY. Кто бы ни позвал save(), прямой
 * SQL или CREATE TABLE, сервер откажет. Замков такое чтение не берёт, поэтому сохранения на сайте его не ждут.
 *
 * Запрет ставится на каждое соединение сразу после открытия: второе, реплика и открытое заново получают его сами.
 */
final class ReadOnlyDatabase
{
    /** @param iterable<object> $components части приложения: среди них ищутся соединения */
    public static function enforce(iterable $components): void
    {
        Event::on(Connection::class, Connection::EVENT_AFTER_OPEN, static fn (Event $event) => self::secure($event->sender));
        foreach ($components as $component) {
            if ($component instanceof Connection) {
                // Команда создаётся раньше, чем открывается соединение: её класс нужен уже сейчас.
                $component->commandClass = PreviewCommand::class;
                foreach ([$component, ...($component->enableSlaves && $component->slaves ? [$component->getSlave(false)] : [])] as $db) {
                    $db?->isActive and self::secure($db);
                }
            }
        }
    }

    private static function secure(Connection $db): void
    {
        $db->commandClass = PreviewCommand::class;
        // Постоянное соединение досталось бы с этим запретом следующему посетителю.
        if ($db->driverName !== 'mysql' || $db->getTransaction() || $db->pdo->getAttribute(\PDO::ATTR_PERSISTENT)) {
            self::drop($db, 'нужны MySQL или MariaDB, обычное соединение и ни одной открытой транзакции');
        }
        $db->pdo->exec('SET SESSION TRANSACTION READ ONLY');
        // Имя настройки у MySQL и MariaDB разное и менялось.
        $rows = $db->pdo->query("SHOW SESSION VARIABLES WHERE Variable_name IN ('tx_read_only', 'transaction_read_only')")->fetchAll(\PDO::FETCH_KEY_PAIR);
        if (!$rows || array_filter($rows, fn ($value) => strtoupper((string) $value) !== 'ON' && $value !== '1')) {
            self::drop($db, 'база не приняла режим «только чтение»');
        }
    }

    private static function drop(Connection $db, string $why): never
    {
        $db->close();
        throw new \RuntimeException("Предпросмотр: $why");
    }
}
