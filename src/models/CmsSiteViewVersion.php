<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;
use yii\base\NotSupportedException;

/**
 * Редакция шаблона. После создания не меняется и сама по себе не удаляется: на ней держатся кеш, возврат и история.
 *
 * @property int $cms_site_view_id
 * @property int $version
 * @property string|null $wrapper_html
 * @property string|null $item_html
 * @property string|null $empty_html
 * @property string|null $css
 * @property string|null $js
 * @property string|null $params у фрагмента: JSON «имя => вид»
 * @property string $note
 */
class CmsSiteViewVersion extends ActiveRecord
{
    /** Части, из которых состоит редакция: имя в службе и командах => поле. */
    public const PARTS = ['wrapper' => 'wrapper_html', 'item' => 'item_html', 'empty' => 'empty_html', 'css' => 'css', 'js' => 'js'];

    public static function tableName()
    {
        return '{{%cms_site_view_version}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['cms_site_view_id', 'version'], 'required'],
            [['cms_site_view_id', 'version'], 'integer'],
            [[...array_values(self::PARTS), 'params'], 'string'],
            ['note', 'default', 'value' => ''],
            ['note', 'string', 'max' => 500],
        ]);
    }

    public function beforeSave($insert)
    {
        if (!$insert) {
            throw new NotSupportedException('Редакция шаблона не меняется: сохраните новую.');
        }

        return parent::beforeSave($insert);
    }

    public function beforeDelete()
    {
        throw new NotSupportedException('Редакции шаблонов не удаляются.');
    }

    /** @return array<string, string> часть => текст */
    public function parts(): array
    {
        return array_map(fn ($field) => (string) $this->$field, self::PARTS);
    }

    /** @return array<string, string> имя параметра фрагмента => вид */
    public function fragmentParams(): array
    {
        $params = $this->params ? json_decode($this->params, true) : null;

        return is_array($params) ? $params : [];
    }
}
