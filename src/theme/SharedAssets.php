<?php
namespace skeeks\siteblocks\theme;

use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\css\Stylesheets;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use yii\caching\CacheInterface;
use yii\db\Query;

/**
 * Общие CSS и JS сайта. Хранятся как шаблоны с назначением shared: те же редакции, замок, набор изменений и предпросмотр.
 *
 * Подключаются на каждой странице, поэтому есть ли они, помнит кеш: запрос делает только первая страница после его сброса.
 */
final class SharedAssets
{
    /** вид => код шаблона; коды заняты */
    public const CODES = ['css' => 'shared-css', 'js' => 'shared-js'];

    /**
     * @param array<int, int> $drafts шаблон => редакция вместо опубликованной
     * @return array<string, array{id: int, version: int, name: string}> вид => что на сайте
     */
    public static function of(int $siteId, CacheInterface $store, array $drafts = []): array
    {
        $cache = new BlockCache($store, 86400);
        $key = ['shared', $siteId, $drafts];
        $value = $cache->get($key);
        if ($value === false) {
            $dependency = $cache->depend([DataTags::views($siteId)]);
            // С основного сервера: отставшая реплика отдала бы прежнее, а кеш держал бы его до следующей публикации.
            $value = CmsSiteView::getDb()->useMaster(fn () => self::load($siteId, $drafts));
            $cache->set($key, $value, $dependency);
        }

        return $value;
    }

    private static function load(int $siteId, array $drafts): array
    {
        try {
            $rows = (new Query)->select(['id', 'code', 'current_version_id'])->from(CmsSiteView::tableName())->andWhere(['cms_site_id' => $siteId, 'purpose' => 'shared', 'is_active' => 1])->all(CmsSiteView::getDb());
        } catch (\yii\db\Exception) {
            return []; // код обновили раньше, чем применили миграцию
        }
        $result = [];
        foreach ($rows as $row) {
            $kind = array_search($row['code'], self::CODES, true);
            $version = (int) ($drafts[(int) $row['id']] ?? $row['current_version_id']);
            $text = $kind && $version ? (string) CmsSiteViewVersion::find()->andWhere(['id' => $version, 'cms_site_view_id' => $row['id']])->one()?->$kind : '';
            if (trim($text) !== '') {
                $result[$kind] = ['id' => (int) $row['id'], 'version' => $version, 'name' => $kind === 'css' ? Stylesheets::fileName($row['code'], $version, $text) : ''];
            }
        }

        return $result;
    }
}
