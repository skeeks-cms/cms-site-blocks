<?php
/**
 * Страницы для проверки настоящим браузером: ссылка просмотра набора со скриптом и такая же опубликованная страница.
 *   docker exec sxblk-php php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/browser-preview.php        печатает пути страниц
 *   docker exec sxblk-php php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/browser-preview.php down   убирает их
 * На странице скрипт сам пишет, что ему доступно: куки, хранилище, запрос к сайту, окно; рядом — вычисленные стили и порядок.
 */
require __DIR__.'/boot.php';
require __DIR__.'/key.php';
use skeeks\siteblocks\models\{CmsSiteChangeSet, CmsSiteView};
use skeeks\siteblocks\preview\PreviewLink;

Fixture::$site = skeeks\cms\models\CmsSite::findOne(6);
Fixture::enter(Fixture::$site);
$db = Yii::$app->db;
$db->createCommand()->delete('{{%cms_tree}}', ['code' => ['sxb-draft', 'sxb-live'], 'cms_site_id' => 6])->execute();
$db->createCommand("UPDATE {{%cms_site_view}} SET current_version_id=NULL WHERE cms_site_id=6 AND code IN ('shared-css','shared-js','sxb')")->execute();
exec('rm -rf /app/new/frontend/runtime/cache');
if (($argv[1] ?? '') === 'down') {
    exit;
}
person();
$type = (int) $db->createCommand('SELECT tree_type_id FROM {{%cms_tree}} WHERE cms_site_id=6 AND level=1 AND tree_type_id IS NOT NULL ORDER BY id LIMIT 1')->queryScalar();
$root = Fixture::$site->rootCmsTree;
$id = [];
foreach (['draft', 'live'] as $name) {
    $db->createCommand()->insert('{{%cms_tree}}', ['cms_site_id' => 6, 'pid' => $root->id, 'pids' => (string) $root->id, 'level' => 1, 'code' => "sxb-$name", 'dir' => "sxb-$name", 'name' => "Браузер $name", 'seo_h1' => '', 'active' => 'Y', 'priority' => 9999, 'view_file' => 'html-content', 'tree_type_id' => $type, 'description_full' => 'x'])->execute();
    $id[$name] = (int) $db->lastInsertID;
}
$probe = <<<'JS'
var out = document.querySelector('#out'), say = function (k, v) { out.textContent += k + '=' + v + '; '; };
var safe = function (f) { try { return f(); } catch (e) { return 'закрыто'; } };
say('скрипт', 'работает');
say('источник', self.origin);
say('куки', safe(function () { if (self.origin !== 'null') document.cookie = 'sxb=1; path=/; max-age=3600'; return document.cookie.indexOf('sxb=1') >= 0 ? 'видны' : 'нет'; }));
say('хранилище', safe(function () { localStorage.setItem('sxb', '1'); return 'открыто'; }));
if (self.origin === 'null') say('окно', safe(function () { var w = window.open('/', '_blank'); if (w) { w.close(); return 'открыто'; } return 'закрыто'; }));
fetch('/', {credentials: 'include'}).then(function () { say('запрос', 'прошёл'); }, function () { say('запрос', 'закрыт'); }).then(function () {
    var box = getComputedStyle(document.querySelector('.sxb'));
    say('стили', [box.borderTopColor, box.color, box.backgroundColor].join(' | '));
    say('блоков', document.querySelectorAll('[data-sx-block]').length);
    out.setAttribute('data-ready', '1');
});
JS;
$css = fn (string $kind) => ['shared' => '.sxb{border:3px solid rgb(1,1,1);color:rgb(1,1,1);background:rgb(1,1,1)} body{font-family:var(--site-font-text)}', 'view' => '.sxb{color:var(--site-color-primary);background:rgb(3,3,3)}'][$kind];
foreach (['draft', 'live'] as $name) {
    $set = newSet("Браузер $name");
    foreach (['css' => $css('shared'), 'js' => 'window.sxbShared = 1;'] as $kind => $text) {
        $read = call('cms_site_asset_get', ['kind' => $kind]);
        call('cms_site_asset_save', ['kind' => $kind, 'text' => $text."/* $name */", 'change_set_id' => $set] + ($read['latest_version'] ? ['version' => $read['latest_version']] : []), scripter());
    }
    $view = CmsSiteView::findOne(['code' => 'sxb', 'cms_site_id' => 6]);
    call('cms_view_draft_save', ['code' => 'sxb', 'source' => 'contacts', 'parts' => ['item' => '<p class="sxb">Блок</p>', 'css' => $css('view'), 'js' => $probe."\n// $name"], 'change_set_id' => $set] + ($view ? ['version' => (int) $view->getVersions()->max('version')] : []), scripter());
    call('cms_tree_update', ['id' => $id[$name], 'description_full' => '<h1>'.$name.'</h1><p id="out"></p><sx-block type="contacts" view="sxb"></sx-block>'.($name === 'draft' ? '<script>document.title = "черновой скрипт страницы"</script>' : ''), 'change_set_id' => $set], scripter());
    if ($name === 'draft') {
        echo PreviewLink::sign(CmsSiteChangeSet::findOne($set), '/sxb-draft'), "\n";
    } else {
        call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], scripter());
        echo "/sxb-live\n";
    }
}
exec('rm -rf /app/new/frontend/runtime/cache');
