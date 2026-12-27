<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;

/**
 * Набор изменений сайта: черновики, которые публикуются и возвращаются вместе. Меняют его только через changes\ChangeSets.
 *
 * @property int $id
 * @property int|null $created_at
 * @property int|null $created_by
 * @property int $cms_site_id
 * @property string $name
 * @property string $client
 * @property string $status
 * @property int $draft_state
 * @property string $preview_key
 * @property int|null $published_at
 * @property int|null $published_by
 * @property int|null $returned_at
 * @property int|null $returned_by
 * @property CmsSiteChangeSetItem[] $items
 */
class CmsSiteChangeSet extends ActiveRecord
{
    public const OPEN = 'open';
    public const PUBLISHED = 'published';
    public const RETURNED = 'returned';
    public const CLOSED = 'closed';

    public const STATUSES = [self::OPEN => 'готовится', self::PUBLISHED => 'опубликован', self::RETURNED => 'возвращён', self::CLOSED => 'закрыт без публикации'];

    public static function tableName()
    {
        return '{{%cms_site_change_set}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['cms_site_id', 'name', 'preview_key'], 'required'],
            ['name', 'trim'],
            ['name', 'string', 'max' => 255],
            ['client', 'string', 'max' => 128],
            ['status', 'in', 'range' => array_keys(self::STATUSES)],
            [['cms_site_id', 'draft_state', 'published_at', 'published_by', 'returned_at', 'returned_by'], 'integer'],
        ]);
    }

    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), ['name' => 'Название', 'status' => 'Состояние']);
    }

    /** Секрет подписи не попадает ни в ответ API, ни в журнал. */
    public function fields()
    {
        $fields = parent::fields();
        unset($fields['preview_key']);

        return $fields;
    }

    public function getItems()
    {
        return $this->hasMany(CmsSiteChangeSetItem::class, ['cms_site_change_set_id' => 'id'])->orderBy(['id' => SORT_ASC]);
    }
}
