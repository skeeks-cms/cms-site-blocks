<?php
/**
 * Страница «Дилеры» на типовом сайте компании (example-form.php): вид содержимого, поля, записи, фрагмент, два шаблона, страницы и форма — только инструментами
 * API через HTTP. Служба карт — подменная (ymaps.js), ключ — выдуманный.
 *   docker exec <стенд>-php php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/example-dealers.php 8164
 * С третьим параметром json печатает номера для испытаний.
 */
require __DIR__.'/http.php';
$port = (int) ($argv[1] ?? 8164);
$isJson = ($argv[2] ?? '') === 'json';
exec('php '.__DIR__."/example-form.php $port 2>&1", $out, $exit);
$exit === 0 or exit("FAIL сайт не собран:\n".implode("\n", $out));
$host = 'romashka.localhost';
$siteId = (int) $db->createCommand('SELECT cms_site_id FROM {{%cms_site_domain}} WHERE domain=:d', [':d' => $host])->queryScalar();
$db->createCommand()->update('{{%cms_oauth_access_token}}', ['scopes' => json_encode([...SCOPES, 'cms.view.script', 'cms.form.read', 'cms.form.write', 'cms.site.read'])], ['token_hash' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($token)])->execute();
$db->createCommand()->update('{{%cms_user}}', ['cms_site_id' => $siteId], ['id' => $user->id])->execute();
// Прежний прогон: вид содержимого общий на всю установку, код у него один.
$db->createCommand()->delete('{{%cms_content}}', ['code' => 'dealers'])->execute();
$db->createCommand()->delete('{{%cms_component_settings}}', ['component' => skeeks\cms\ya\map\YaMapComponent::class])->execute();
$api = function (string $tool, array $arguments = [], int $status = 200) use ($token, $host, $port): array {
    [$code, $body] = http("/cms/rest-api/tools/$tool", [CURLOPT_POSTFIELDS => json_encode($arguments ?: new stdClass, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ["Host: $host:$port", 'Content-Type: application/json', "Authorization: Bearer $token"]]);
    same($status, $code, "$tool: $body");
    $answer = json_decode($body, true, 64, JSON_THROW_ON_ERROR);

    return $status === 200 ? $answer['data'] : $answer;
};
$type = 'skeeks\cms\relatedProperties\propertyTypes\PropertyType';
$dealers = $api('cms_content_create', ['name' => 'Дилеры', 'code' => 'dealers', 'content_type' => $api('cms_content_get', ['id' => 1])['content_type'], 'is_active' => true, 'is_have_page' => true]);
$dealers = (int) ($dealers['id'] ?? $dealers['content']['id']);
// Поле с точкой есть в том же перечне компонентов, что и остальные.
same(true, in_array('skeeks\cms\ya\map\related\YaMap', array_column($api('cms_content_property_component_list')['items'], 'id'), true));
foreach ([['Город', 'city', $type.'Text'], ['Адрес', 'address', $type.'Text'], ['Телефон', 'phone', $type.'Text'], ['Точка на карте', 'coords', 'skeeks\cms\ya\map\related\YaMap']] as [$name, $code, $component]) {
    // У прежнего прогона остались свои: код поля на сайте один.
    $db->createCommand()->delete('{{%cms_content_property}}', ['code' => $code, 'cms_site_id' => $siteId])->execute();
    $api('cms_content_property_create', ['name' => $name, 'code' => $code, 'component' => $component, 'content_ids' => [$dealers]]);
}
$root = (int) $db->createCommand('SELECT id FROM {{%cms_tree}} WHERE level=0 AND cms_site_id=:s', [':s' => $siteId])->queryScalar();
$page = function (string $code, string $name, string $html, ?int $set = null) use ($api, $root): int {
    $id = (int) $api('cms_tree_create', ['parent_id' => $root, 'name' => $name, 'code' => $code, 'view_file' => 'html-content', 'description_full' => $set ? '<main><h1>Скоро</h1></main>' : $html])['id'];
    $api('cms_tree_update', ['id' => $id, 'publish' => true]);
    $set and $api('cms_tree_update', ['id' => $id, 'change_set_id' => $set, 'description_full' => $html]);

    return $id;
};
$ids = [];
foreach ([['Чистый дом', 'Москва', 'ул. Примерная, 5', '55.7558,37.6173'], ['Блеск', 'Москва', 'Тестовый пр-т, 12', '55.80,37.50'], ['Волга-Сервис', 'Казань', 'ул. Образцовая, 3', '55.7963,49.1088'], ['Кама', 'Казань', 'Пробный пер., 8', '55.75,49.20'], ['Север', 'Тверь', 'наб. Условная, 1', '56.8587,35.9176'], ['Выездной дилер', '', 'по всей области', ''], ['Ока', 'Рязань', 'адрес уточняется', '']] as $i => [$name, $city, $address, $coords]) {
    $ids[$name] = (int) $api('cms_content_element_create', ['content_id' => $dealers, 'tree_id' => $root, 'name' => $name, 'code' => 'dealer-'.($i + 1), 'publish' => true, 'priority' => $i + 1, 'description_short' => '<p>Уборка квартир и офисов, свои средства.</p>',
        'properties' => array_filter(['city' => $city, 'address' => $address, 'phone' => '+7 (495) 000-00-0'.$i, 'coords' => $coords])])['id'];
}
$api('form2_form_create_full', ['form' => ['name' => 'Стать дилером', 'code' => 'dealer', 'is_add_legal_checkbox' => true], 'properties' => [
    ['name' => 'Ваше имя', 'code' => 'name', 'component' => $type.'Text', 'is_required' => true], ['name' => 'Телефон', 'code' => 'phone', 'component' => $type.'Text', 'component_settings' => ['fieldElement' => 'phone'], 'is_required' => true], ['name' => 'Город', 'code' => 'city', 'component' => $type.'Text']]]);

$set = $api('cms_change_set_save', ['name' => 'Страница «Дилеры»'])['change_set']['id'];
$draft = ['change_set_id' => $set, 'with' => ['content' => 'dealers']];
$slider = $api('cms_view_source_get', ['source' => 'content', 'example' => 'cards-slider'])['example'];
$card = ['item' => '<article class="card">
  <h3 class="card__title"><a href="{{ item.url }}">{{ item.name }}</a></h3>
  <p class="card__text">{% if item.props.city %}<b>{{ item.props.city }}</b>, {% endif %}{{ item.props.address }}<br>{{ item.props.phone }}</p>
</article>', 'css' => $slider['fragments']['card']['parts']['css']];
$views = [
    ['code' => 'dealer-card', 'name' => 'Карточка дилера', 'purpose' => 'fragment', 'params' => ['item' => 'content=dealers'], 'parts' => $card],
    ['code' => 'dealers-map', 'name' => 'Дилеры: карта и сетка', 'source' => 'content', 'parts' => ['wrapper' => '<div class="dealers">{% part "choices", field: "city", label: "Все города" %}{% part "map", point: "coords", class: "dealers__map" %}<div class="cards-grid">{{ items }}</div></div>',
        'item' => '{% render "dealer-card", item: item %}', 'css' => $api('cms_view_source_get', ['source' => 'content', 'example' => 'cards-grid'])['example']['parts']['css'].".dealers{display:grid;gap:24px;--sx-map-height:360px}\n@media (max-width:599px){.dealers{--sx-map-height:260px}}"]],
    ['code' => 'dealers-slider', 'name' => 'Дилеры: слайдер', 'source' => 'content', 'parts' => ['wrapper' => '<div class="dealers">{% part "choices", field: "city", label: "Все города" %}'.$slider['parts']['wrapper'].'</div>', 'item' => '{% render "dealer-card", item: item %}', 'css' => $slider['parts']['css'].'.dealers{display:grid;gap:24px;min-width:0}.dealers>*{min-width:0}', 'js' => $slider['parts']['js']]],
];
foreach ($views as $view) {
    $saved = $api('cms_view_draft_save', array_diff_key($draft, $view['code'] === 'dealer-card' ? ['with' => 1] : []) + $view);
    same([true, []], [$saved['valid'], $saved['issues']], $view['code']);
    // Ключа ещё нет: проверка говорит, что настроить.
    same($view['code'] === 'dealers-map' ? ['part.map.key'] : [], array_column($saved['advice'] ?? [], 'code'), $view['code']);
}
$html = fn (string $view, string $title) => "<style>.dl{max-width:1140px;margin:0 auto;padding:32px 16px;display:grid;gap:32px}.dl>*{min-width:0}</style><main class=\"dl\"><h1>$title</h1>\n<sx-block type=\"content\" content=\"dealers\" limit=\"200\" view=\"$view\"><p>Список дилеров временно недоступен: +7 (495) 000-11-22</p></sx-block>\n<section><h2>Стать дилером</h2><sx-block type=\"form\" form=\"dealer\" button=\"Стать дилером\">Позвоните нам: +7 (495) 000-11-22</sx-block></section></main>";
$pages = ['dilery' => $page('dilery', 'Дилеры', $html('dealers-map', 'Дилеры'), $set), 'dilery-slayder' => $page('dilery-slayder', 'Дилеры: слайдер', $html('dealers-slider', 'Дилеры, слайдер'), $set)];
$api('cms_site_asset_save', ['change_set_id' => $set, 'kind' => 'css', 'text' => '.card__title a{color:inherit}']);
$check = $api('cms_change_set_validate', ['change_set_id' => $set]);
same([true, []], [$check['valid'], $check['errors']], json_encode($check, JSON_UNESCAPED_UNICODE));
$preview = $api('cms_change_set_preview', ['change_set_id' => $set, 'url' => '/dilery'])['links'][0]['url'];
if ($isJson) { // набор публикуют и возвращают испытания
    exit(json_encode(['set' => $set, 'pages' => $pages, 'ids' => $ids, 'content' => $dealers, 'site' => $siteId, 'preview' => $preview, 'token' => $token], JSON_UNESCAPED_UNICODE));
}
$api('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $api('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state']]);
// Ключ карт — настройка модуля, инструмента API для неё нет: её вписывают в админке.
$db->createCommand()->insert('{{%cms_component_settings}}', ['component' => skeeks\cms\ya\map\YaMapComponent::class, 'value' => json_encode(['api_key' => 'stand-not-a-key']), 'cms_site_id' => $siteId])->execute();
// Для испытаний в браузере: слайдер и его копия под другим кодом рядом с чужим слайдером того же имени; адреса сайта на карте.
$put = fn (string $code, string $source, array $parts) => $api('cms_view_publish', ['code' => $code, 'version' => $api('cms_view_draft_save', ['code' => $code, 'name' => $code, 'source' => $source, 'parts' => $parts])['version'], 'current_version' => 0]);
$put('dealers-slider-2', 'content', $views[2]['parts']);
$put('addresses-map', 'contacts', ['wrapper' => '<div class="addresses">{{ items }}{% part "map" %}</div>', 'item' => '<address class="card">{{ item.phones[0].value }}</address>']);
$block = fn (string $view) => "<sx-block type=\"content\" content=\"dealers\" limit=\"200\" view=\"$view\"></sx-block>";
$page('dva-slaydera', 'Два слайдера', '<main class="dl"><h1>Два слайдера</h1><div class="cards-slider" id="other"><div class="cards-slider__track"><p>Чужой слайдер</p></div></div>'.$block('dealers-slider').$block('dealers-slider-2').'</main>');
$page('adresa', 'Адреса', '<main class="dl"><h1>Адреса</h1><sx-block type="contacts" view="addresses-map"></sx-block></main>');
exec('rm -rf '.ROOT_DIR.'/frontend/runtime/cache');
echo implode("\n", $out), "\n  дилеры, карта и сетка: http://$host:$port/dilery\n  дилеры, слайдер: http://$host:$port/dilery-slayder\n  два слайдера и чужой: http://$host:$port/dva-slaydera\n  адреса сайта на карте: http://$host:$port/adresa\n";
