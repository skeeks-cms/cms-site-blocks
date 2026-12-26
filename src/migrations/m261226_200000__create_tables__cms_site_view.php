<?php

use skeeks\cms\db\RepeatableMigrationTrait;
use yii\db\Migration;
use yii\db\Query;

/**
 * Шаблоны вида сайта: шаблон, его редакции и место, где он применяется. Три новые таблицы, прежние данные не трогаются.
 *
 * Текущая редакция — указатель cms_site_view.current_version_id: публикация и возврат меняют только его.
 */
class m261226_200000__create_tables__cms_site_view extends Migration
{
    use RepeatableMigrationTrait;

    private const VIEW = '{{%cms_site_view}}';
    private const VERSION = '{{%cms_site_view_version}}';
    private const PLACE = '{{%cms_site_view_place}}';

    public function safeUp()
    {
        $mysql = $this->db->driverName === 'mysql';
        $options = $mysql ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;
        $code = fn (int $size, string $rest) => "varchar($size)".($mysql ? ' CHARACTER SET ascii COLLATE ascii_bin' : '')." NOT NULL$rest";
        $text = fn (string $comment) => $mysql ? "mediumtext NULL COMMENT '$comment'" : $this->text();

        $this->createTableIfMissing(self::VIEW, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
            'created_by' => $this->integer()->null(),
            'updated_by' => $this->integer()->null(),
            'cms_site_id' => $this->integer()->notNull(),
            'code' => $code(64, ''),
            'name' => $this->string(255)->notNull(),
            'source' => $code(64, " DEFAULT '' COMMENT 'Источник данных: content, menu; у фрагмента пусто'"),
            'purpose' => $code(16, " DEFAULT 'card' COMMENT 'card, page, fragment, header, footer'"),
            'current_version_id' => $this->integer()->null()->comment('Показывается эта редакция; NULL — ещё не опубликован'),
            'is_active' => $this->tinyInteger(1)->notNull()->defaultValue(1),
        ], $options);
        $this->createIndexIfMissing('cms_site_view__code', self::VIEW, ['cms_site_id', 'code'], true);
        $this->createIndexIfMissing('cms_site_view__current_version_id', self::VIEW, 'current_version_id');
        $this->createIndexIfMissing('cms_site_view__created_by', self::VIEW, 'created_by');
        $this->createIndexIfMissing('cms_site_view__updated_by', self::VIEW, 'updated_by');

        $this->createTableIfMissing(self::VERSION, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->notNull(),
            'created_by' => $this->integer()->null()->comment('Автор'),
            'cms_site_view_id' => $this->integer()->notNull(),
            'version' => $this->integer()->notNull()->comment('Номер редакции, с единицы'),
            'wrapper_html' => $text('Обёртка списка'),
            'item_html' => $text('Один элемент'),
            'empty_html' => $text('Пустой список'),
            'css' => $text('Стили шаблона'),
            'js' => $text('Скрипт шаблона. До Ш2-3а никуда не выводится'),
            'params' => $text('Параметры фрагмента: JSON, имя и вид'),
            'note' => $this->string(500)->notNull()->defaultValue('')->comment('Примечание автора'),
        ], $options);
        $this->createIndexIfMissing('cms_site_view_version__version', self::VERSION, ['cms_site_view_id', 'version'], true);
        $this->createIndexIfMissing('cms_site_view_version__created_by', self::VERSION, 'created_by');

        $this->createTableIfMissing(self::PLACE, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
            'created_by' => $this->integer()->null(),
            'updated_by' => $this->integer()->null(),
            'cms_site_id' => $this->integer()->notNull(),
            'place' => $code(64, " COMMENT 'Код места, например block.content'"),
            'scope_type' => $code(16, " DEFAULT '' COMMENT 'Условие: tree, content; пусто — без условия'"),
            'scope_id' => $this->integer()->notNull()->defaultValue(0),
            'cms_site_view_id' => $this->integer()->notNull(),
            'is_active' => $this->tinyInteger(1)->notNull()->defaultValue(1),
        ], $options);
        $this->createIndexIfMissing('cms_site_view_place__place', self::PLACE, ['cms_site_id', 'place', 'scope_type', 'scope_id'], true);
        $this->createIndexIfMissing('cms_site_view_place__cms_site_view_id', self::PLACE, 'cms_site_view_id');
        $this->createIndexIfMissing('cms_site_view_place__created_by', self::PLACE, 'created_by');
        $this->createIndexIfMissing('cms_site_view_place__updated_by', self::PLACE, 'updated_by');

        foreach ([[self::VIEW, 'view', ['created_by', 'updated_by']], [self::VERSION, 'view_version', ['created_by']], [self::PLACE, 'view_place', ['created_by', 'updated_by']]] as [$table, $name, $columns]) {
            foreach ($columns as $column) {
                $this->addForeignKeyIfMissing("cms_site_{$name}__$column", $table, $column, '{{%cms_user}}', 'id', 'SET NULL', 'SET NULL');
            }
        }
        $this->addForeignKeyIfMissing('cms_site_view__cms_site_id', self::VIEW, 'cms_site_id', '{{%cms_site}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_view_version__cms_site_view_id', self::VERSION, 'cms_site_view_id', self::VIEW, 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_view__current_version_id', self::VIEW, 'current_version_id', self::VERSION, 'id', 'SET NULL', 'SET NULL');
        $this->addForeignKeyIfMissing('cms_site_view_place__cms_site_id', self::PLACE, 'cms_site_id', '{{%cms_site}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_view_place__cms_site_view_id', self::PLACE, 'cms_site_view_id', self::VIEW, 'id', 'CASCADE', 'CASCADE');
    }

    public function safeDown()
    {
        $data = [];
        foreach (['шаблоны вида сайта' => self::VIEW, 'места шаблонов' => self::PLACE] as $name => $table) {
            $data[$name] = $this->hasTable($table) ? (new Query())->from($table) : null;
        }
        $this->refuseRollbackWithData($data);
        // Таблицы ссылаются друг на друга: сначала уходит указатель на текущую редакцию.
        $this->dropForeignKeyIfExists('cms_site_view__current_version_id', self::VIEW);
        $this->dropTableIfExists(self::PLACE);
        $this->dropTableIfExists(self::VERSION);
        $this->dropTableIfExists(self::VIEW);
    }
}
