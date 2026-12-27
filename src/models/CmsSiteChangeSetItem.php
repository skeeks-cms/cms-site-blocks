<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;

/**
 * Предмет набора: что меняется, от какого состояния и на что. Что значат номера и текст, знает вид предмета (changes\ItemKind).
 *
 * @property int $id
 * @property int|null $created_by
 * @property int|null $updated_at
 * @property int|null $updated_by
 * @property int $cms_site_change_set_id
 * @property string $kind
 * @property string $object_type
 * @property int $object_id
 * @property string $field
 * @property string $base_state
 * @property int|null $draft_id
 * @property string|null $content
 * @property string $client
 * @property string $request_hash
 * @property int|null $before_id
 * @property int|null $after_id
 * @property int|null $returned_at
 */
class CmsSiteChangeSetItem extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%cms_site_change_set_item}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['cms_site_change_set_id', 'kind', 'object_type', 'object_id', 'base_state'], 'required'],
            [['cms_site_change_set_id', 'object_id', 'draft_id', 'before_id', 'after_id', 'returned_at'], 'integer'],
            [['kind', 'object_type', 'field', 'base_state', 'content', 'request_hash'], 'string'],
            [['field', 'client', 'request_hash'], 'default', 'value' => ''],
            ['client', 'string', 'max' => 128],
        ]);
    }
}
