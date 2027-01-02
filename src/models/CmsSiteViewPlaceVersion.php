<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;
use yii\base\NotSupportedException;

/**
 * Запись истории места: какой шаблон назначен и включено ли место. После создания не меняется.
 *
 * @property int $id
 * @property int|null $created_at
 * @property int|null $created_by
 * @property int $cms_site_view_place_id
 * @property int $version
 * @property int|null $cms_site_view_id
 * @property int $is_active
 * @property string $client
 * @property string|null $options
 */
class CmsSiteViewPlaceVersion extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%cms_site_view_place_version}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['cms_site_view_place_id', 'version'], 'required'],
            [['cms_site_view_place_id', 'version', 'cms_site_view_id'], 'integer'],
            ['is_active', 'boolean'],
            ['client', 'default', 'value' => ''],
            ['client', 'string', 'max' => 128],
        ], $this->hasAttribute('options') ? [['options', 'string']] : []);
    }

    public function beforeSave($insert)
    {
        if (!$insert) {
            throw new NotSupportedException('История места не меняется: сохраните новую запись.');
        }

        return parent::beforeSave($insert);
    }
}
