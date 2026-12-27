<?php
namespace skeeks\siteblocks\preview;

use yii\db\Connection;
use yii\db\Transaction;

/**
 * Транзакция, которую нельзя завершить: черновики видит только этот запрос, и вместе с ним исчезает всё, что в нём записали.
 *
 * Обычной транзакции мало: любая команда вроде CREATE TABLE молча её завершает, и черновик оказался бы на сайте. Внутри XA сервер
 * сам отвергает и такие команды, и COMMIT. Разрыв соединения её откатывает: она не подготовлена (XA PREPARE).
 */
final class DraftDatabase
{
    private static ?Connection $active = null;

    /** @param list<string> $tables таблицы, в которые пишутся черновики */
    public static function begin(Connection $db, array $tables): void
    {
        if ($db->driverName !== 'mysql' || $db->getTransaction() || !empty($db->attributes[\PDO::ATTR_PERSISTENT])) {
            throw new \RuntimeException('Предпросмотр: нужна MySQL или MariaDB, обычное соединение и ни одной открытой транзакции');
        }
        // С репликой чтение шло бы мимо черновиков.
        $db->enableSlaves = false;
        $names = array_map(fn ($table) => $db->getSchema()->getRawTableName($table), $tables);
        $engines = (new \yii\db\Query)->select('ENGINE')->from('information_schema.TABLES')->where(['TABLE_NAME' => $names])->andWhere('TABLE_SCHEMA = DATABASE()')->column($db);
        if (count($engines) !== count($names) || array_filter($engines, fn ($engine) => strcasecmp((string) $engine, 'InnoDB') !== 0)) {
            // Такая таблица записала бы черновик сразу и навсегда.
            throw new \RuntimeException('Предпросмотр: таблицы сайта не InnoDB');
        }
        $db->createCommand('SET SESSION innodb_lock_wait_timeout = 3')->execute();
        $db->createCommand('XA START '.$db->quoteValue('sx-preview-'.bin2hex(random_bytes(12))))->execute();
        try {
            self::nest($db);
        } catch (\Throwable $error) {
            $db->close();
            throw $error;
        }
        self::$active = $db;
        // Новое соединение было бы уже без черновиков, а записи из памяти — с ними: их сохранение опубликовало бы черновик.
        $db->on(Connection::EVENT_AFTER_OPEN, [self::class, 'refuse']);
    }

    /** Yii считает транзакцию своей: вложенные идут точками сохранения. */
    private static function nest(Connection $db): void
    {
        $transaction = new Transaction(['db' => $db]);
        \Closure::bind(function () use ($transaction) { $transaction->_level = 1; }, null, Transaction::class)();
        \Closure::bind(function () use ($db, $transaction) { $db->_transaction = $transaction; }, null, Connection::class)();
        if ($db->getTransaction()?->getLevel() !== 1 || !$db->pdo->inTransaction()) {
            throw new \RuntimeException('Предпросмотр: эта версия Yii или PDO не видит открытую транзакцию');
        }
    }

    public static function refuse(): void
    {
        throw new \RuntimeException('Предпросмотр: соединение с базой закрыто до конца запроса');
    }

    /** Конец запроса: соединение закрывается, сервер откатывает всё. */
    public static function end(): void
    {
        if ($db = self::$active) {
            self::$active = null;
            $db->off(Connection::EVENT_AFTER_OPEN, [self::class, 'refuse']);
            $db->close();
        }
    }
}
