<?php
namespace skeeks\siteblocks\cache;

use skeeks\cms\models\CmsContentElement;
use yii\base\Event;
use yii\caching\TagDependency;
use yii\db\AfterSaveEvent;
use yii\db\BaseActiveRecord;
use yii\db\Connection;
use yii\db\Query;

/**
 * Метки данных, из которых собраны блоки, и их сброс при сохранении записей ядра.
 *
 * Своих меток мало: штатные (HasTableCache) общие на таблицу, поэтому обмен товарами сбрасывал бы и блог, а при удалении
 * и внутри транзакции срабатывают раньше, чем данные изменились.
 */
final class DataTags
{
    private const PREFIX = 'sx-site-blocks:';

    /** @var array<string, true> сброшенное внутри открытой транзакции: после неё сбрасывается ещё раз */
    private static array $pending = [];
    /** @var array{0: int, 1: list<string>}|null */
    private static ?array $lastElement = null;

    public static function content(int $siteId, int $contentId): string { return self::PREFIX."content:$siteId:$contentId"; }
    /** Записи любого вида: поле-ссылка без указанного вида содержимого. */
    public static function contents(int $siteId): string { return self::PREFIX."contents:$siteId"; }
    public static function tree(int $siteId): string { return self::PREFIX."tree:$siteId"; }
    public static function contacts(int $siteId): string { return self::PREFIX."contacts:$siteId"; }
    public static function site(): string { return self::PREFIX.'site'; }
    /** Шаблоны и места сайта: по ней общие CSS и JS узнают о публикации, а точка шапки — о назначенном месте. */
    public static function views(int $siteId): string { return self::PREFIX."views:$siteId"; }
    /** Темы сайта: логотип из их настроек. */
    public static function theme(int $siteId): string { return self::PREFIX."theme:$siteId"; }
    /** Виды содержимого, поля и списки значений. */
    public static function schema(): string { return self::PREFIX.'schema'; }
    public static function files(): string { return self::PREFIX.'files'; }

    public static function subscribe(): void
    {
        foreach ([BaseActiveRecord::EVENT_AFTER_INSERT, BaseActiveRecord::EVENT_AFTER_UPDATE, BaseActiveRecord::EVENT_AFTER_DELETE] as $name) {
            Event::on(BaseActiveRecord::class, $name, [self::class, 'onChange']);
        }
        Event::on(Connection::class, Connection::EVENT_COMMIT_TRANSACTION, [self::class, 'onCommit']);
        Event::on(Connection::class, Connection::EVENT_ROLLBACK_TRANSACTION, [self::class, 'onCommit']);
    }

    /** Сбой сброса не должен помешать сохранить запись. */
    public static function onChange(Event $event): void
    {
        try {
            $tags = self::tags($event);
            if ($tags) {
                self::invalidate($tags);
                $db = $event->sender::getDb();
                if ($db instanceof Connection && $db->getTransaction() !== null) {
                    self::$pending += array_fill_keys($tags, true);
                }
            }
        } catch (\Throwable $e) {
            \Yii::warning('Кеш блоков не сброшен: '.$e, 'skeeks\siteblocks');
        }
    }

    public static function onCommit(): void
    {
        if (self::$pending) {
            $tags = array_keys(self::$pending);
            self::$pending = [];
            try {
                self::invalidate($tags);
            } catch (\Throwable $e) {
                \Yii::warning('Кеш блоков не сброшен: '.$e, 'skeeks\siteblocks');
            }
        }
    }

    /** @param list<string> $tags */
    public static function invalidate(array $tags): void
    {
        $cache = \Yii::$app->get('cache', false);
        if (!$cache) {
            return;
        }
        // Метки нет — от неё ничего не зависит. На обмене тысяч товаров это чтение вместо записи.
        $known = array_filter($tags, fn ($tag) => $cache->exists([TagDependency::class, $tag]));
        if ($known) {
            TagDependency::invalidate($cache, array_values($known));
        }
    }

    /** @return list<string> */
    private static function tags(Event $event): array
    {
        $record = $event->sender;
        $table = str_replace(['{{%', '}}'], '', $record::tableName());
        $inserted = $event->name === BaseActiveRecord::EVENT_AFTER_INSERT;
        switch ($table) {
            case 'cms_content_element':
                self::$lastElement = null;
                $tags = [];
                $old = $event instanceof AfterSaveEvent ? $event->changedAttributes : [];
                foreach ([$record->cms_site_id, $old['cms_site_id'] ?? null] as $site) {
                    if ($site) {
                        $tags[self::contents((int) $site)] = true;
                    }
                    foreach ([$record->content_id, $old['content_id'] ?? null] as $content) {
                        if ($site && $content) {
                            $tags[self::content((int) $site, (int) $content)] = true;
                        }
                    }
                }

                return array_keys($tags);

            case 'cms_content_element_property':
            case 'cms_content_element_tree':
                return self::elementTags((int) $record->element_id);
            case 'cms_content_element_image':
                return self::elementTags((int) $record->content_element_id);

            case 'cms_content':
            case 'cms_content_property':
            case 'cms_content_property_enum':
            case 'cms_content_property2content':
            case 'cms_tree_type_property':
            case 'cms_tree_type_property_enum':
            case 'cms_tree_type_property2type':
                return [self::schema()];

            case 'cms_tree':
                $old = $event instanceof AfterSaveEvent ? $event->changedAttributes : [];

                return array_map(fn ($site) => self::tree((int) $site), array_values(array_unique(array_filter([$record->cms_site_id, $old['cms_site_id'] ?? null]))));

            case 'cms_tree_property':
            case 'cms_tree_image':
                $id = $table === 'cms_tree_property' ? $record->element_id : $record->tree_id;
                $site = (new Query)->select('cms_site_id')->from('{{%cms_tree}}')->where(['id' => $id])->scalar($record::getDb());

                return $site ? [self::tree((int) $site)] : [];

            case 'cms_storage_file':
                return $inserted ? [] : [self::files()];

            case 'cms_site_phone':
            case 'cms_site_email':
            case 'cms_site_address':
            case 'cms_site_social':
                return [self::contacts((int) $record->cms_site_id)];
            case 'cms_site_address_phone':
            case 'cms_site_address_email':
                $site = (new Query)->select('cms_site_id')->from('{{%cms_site_address}}')->where(['id' => $record->cms_site_address_id])->scalar($record::getDb());

                return $site ? [self::contacts((int) $site)] : [];

            case 'cms_site_view':
            case 'cms_site_view_place':
                return [self::views((int) $record->cms_site_id)];
            case 'cms_theme':
                return [self::theme((int) $record->cms_site_id)];
            case 'cms_site':
                return [self::site(), self::contacts((int) $record->id)];
            case 'cms_site_domain':
            case 'cms_saved_filter':
            case 'cms_component_settings': // webp и качество уменьшенных картинок
                return [self::site()];
        }

        return [];
    }

    /** Поля записи сохраняются отдельно от неё самой, десятками строк на запись. */
    private static function elementTags(int $id): array
    {
        if (self::$lastElement === null || self::$lastElement[0] !== $id) {
            $row = (new Query)->select(['cms_site_id', 'content_id'])->from('{{%cms_content_element}}')->where(['id' => $id])->one(CmsContentElement::getDb());
            self::$lastElement = [$id, $row && $row['cms_site_id'] && $row['content_id'] ? [self::content((int) $row['cms_site_id'], (int) $row['content_id']), self::contents((int) $row['cms_site_id'])] : []];
        }

        return self::$lastElement[1];
    }
}
