<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;

/**
 * Шаблон вида сайта. Текст лежит в редакциях, здесь — только указатель на ту, которую видит посетитель.
 * Создают и публикуют шаблоны через services\ViewStore: там проверка и нумерация редакций.
 *
 * @property int $cms_site_id
 * @property string $code
 * @property string $name
 * @property string $source
 * @property string $purpose
 * @property int|null $current_version_id
 * @property int $is_active
 */
class CmsSiteView extends ActiveRecord
{
    public const PURPOSES = ['card', 'page', 'fragment', 'header', 'footer', 'insert', 'shared'];

    public static function tableName()
    {
        return '{{%cms_site_view}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['cms_site_id', 'code', 'name'], 'required'],
            ['purpose', 'default', 'value' => 'card'],
            ['source', 'default', 'value' => ''],
            ['source', 'required', 'when' => fn (self $view) => in_array($view->purpose, ['card', 'page'], true), 'message' => 'Укажите источник данных шаблона.'],
            [['cms_site_id', 'current_version_id'], 'integer'],
            ['is_active', 'boolean'],
            ['code', 'match', 'pattern' => '~^[a-z0-9][a-z0-9_-]{0,63}$~D', 'message' => 'Код шаблона: строчные латинские буквы, цифры, «-» и «_», до 64 знаков.'],
            // Код стоит в HTML страниц, а поля шаблона описаны источником: после создания это не меняется.
            [['code', 'source', 'purpose', 'cms_site_id'], function ($attribute) {
                if (!$this->isNewRecord && $this->isAttributeChanged($attribute, false)) {
                    $this->addError($attribute, $this->getAttributeLabel($attribute).' шаблона не меняется.');
                }
            }],
            ['code', 'unique', 'targetAttribute' => ['cms_site_id', 'code'], 'message' => 'Шаблон с таким кодом на сайте уже есть.'],
            ['name', 'string', 'max' => 255],
            ['source', 'match', 'pattern' => '~^[a-z][a-z0-9_-]{0,63}$~D'],
            ['purpose', 'in', 'range' => self::PURPOSES],
        ]);
    }

    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), [
            'cms_site_id' => 'Сайт', 'code' => 'Код', 'name' => 'Название', 'source' => 'Источник данных', 'purpose' => 'Назначение',
            'current_version_id' => 'Текущая редакция', 'is_active' => 'Работает',
        ]);
    }

    public function getVersions()
    {
        return $this->hasMany(CmsSiteViewVersion::class, ['cms_site_view_id' => 'id'])->orderBy(['version' => SORT_DESC]);
    }

    public function getCurrentVersion()
    {
        return $this->hasOne(CmsSiteViewVersion::class, ['id' => 'current_version_id']);
    }
}
