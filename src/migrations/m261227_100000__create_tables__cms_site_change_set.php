<?php

use skeeks\cms\db\RepeatableMigrationTrait;
use yii\db\Migration;
use yii\db\Query;

/** Набор изменений сайта и его состав. Две новые таблицы, прежние данные не трогаются. */
class m261227_100000__create_tables__cms_site_change_set extends Migration
{
    use RepeatableMigrationTrait;

    private const SET = '{{%cms_site_change_set}}';
    private const ITEM = '{{%cms_site_change_set_item}}';

    public function safeUp()
    {
        $mysql = $this->db->driverName === 'mysql';
        $options = $mysql ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;
        $code = fn (int $size, string $rest) => "varchar($size)".($mysql ? ' CHARACTER SET ascii COLLATE ascii_bin' : '')." $rest";

        $this->createTableIfMissing(self::SET, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
            'created_by' => $this->integer()->null(),
            'updated_by' => $this->integer()->null(),
            'cms_site_id' => $this->integer()->notNull(),
            'name' => $this->string(255)->notNull(),
            'client' => $this->string(128)->notNull()->defaultValue('')->comment('Программа, которая создала набор'),
            'status' => $code(16, "NOT NULL DEFAULT 'open' COMMENT 'open, published, returned, closed'"),
            'draft_state' => $this->integer()->notNull()->defaultValue(1)->comment('Растёт с каждой правкой: по нему видно чужую'),
            'preview_key' => $code(64, "NOT NULL COMMENT 'Секрет подписи ссылок просмотра, наружу не отдаётся'"),
            'published_at' => $this->integer()->null(),
            'published_by' => $this->integer()->null(),
            'returned_at' => $this->integer()->null(),
            'returned_by' => $this->integer()->null(),
        ], $options);
        $this->createIndexIfMissing('cms_site_change_set__site', self::SET, ['cms_site_id', 'status', 'id']);

        $this->createTableIfMissing(self::ITEM, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
            'created_by' => $this->integer()->null(),
            'updated_by' => $this->integer()->null(),
            'cms_site_change_set_id' => $this->integer()->notNull(),
            'kind' => $code(32, "NOT NULL COMMENT 'Вид предмета: view, text'"),
            'object_type' => $code(64, "NOT NULL COMMENT 'Таблица предмета'"),
            'object_id' => $this->integer()->notNull(),
            'field' => $code(64, "NOT NULL DEFAULT ''"),
            'base_state' => $code(64, "NOT NULL COMMENT 'Каким предмет был на сайте, когда начали черновик'"),
            'draft_id' => $this->integer()->null()->comment('Черновик, у которого есть своя таблица редакций'),
            'content' => $mysql ? "mediumtext NULL COMMENT 'Черновик текста; NULL — значение не задано'" : $this->text(),
            'client' => $this->string(128)->notNull()->defaultValue('')->comment('Программа последней правки'),
            'request_hash' => $code(32, "NOT NULL DEFAULT '' COMMENT 'Последний вызов: его повтор ничего не меняет'"),
            'before_id' => $this->integer()->null()->comment('Редакция, которая была на сайте до публикации'),
            'after_id' => $this->integer()->null()->comment('Редакция, опубликованная набором; NULL — на сайте уже было то же'),
            'returned_at' => $this->integer()->null(),
        ], $options);
        $this->createIndexIfMissing('cms_site_change_set_item__object', self::ITEM, ['cms_site_change_set_id', 'kind', 'object_type', 'object_id', 'field'], true);
        // История текстов спрашивает по этим номерам, что нельзя удалять.
        $this->createIndexIfMissing('cms_site_change_set_item__before_id', self::ITEM, 'before_id');
        $this->createIndexIfMissing('cms_site_change_set_item__after_id', self::ITEM, 'after_id');

        foreach ([[self::SET, 'change_set', ['created_by', 'updated_by', 'published_by', 'returned_by']], [self::ITEM, 'change_set_item', ['created_by', 'updated_by']]] as [$table, $name, $columns]) {
            foreach ($columns as $column) {
                $this->createIndexIfMissing("cms_site_{$name}__$column", $table, $column);
                $this->addForeignKeyIfMissing("cms_site_{$name}__$column", $table, $column, '{{%cms_user}}', 'id', 'SET NULL', 'SET NULL');
            }
        }
        $this->addForeignKeyIfMissing('cms_site_change_set__cms_site_id', self::SET, 'cms_site_id', '{{%cms_site}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_change_set_item__set', self::ITEM, 'cms_site_change_set_id', self::SET, 'id', 'CASCADE', 'CASCADE');
    }

    public function safeDown()
    {
        $this->refuseRollbackWithData(['наборы изменений сайта' => $this->hasTable(self::SET) ? (new Query())->from(self::SET) : null]);
        $this->dropTableIfExists(self::ITEM);
        $this->dropTableIfExists(self::SET);
    }
}
