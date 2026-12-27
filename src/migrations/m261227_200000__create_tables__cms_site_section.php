<?php

use skeeks\cms\db\RepeatableMigrationTrait;
use yii\db\Migration;
use yii\db\Query;

/** Секции страницы раздела, их редакции и порядок. Три новые таблицы, прежние данные не трогаются. */
class m261227_200000__create_tables__cms_site_section extends Migration
{
    use RepeatableMigrationTrait;

    private const SECTION = '{{%cms_site_section}}';
    private const VERSION = '{{%cms_site_section_version}}';
    private const ORDER = '{{%cms_site_section_order}}';

    public function safeUp()
    {
        $mysql = $this->db->driverName === 'mysql';
        $options = $mysql ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;
        $code = fn (int $size, string $rest) => "varchar($size)".($mysql ? ' CHARACTER SET ascii COLLATE ascii_bin' : '')." $rest";
        $text = fn (string $comment) => $mysql ? "mediumtext NULL COMMENT '$comment'" : $this->text();

        $this->createTableIfMissing(self::SECTION, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
            'created_by' => $this->integer()->null(),
            'updated_by' => $this->integer()->null(),
            'cms_site_id' => $this->integer()->notNull(),
            'cms_tree_id' => $this->integer()->notNull(),
            'code' => $code(30, "NOT NULL COMMENT 'Якорь и data-part, на странице не повторяется и не меняется'"),
            'current_version_id' => $this->integer()->null()->comment('Эта редакция на сайте; NULL — на сайте секции нет'),
        ], $options);
        $this->createIndexIfMissing('cms_site_section__code', self::SECTION, ['cms_tree_id', 'code'], true);
        $this->createIndexIfMissing('cms_site_section__cms_site_id', self::SECTION, 'cms_site_id');
        $this->createIndexIfMissing('cms_site_section__current_version_id', self::SECTION, 'current_version_id');

        $this->createTableIfMissing(self::VERSION, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->notNull(),
            'created_by' => $this->integer()->null()->comment('Автор'),
            'cms_site_section_id' => $this->integer()->notNull(),
            'version' => $this->integer()->notNull()->comment('Номер редакции, с единицы'),
            'name' => $this->string(255)->notNull(),
            'question' => $this->string(200)->null()->comment('Вопрос посетителя, на который отвечает секция: data-common'),
            'is_shown' => $this->tinyInteger(1)->notNull()->defaultValue(1),
            'show_from' => $code(16, "NULL COMMENT 'Время сайта, 2026-10-01 00:00'"),
            'show_until' => $code(16, "NULL COMMENT 'Время сайта, этот момент уже не входит'"),
            'html' => $text('Законченный HTML'),
            'css' => $text('Стили секции'),
            'js' => $text('Скрипт секции'),
            'facts' => $text('Что найдено в HTML при сохранении: JSON'),
            'search_text' => $text('Видимый текст без блоков, для поиска'),
            'client' => $this->string(128)->notNull()->defaultValue('')->comment('Программа, которая сохранила'),
            'note' => $this->string(500)->notNull()->defaultValue('')->comment('Примечание автора'),
        ], $options);
        $this->createIndexIfMissing('cms_site_section_version__version', self::VERSION, ['cms_site_section_id', 'version'], true);

        $this->createTableIfMissing(self::ORDER, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->notNull(),
            'created_by' => $this->integer()->null()->comment('Автор'),
            'cms_tree_id' => $this->integer()->notNull(),
            'sections' => $this->text()->notNull()->comment('Номера секций через запятую. Действует последняя запись страницы'),
            'client' => $this->string(128)->notNull()->defaultValue('')->comment('Программа, которая сохранила'),
        ], $options);
        $this->createIndexIfMissing('cms_site_section_order__cms_tree_id', self::ORDER, ['cms_tree_id', 'id']);

        foreach ([[self::SECTION, 'section', ['created_by', 'updated_by']], [self::VERSION, 'section_version', ['created_by']], [self::ORDER, 'section_order', ['created_by']]] as [$table, $name, $columns]) {
            foreach ($columns as $column) {
                $this->createIndexIfMissing("cms_site_{$name}__$column", $table, $column);
                $this->addForeignKeyIfMissing("cms_site_{$name}__$column", $table, $column, '{{%cms_user}}', 'id', 'SET NULL', 'SET NULL');
            }
        }
        $this->addForeignKeyIfMissing('cms_site_section__cms_site_id', self::SECTION, 'cms_site_id', '{{%cms_site}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_section__cms_tree_id', self::SECTION, 'cms_tree_id', '{{%cms_tree}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_section_version__section', self::VERSION, 'cms_site_section_id', self::SECTION, 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_section_order__cms_tree_id', self::ORDER, 'cms_tree_id', '{{%cms_tree}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_section__current_version_id', self::SECTION, 'current_version_id', self::VERSION, 'id', 'SET NULL', 'SET NULL');
    }

    public function safeDown()
    {
        $this->refuseRollbackWithData(['секции страниц' => $this->hasTable(self::SECTION) ? (new Query())->from(self::SECTION) : null]);
        // Таблицы ссылаются друг на друга: сначала уходит указатель на текущую редакцию.
        $this->dropForeignKeyIfExists('cms_site_section__current_version_id', self::SECTION);
        $this->dropTableIfExists(self::ORDER);
        $this->dropTableIfExists(self::VERSION);
        $this->dropTableIfExists(self::SECTION);
    }
}
