<?php
namespace skeeks\siteblocks\models;

use skeeks\cms\base\ActiveRecord;
use yii\base\NotSupportedException;

/**
 * Редакция секции: всё, что в ней можно изменить. После создания не меняется и не удаляется.
 *
 * @property int $id
 * @property int $created_at
 * @property int|null $created_by
 * @property int $cms_site_section_id
 * @property int $version
 * @property string $name
 * @property string|null $question
 * @property int $is_shown
 * @property string|null $show_from
 * @property string|null $show_until
 * @property string|null $html
 * @property string|null $css
 * @property string|null $js
 * @property string|null $facts
 * @property string|null $search_text
 * @property string $client
 * @property string $note
 */
class CmsSiteSectionVersion extends ActiveRecord
{
    /** Из чего состоит редакция. Примечание, автор и найденное в HTML сюда не входят. */
    public const CONTENT = ['name', 'question', 'is_shown', 'show_from', 'show_until', 'html', 'css', 'js'];
    public const PARTS = ['html', 'css', 'js'];

    public static function tableName()
    {
        return '{{%cms_site_section_version}}';
    }

    public function rules()
    {
        return array_merge(parent::rules(), [
            [['cms_site_section_id', 'version', 'name'], 'required'],
            [['cms_site_section_id', 'version'], 'integer'],
            ['is_shown', 'boolean'],
            ['name', 'string', 'max' => 255],
            [['question', 'show_from', 'show_until', 'html', 'css', 'js', 'facts', 'search_text'], 'string'],
            [['note', 'client'], 'default', 'value' => ''],
            ['note', 'string', 'max' => 500],
            ['client', 'string', 'max' => 128],
        ]);
    }

    public function beforeSave($insert)
    {
        if (!$insert) {
            throw new NotSupportedException('Редакция секции не меняется: сохраните новую.');
        }

        return parent::beforeSave($insert);
    }

    public function beforeDelete()
    {
        throw new NotSupportedException('Редакции секций не удаляются.');
    }

    /** @return array<string, string|int|null> */
    public function content(): array
    {
        $content = $this->getAttributes(self::CONTENT);
        $content['is_shown'] = (int) $content['is_shown'];
        foreach (self::PARTS as $part) {
            $content[$part] = (string) $content[$part];
        }

        return $content;
    }

    /** Отпечаток содержания: одинаковые редакции неотличимы. */
    public static function print(array $content): string
    {
        return substr(hash('sha256', serialize(array_map(fn ($name) => (string) $content[$name], self::CONTENT))), 0, 16);
    }

    /** @return array{ids: list<string>, parts: list<string>, h1: int, root: string} */
    public function found(): array
    {
        $facts = json_decode((string) $this->facts, true);

        return (is_array($facts) ? $facts : []) + ['ids' => [], 'parts' => [], 'h1' => 0, 'root' => ''];
    }
}
