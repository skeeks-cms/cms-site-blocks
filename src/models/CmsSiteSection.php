<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;

/**
 * Секция страницы раздела. Содержание — в редакциях, здесь только код и указатель на редакцию, которая на сайте.
 * Меняют через section\SectionStore: там проверки, замки и нумерация.
 *
 * @property int $id
 * @property int $cms_site_id
 * @property int $cms_tree_id
 * @property string $code
 * @property int|null $current_version_id
 * @property int|null $updated_at
 * @property int|null $updated_by
 */
class CmsSiteSection extends ActiveRecord
{
    /** Буква первой: код — ещё и якорь страницы. */
    public const CODE = '~^[a-z][a-z0-9-]{1,29}$~D';

    public static function tableName()
    {
        return '{{%cms_site_section}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['cms_site_id', 'cms_tree_id', 'code'], 'required'],
            [['cms_site_id', 'cms_tree_id', 'current_version_id'], 'integer'],
            ['code', 'match', 'pattern' => self::CODE, 'message' => 'Код секции: от 2 до 30 знаков, строчная латиница, цифры и дефис, первая — буква.'],
            // На код опираются ссылки, стили, скрипты и помощник.
            [['code', 'cms_tree_id', 'cms_site_id'], function ($attribute) {
                if (!$this->isNewRecord && $this->isAttributeChanged($attribute, false)) {
                    $this->addError($attribute, $this->getAttributeLabel($attribute).' секции не меняется.');
                }
            }],
        ]);
    }

    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), ['cms_site_id' => 'Сайт', 'cms_tree_id' => 'Раздел', 'code' => 'Код', 'current_version_id' => 'Редакция на сайте']);
    }

    public function getVersions()
    {
        return $this->hasMany(CmsSiteSectionVersion::class, ['cms_site_section_id' => 'id'])->orderBy(['version' => SORT_DESC]);
    }

    public function getCurrentVersion()
    {
        return $this->hasOne(CmsSiteSectionVersion::class, ['id' => 'current_version_id']);
    }
}
