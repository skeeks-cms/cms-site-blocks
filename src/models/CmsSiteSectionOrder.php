<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;
use yii\base\NotSupportedException;

/**
 * Порядок секций одной страницы. Каждая перестановка — новая строка, действует последняя; прежние остаются историей.
 *
 * @property int $id
 * @property int $created_at
 * @property int|null $created_by
 * @property int $cms_tree_id
 * @property string $sections
 * @property string $client
 */
class CmsSiteSectionOrder extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%cms_site_section_order}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [[['cms_tree_id'], 'required'], ['cms_tree_id', 'integer'], ['sections', 'string'], ['client', 'default', 'value' => ''], ['client', 'string', 'max' => 128]]);
    }

    public function beforeSave($insert)
    {
        if (!$insert) {
            throw new NotSupportedException('Прежний порядок не меняется: сохраните новый.');
        }

        return parent::beforeSave($insert);
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_map('intval', array_filter(explode(',', (string) $this->sections)));
    }
}
