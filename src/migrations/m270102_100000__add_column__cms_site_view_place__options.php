<?php

use skeeks\cms\db\RepeatableMigrationTrait;
use yii\db\Migration;
use yii\db\Query;

/**
 * Настройки вставки: порядок, номер карточки, условия показа. Стоят и в самом месте, и в каждой записи его истории: возврат набора обязан вернуть шаблон вместе с условиями.
 * У остальных мест столбец пуст.
 */
class m270102_100000__add_column__cms_site_view_place__options extends Migration
{
    use RepeatableMigrationTrait;

    private const TABLES = ['{{%cms_site_view_place}}', '{{%cms_site_view_place_version}}'];

    public function safeUp()
    {
        foreach (self::TABLES as $table) {
            $this->addColumnIfMissing($table, 'options', $this->text()->null()->comment('Настройки вставки, JSON; у остальных мест NULL'));
        }
    }

    public function safeDown()
    {
        $data = [];
        foreach (self::TABLES as $table) {
            $data["настройки вставок, $table"] = $this->hasColumn($table, 'options') ? (new Query())->from($table)->andWhere(['not', ['options' => null]]) : null;
        }
        $this->refuseRollbackWithData($data);
        foreach (self::TABLES as $table) {
            $this->dropColumnIfExists($table, 'options');
        }
    }
}
