<?php
/**
 * Форма заявки на типовом сайте компании (example-area.php): формы, шаблон, страницы и заголовок окна заявки — только инструментами API через HTTP.
 *   docker exec <стенд>-php php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/example-form.php 8164
 * Печатает адреса. Повторный запуск собирает сайты заново, заявки остаются в «Сообщениях формы». Писем и SMS нет: у форм нет получателей, почта стенда пишется в файлы.
 */
require __DIR__.'/http.php';
$port = (int) ($argv[1] ?? 8164);
$hook(null);
@unlink(ROOT_DIR.'/frontend/web/favicon.ico');
exec('php '.__DIR__."/example-area.php $port 2>&1", $out, $exit);
$exit === 0 or exit("FAIL сайты не собраны:\n".implode("\n", $out));
$scopes = [...SCOPES, 'cms.view.script', 'cms.form.read', 'cms.form.write', 'cms.form_send.read', 'cms.site.read', 'cms.site.write'];
$db->createCommand()->update('{{%cms_oauth_access_token}}', ['scopes' => json_encode($scopes)], ['token_hash' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($token)])->execute();
$host = 'romashka.localhost';
$siteId = (int) $db->createCommand('SELECT cms_site_id FROM {{%cms_site_domain}} WHERE domain=:d', [':d' => $host])->queryScalar();
// У сотрудника стенда свой сайт, а помощник работает с тем, к которому обратился.
$db->createCommand()->update('{{%cms_user}}', ['cms_site_id' => $siteId], ['id' => $user->id])->execute();
$api = function (string $tool, array $arguments = []) use ($token, $host, $port): array {
    [$code, $body] = http("/cms/rest-api/tools/$tool", [CURLOPT_POSTFIELDS => json_encode($arguments ?: new stdClass, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ["Host: $host:$port", 'Content-Type: application/json', "Authorization: Bearer $token"]]);
    same(200, $code, "$tool: $body");

    return json_decode($body, true, 64, JSON_THROW_ON_ERROR)['data'];
};
$type = 'skeeks\cms\relatedProperties\propertyTypes\PropertyType';
$phone = ['name' => 'Телефон', 'code' => 'phone', 'component' => $type.'Text', 'component_settings' => ['fieldElement' => 'phone'], 'is_required' => true];
$name = ['name' => 'Ваше имя', 'code' => 'name', 'component' => $type.'Text'];
$api('form2_form_create_full', ['form' => ['name' => 'Заказ звонка', 'code' => 'callback', 'is_add_legal_checkbox' => true], 'properties' => [$name, $phone]]);
$api('form2_form_create_full', ['form' => ['name' => 'Стать партнёром', 'code' => 'partner', 'is_add_legal_checkbox' => true], 'properties' => [
    ['is_required' => true] + $name, $phone,
    ['name' => 'Город', 'code' => 'city', 'component' => $type.'List', 'enums' => [['value' => 'Москва'], ['value' => 'Казань']]],
    ['name' => 'Есть своя бригада', 'code' => 'team', 'component' => $type.'Bool', 'component_settings' => ['fieldElement' => 'checkbox']],
    ['name' => 'Работаете с НДС?', 'code' => 'vat', 'component' => $type.'Bool', 'component_settings' => ['fieldElement' => 'radioList']],
    ['name' => 'О себе', 'code' => 'about', 'component' => $type.'Text', 'component_settings' => ['fieldElement' => 'textarea']],
    ['name' => 'Презентация', 'code' => 'file', 'component' => $type.'StorageFile'],
]]);
$api('form2_form_create_full', ['form' => ['name' => 'Вопрос', 'code' => 'question', 'is_add_legal_checkbox' => false], 'properties' => [['name' => 'Вопрос', 'code' => 'text', 'component' => $type.'Text', 'is_required' => true]]]);

$root = (int) $db->createCommand('SELECT id FROM {{%cms_tree}} WHERE level=0 AND cms_site_id=:s', [':s' => $siteId])->queryScalar();
$page = function (string $code, string $name, string $view, string $html) use ($api, $root): void {
    $id = $api('cms_tree_create', ['parent_id' => $root, 'name' => $name, 'code' => $code, 'view_file' => $view, 'description_full' => $html])['id'];
    $api('cms_tree_update', ['id' => $id, 'published' => true]);
};
$set = $api('cms_change_set_save', ['name' => 'Формы'])['change_set']['id'];
$api('cms_view_draft_save', ['change_set_id' => $set, 'code' => 'fm-services', 'name' => 'Услуги и заявка', 'source' => 'section', 'parts' => [
    'wrapper' => '<section class="fm-list"><h2>Что мы делаем</h2><div class="fm-list__items">{{ items }}</div><h3>Не нашли своё? Спросите</h3><sx-block type="form" form="question" button="Спросить">Позвоните нам</sx-block></section>',
    'item' => '<a class="fm-list__item" href="{{ item.url }}">{{ item.name }}</a>', 'css' => '.fm-list__items{display:flex;flex-wrap:wrap;gap:12px}.fm-list__item{padding:16px;border-radius:8px;background:#f3f5f6}']]);
$check = $api('cms_change_set_validate', ['change_set_id' => $set]);
same([true, []], [$check['valid'], $check['errors']]);
$api('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $api('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state']]);

$block = '<sx-block type="form" form="partner" button="Стать партнёром">Позвоните нам: +7 (495) 000-11-22</sx-block>';
$style = '<style>.fm{max-width:720px;margin:0 auto;padding:32px 16px}</style>';
$page('partneram', 'Партнёрам', 'html-content', "$style<main class=\"fm\"><h1>Станьте партнёром</h1>$block</main>");
$page('dve-formy', 'Две формы', 'html-content', "$style<main class=\"fm\"><h1>Одна форма дважды</h1>$block<hr>$block<hr><h2>Прежняя вставка</h2>[sx]w=form&form_code=partner[/sx]</main>");
$page('vstavka', 'Прежняя вставка', 'html-content', "$style<main class=\"fm\"><h1>Прежняя вставка</h1>[sx]w=form&form_code=partner[/sx]</main>");
$page('v-obertke', 'Форма в обёртке', 'html-content', $style.'<main class="fm"><h1>Услуги</h1><sx-block type="section" parent="uslugi" view="fm-services"></sx-block></main>');
$page('net-formy', 'Формы нет', 'html-content', $style.'<main class="fm"><h1>Формы нет</h1><sx-block type="form" form="nope"><p>Позвоните нам: +7 (495) 000-11-22</p></sx-block></main>');
$theme = (int) $db->createCommand('SELECT id FROM {{%cms_theme}} WHERE is_active=1 AND cms_site_id=:s', [':s' => $siteId])->queryScalar();
$api('cms_theme_update', ['id' => $theme, 'config' => ['callback_title' => 'Перезвоним за 10 минут']]);

// Черновик: та же страница с другим заголовком. В просмотре ни одна форма не отправляется.
$draft = $api('cms_change_set_save', ['name' => 'Черновик страницы'])['change_set']['id'];
$id = (int) $db->createCommand("SELECT id FROM {{%cms_tree}} WHERE code='dve-formy' AND cms_site_id=:s", [':s' => $siteId])->queryScalar();
$text = $db->createCommand('SELECT description_full FROM {{%cms_tree}} WHERE id=:i', [':i' => $id])->queryScalar();
$api('cms_tree_update', ['change_set_id' => $draft, 'id' => $id, 'description_full' => str_replace('Одна форма дважды', 'Черновик', $text)]);
$preview = $api('cms_change_set_preview', ['change_set_id' => $draft, 'url' => '/dve-formy'])['links'][0]['url'];

exec('rm -rf '.ROOT_DIR.'/frontend/runtime/cache');
foreach (['форма в тексте' => '/partneram', 'две одинаковые, прежняя вставка и окно' => '/dve-formy', 'только прежняя вставка' => '/vstavka', 'форма в обёртке списка' => '/v-obertke', 'нет такой формы — запасной текст' => '/net-formy', 'значок' => '/favicon.ico'] as $about => $path) {
    echo "  $about: http://$host:$port$path\n";
}
echo '  просмотр черновика: ', preg_replace('~^https?://[^/]+~', "http://$host:$port", $preview), "\n";
