<?php
namespace skeeks\siteblocks\preview;

use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsTheme;
use skeeks\cms\models\Tree;
use skeeks\cms\revision\Revisions;
use yii\base\Event;
use yii\db\BaseActiveRecord;

/**
 * Черновики одного показа. Текст ставится в запись сразу после чтения из базы, шаблоны подставляет ViewStore.
 *
 * Допустимо только на базе «только для чтения» (ReadOnlyDatabase): обычная сохранила бы такую запись вместе с черновиком. Прежнее
 * значение тоже заменяется, поэтому запись не считает текст изменённым.
 */
final class Drafts
{
    /** @var array<string, array<int, array<string, string|null>>> таблица => номер => поле => текст */
    private array $texts = [];
    /** @var array<int, int> шаблон => редакция */
    public array $views = [];
    /** @var array<int, int> место => запись его истории */
    public array $places = [];
    /** @var array<int, int> секция => редакция */
    public array $sections = [];
    /** @var array<int, list<int>> раздел => порядок секций */
    public array $orders = [];

    public function text(string $type, int $id, string $field, ?string $text): void
    {
        $this->texts[$type][$id][$field] = $text;
    }

    /** @return array<int, array<string, string|null>> тема => настройки */
    public function themes(): array
    {
        return $this->texts[Revisions::THEME] ?? [];
    }

    public function attach(): void
    {
        // Обработчик класса идёт после поведений записи: настройки темы уже разобраны.
        foreach ([Revisions::TREE => Tree::class, Revisions::ELEMENT => CmsContentElement::class, Revisions::THEME => CmsTheme::class] as $type => $class) {
            if (!empty($this->texts[$type])) {
                Event::on($class, BaseActiveRecord::EVENT_AFTER_FIND, fn (Event $event) => $this->put($type, $event->sender));
            }
        }
    }

    private function put(string $type, BaseActiveRecord $record): void
    {
        $read = $record->getOldAttributes();
        $texts = isset($read['id']) ? $this->texts[$type][(int) $read['id']] ?? [] : [];
        if ($type === Revisions::THEME) {
            if ($texts && array_key_exists('config', $read)) {
                $config = array_filter($texts, fn ($text) => $text !== null) + array_diff_key((array) $record->config, $texts);
                $record->config = $config;
                $record->setOldAttribute('config', $config);
            }

            return;
        }
        foreach ($texts as $field => $text) {
            if (array_key_exists($field, $read)) { // запись могли прочитать без текста
                $record->setAttribute($field, (string) $text);
                $record->setOldAttribute($field, (string) $text);
            }
        }
    }
}
