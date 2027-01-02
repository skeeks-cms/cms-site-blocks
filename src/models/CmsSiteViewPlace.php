<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;

/**
 * Какой шаблон в каком месте. Место блока без view — «block.<источник>».
 *
 * @property int $cms_site_id
 * @property string $place
 * @property string $scope_type
 * @property int $scope_id
 * @property int $cms_site_view_id
 * @property int $is_active
 * @property string|null $options настройки вставки, JSON (services\InsertOptions); у остальных мест null
 * @property int|null $current_version_id запись истории, которая действует; null — на сайте места ещё не было
 */
class CmsSiteViewPlace extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%cms_site_view_place}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['cms_site_id', 'place', 'cms_site_view_id'], 'required'],
            [['cms_site_id', 'scope_id', 'cms_site_view_id', 'current_version_id'], 'integer'],
            ['is_active', 'boolean'],
            ['place', 'match', 'pattern' => '~^[a-z][a-z0-9_.-]{0,63}$~D'],
            ['scope_type', 'default', 'value' => ''],
            ['scope_type', 'match', 'pattern' => '~^[a-z][a-z0-9_-]{0,15}$~D'],
            ['scope_id', 'default', 'value' => 0],
        ], $this->hasAttribute('options') ? [['options', 'string']] : []); // код обновили раньше, чем применили миграцию
    }

    public function getCurrentVersion()
    {
        return $this->hasOne(CmsSiteViewPlaceVersion::class, ['id' => 'current_version_id']);
    }
}
