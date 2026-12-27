<?php

use skeeks\cms\db\RepeatableMigrationTrait;
use yii\db\Migration;
use yii\db\Query;

/**
 * История мест: какой шаблон стоял и был ли включён. Строка места показывает на ту запись, что действует. Прежние места получают первую запись
 * с тем, что в них стоит, и сами не меняются. Место, которого на сайте ещё не было (черновик набора), выключено и ни на что не показывает.
 */
class m261228_100000__create_table__cms_site_view_place_version extends Migration
{
    use RepeatableMigrationTrait;

    private const PLACE = '{{%cms_site_view_place}}';
    private const VERSION = '{{%cms_site_view_place_version}}';

    public function safeUp()
    {
        $options = $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;
        $this->createTableIfMissing(self::VERSION, [
            'id' => $this->primaryKey(),
            'created_at' => $this->integer()->null()->comment('NULL — место назначили до появления истории и когда, неизвестно'),
            'created_by' => $this->integer()->null()->comment('Автор'),
            'cms_site_view_place_id' => $this->integer()->notNull(),
            'version' => $this->integer()->notNull()->comment('Номер записи, с единицы'),
            'cms_site_view_id' => $this->integer()->null()->comment('Шаблон; NULL — его удалили'),
            'is_active' => $this->tinyInteger(1)->notNull()->defaultValue(1),
            'client' => $this->string(128)->notNull()->defaultValue('')->comment('Программа, которая назначила'),
        ], $options);
        $this->createIndexIfMissing('cms_site_view_place_version__version', self::VERSION, ['cms_site_view_place_id', 'version'], true);
        $this->createIndexIfMissing('cms_site_view_place_version__cms_site_view_id', self::VERSION, 'cms_site_view_id');
        $this->createIndexIfMissing('cms_site_view_place_version__created_by', self::VERSION, 'created_by');
        $this->addForeignKeyIfMissing('cms_site_view_place_version__place', self::VERSION, 'cms_site_view_place_id', self::PLACE, 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('cms_site_view_place_version__view', self::VERSION, 'cms_site_view_id', '{{%cms_site_view}}', 'id', 'SET NULL', 'SET NULL');
        $this->addForeignKeyIfMissing('cms_site_view_place_version__created_by', self::VERSION, 'created_by', '{{%cms_user}}', 'id', 'SET NULL', 'SET NULL');

        $this->addColumnIfMissing(self::PLACE, 'current_version_id', $this->integer()->null()->comment('Действует эта запись истории; NULL — на сайте места ещё не было'));
        $this->createIndexIfMissing('cms_site_view_place__current_version_id', self::PLACE, 'current_version_id');
        $this->addForeignKeyIfMissing('cms_site_view_place__current_version_id', self::PLACE, 'current_version_id', self::VERSION, 'id', 'SET NULL', 'SET NULL');

        // Только места без единой записи: повтор миграции ничего не добавляет.
        $missing = (new Query())->select('p.id')->from(['p' => self::PLACE])->leftJoin(['v' => self::VERSION], 'v.cms_site_view_place_id = p.id')->andWhere(['v.id' => null]);
        $this->execute('INSERT INTO '.self::VERSION.' ([[created_at]], [[created_by]], [[cms_site_view_place_id]], [[version]], [[cms_site_view_id]], [[is_active]])
            SELECT COALESCE(p.[[updated_at]], p.[[created_at]]), COALESCE(p.[[updated_by]], p.[[created_by]]), p.[[id]], 1, p.[[cms_site_view_id]], p.[[is_active]] FROM '.self::PLACE.' p WHERE p.[[id]] IN (SELECT [[id]] FROM ('.$missing->createCommand($this->db)->getRawSql().') m)');
        // Обрыв между двумя запросами: запись есть, а показать на неё не успели.
        $this->execute('UPDATE '.self::PLACE.' p INNER JOIN '.self::VERSION.' v ON v.[[cms_site_view_place_id]] = p.[[id]] AND v.[[version]] = 1 LEFT JOIN '.self::VERSION.' n ON n.[[cms_site_view_place_id]] = p.[[id]] AND n.[[version]] = 2
            SET p.[[current_version_id]] = v.[[id]] WHERE p.[[current_version_id]] IS NULL AND n.[[id]] IS NULL AND v.[[client]] = \'\' AND (p.[[is_active]] = 1 OR v.[[is_active]] = 0)');
    }

    public function safeDown()
    {
        $this->refuseRollbackWithData(['история мест шаблонов' => $this->hasTable(self::VERSION) ? (new Query())->from(self::VERSION) : null]);
        $this->dropForeignKeyIfExists('cms_site_view_place__current_version_id', self::PLACE);
        $this->dropColumnIfExists(self::PLACE, 'current_version_id');
        $this->dropTableIfExists(self::VERSION);
    }
}
