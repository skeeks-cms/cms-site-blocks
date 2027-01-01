<?php
/**
 * Товары настоящим путём, через HTTP: описание источника → образец → набор → просмотр → публикация → возврат, ключом без права на скрипты.
 * Сайт стенда №6 на время проверки — магазин.
 */
require __DIR__.'/http.php';
$content = (int) Yii::$app->shop->contentProducts->id;
$clean = function () use ($db, $content): void {
    foreach (['shop_product_price' => 'product_id', 'shop_store_product' => 'shop_product_id', 'shop_product' => 'id'] as $table => $column) {
        $db->createCommand("DELETE t FROM {{%$table}} t JOIN {{%cms_content_element}} e ON e.id=t.$column WHERE e.cms_site_id=6 AND e.code LIKE 'sxp-%'")->execute();
    }
    $db->createCommand("DELETE FROM {{%cms_content_element}} WHERE cms_site_id=6 AND code LIKE 'sxp-%'")->execute();
    $db->createCommand('UPDATE {{%cms_site_view}} SET current_version_id=NULL WHERE cms_site_id=6 AND code IN ("product-card","products-slider","products-grid")')->execute();
    foreach (['cms_site_view' => ['cms_site_id' => 6, 'code' => ['product-card', 'products-slider', 'products-grid']], 'cms_tree' => ['cms_site_id' => 6, 'code' => 'sxp-shop'], 'shop_type_price' => ['cms_site_id' => 6, 'name' => 'sxp'], 'shop_store' => ['cms_site_id' => 6, 'name' => 'sxp'], 'shop_discount' => ['cms_site_id' => 6, 'name' => 'sxp']] as $table => $where) {
        $db->createCommand()->delete('{{%'.$table.'}}', $where)->execute();
    }
    exec('rm -rf /app/new/frontend/runtime/cache');
};
$clean();
$add = function (string $table, array $row) use ($db): int { $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute(); return (int) $db->lastInsertID; };
$db->createCommand('INSERT IGNORE INTO {{%shop_site}} (id) VALUES (6)')->execute();
$was = $db->createCommand('SELECT * FROM {{%shop_site}} WHERE id=6')->queryOne();
$db->createCommand()->update('{{%shop_site}}', ['is_show_prices' => 1, 'is_show_prices_only_quantity' => 0, 'is_show_product_only_quantity' => 0], ['id' => 6])->execute();
$default = $db->createCommand('SELECT id FROM {{%shop_type_price}} WHERE cms_site_id=6 AND is_default=1')->queryScalar();
$price = $default ?: $add('shop_type_price', ['cms_site_id' => 6, 'name' => 'sxp', 'is_default' => 1]);
$store = $add('shop_store', ['cms_site_id' => 6, 'name' => 'sxp']);
$image = (int) $db->createCommand("SELECT id FROM {{%cms_storage_file}} WHERE cluster_id='local' AND image_width > 700 ORDER BY id LIMIT 1")->queryScalar();
$ids = [];
for ($i = 1; $i <= 5; $i++) {
    $ids[$i] = $add('cms_content_element', ['content_id' => $content, 'cms_site_id' => 6, 'tree_id' => $site->rootCmsTree->id, 'image_id' => $image, 'code' => "sxp-$i", 'name' => "Товар $i <b>", 'active' => 'Y', 'priority' => 500, 'published_at' => time() - 100, 'show_counter' => 2000000000 - $i, 'meta_title' => '', 'seo_h1' => '']);
    $add('shop_product', ['id' => $ids[$i], 'quantity' => 5, 'measure_code' => '796', 'product_type' => 'simple']);
    $add('shop_product_price', ['product_id' => $ids[$i], 'type_price_id' => $price, 'price' => 1000 * $i, 'currency_code' => 'RUB']);
    $add('shop_store_product', ['shop_store_id' => $store, 'shop_product_id' => $ids[$i], 'quantity' => 5, 'name' => 'x', 'external_id' => "sxp-$i"]);
}
$root = $site->rootCmsTree;
$type = (int) $db->createCommand('SELECT tree_type_id FROM {{%cms_tree}} WHERE cms_site_id=6 AND level=1 AND tree_type_id IS NOT NULL ORDER BY id LIMIT 1')->queryScalar();
$tree = $add('cms_tree', ['cms_site_id' => 6, 'pid' => $root->id, 'pids' => (string) $root->id, 'level' => 1, 'code' => 'sxp-shop', 'dir' => 'sxp-shop', 'name' => 'Магазин', 'seo_h1' => '', 'active' => 'Y', 'priority' => 9999, 'view_file' => 'html-content', 'tree_type_id' => $type, 'description_full' => '<main id="t"><h1>Скоро</h1></main>', 'description_short' => '']);
$hook(null);
$calls = [];
$api = function (string $tool, array $arguments = []) use ($rest, $other, &$calls): array { $calls[] = $tool; return $rest($tool, $arguments, 200, $other); };
$plain = fn (string $html) => preg_replace('~[\s\x{a0}]+~u', ' ', $html);

test('product.rest', function () use ($api, $add, $tree, $local, $plain, $db, $ids, &$calls) {
    // Помощник ничего не знает о ценах, складах и вариантах: семь вызовов от описания до сайта.
    $source = $api('cms_view_source_get', ['source' => 'product']);
    ok(str_contains($source['fields']['item.price'], 'например') && isset($source['examples']['products-slider'], $source['params']['skip']) && array_keys($source['wrapper_parts']['parts']) === ['more'], json_encode($source, JSON_UNESCAPED_UNICODE));
    $example = $api('cms_view_source_get', ['source' => 'product', 'example' => 'products-slider'])['example'];
    $set = $api('cms_change_set_save', ['name' => 'Товары '.bin2hex(random_bytes(3))])['change_set']['id'];
    foreach ($example['fragments'] as $code => $fragment) {
        same([true, []], array_values(array_intersect_key($api('cms_view_draft_save', ['code' => $code, 'change_set_id' => $set] + $fragment), ['valid' => 1, 'issues' => 1])));
    }
    $saved = $api('cms_view_draft_save', ['code' => $example['code'], 'source' => 'product', 'parts' => $example['parts'], 'change_set_id' => $set]);
    same([true, []], [$saved['valid'], $saved['issues']]);
    $api('cms_tree_update', ['id' => $tree, 'change_set_id' => $set, 'description_full' => '<main id="t"><h1>Магазин</h1><sx-block type="product" view="products-slider" sort="popular" limit="1"></sx-block><sx-block type="product" view="products-slider" sort="popular" skip="1" limit="3"></sx-block></main>']);
    $links = $api('cms_change_set_preview', ['change_set_id' => $set])['links'];
    same(7, count($calls), 'вызовы: '.implode(' ', $calls));
    [$status, $html, $headers] = http($local($links[0]['url']));
    ok($status === 200 && substr_count($html, 'class="product-card"') === 4 && !str_contains($html, 'data-sx-element') && substr_count($html, 'aria-disabled="true"') === 12 && str_contains($plain($html), '1 000 ₽') && str_contains($html, 'Товар 1 &lt;b&gt;') && stripos($headers, 'set-cookie') === false, "предпросмотр: $status");
    ok(!str_contains(http('/sxp-shop')[1], 'product-card'), 'сайт прежний');
    $check = $api('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, []], [$check['valid'], $check['errors']], json_encode($check, JSON_UNESCAPED_UNICODE));
    same('published', $api('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $api('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state']])['state']);
    $html = http('/sxp-shop')[1];
    preg_match_all('~<h3 class="product-card__title"><a href="[^"]+">([^<]+)</a>~', $html, $m);
    same(array_map(fn ($i) => "Товар $i &lt;b&gt;", [1, 2, 3, 4]), $m[1], 'первый и остальные без повтора');
    same([4, 1], [substr_count($html, 'data-sx-element="cart"'), preg_match_all('~ProductButtons[^"]*\\.js~', $html)], 'кнопки и один скрипт');
    ok(str_contains($html, 'new sx.classes.shop.App('), 'магазин подключён и без темы магазина');
    // Нажатие: прежнее действие сервера, корзина и отметки посетителя, и отметка в следующем показе.
    $jar = tempnam('/tmp', 'jar');
    $own = http('/sxp-shop', [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar])[1];
    preg_match('~name="csrf-token" content="([^"]+)"~', $own, $token);
    $post = fn (string $path, array $data) => json_decode(http($path, [CURLOPT_POSTFIELDS => http_build_query($data), CURLOPT_HTTPHEADER => ['Host: stand.test', 'X-Requested-With: XMLHttpRequest', 'Accept: application/json', 'X-CSRF-Token: '.$token[1]], CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar])[1], true);
    preg_match('~"backend-add-product":"([^"]+)"~', $html, $cart);
    preg_match('~"backend-favorite-add-product":"([^"]+)"~', $html, $favorite);
    $answer = $post(stripslashes($cart[1]), ['product_id' => $ids[1], 'quantity' => 1]);
    same([true, 1.0], [$answer['success'], (float) $answer['data']['quantity']], json_encode($answer, JSON_UNESCAPED_UNICODE));
    ok(($refused = json_decode(http(stripslashes($favorite[1]), [CURLOPT_POSTFIELDS => 'product_id='.$ids[3], CURLOPT_HTTPHEADER => ['Host: stand.test', 'X-Requested-With: XMLHttpRequest'], CURLOPT_COOKIEFILE => $jar])[1], true)) && !$refused['success'] && !isset($refused['data']['total']), 'без подписи избранное не меняется');
    same(1, (int) $post(stripslashes($favorite[1]), ['product_id' => $ids[3]])['data']['total']);
    $own = http('/sxp-shop', [CURLOPT_COOKIEFILE => $jar])[1];
    ok(preg_match_all('~sx-favorite-button is-active[^>]*data-id="(\\d+)"~', $own, $marked) === 1 && (int) $marked[1][0] === $ids[3], 'своя отметка');
    ok(!str_contains(http('/sxp-shop')[1], 'is-active" type="button"'), 'другому гостю её не видно');
    // Цена изменена мимо сайта: другой процесс, общий файловый кеш — следующий показ уже новый.
    $db->createCommand()->update('{{%shop_product_price}}', ['price' => 7654], ['product_id' => $ids[2]])->execute();
    ok(str_contains($html = $plain(http('/sxp-shop')[1]), '7 654 ₽') && !str_contains($html, '2 000 ₽'), 'новая цена');
    // Просмотр шаблона через API: цена гостя, а не сотрудника с ключом, у которого своя скидка.
    $discount = $add('shop_discount', ['cms_site_id' => 6, 'name' => 'sxp', 'value_type' => 'P', 'value' => 50, 'currency_code' => 'RUB', 'is_active' => 1]);
    $add('shop_discount2auth_item', ['shop_discount_id' => $discount, 'auth_item_name' => 'root']);
    $buyers = fn () => (int) $db->createCommand('SELECT COUNT(*) FROM {{%shop_user}}')->queryScalar();
    $before = $buyers();
    $show = $api('cms_view_preview', ['code' => 'products-slider', 'with' => ['ids' => (string) $ids[3]]]);
    ok($show['status'] === 'ok' && str_contains($plain(is_array($show['html']) ? $show['html']['text'] ?? implode(' ', array_filter($show['html'], 'is_string')) : $show['html']), '3 000 ₽'), json_encode($show, JSON_UNESCAPED_UNICODE));
    same($before, $buyers(), 'просмотр не заводит сотруднику корзину');
    $state = $api('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state'];
    $back = $api('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true, 'change_set_state' => $state, 'confirm' => true]);
    ok($back['changed'] ?? false, 'возврат: '.json_encode($back, JSON_UNESCAPED_UNICODE));
    ok(str_contains($html = http('/sxp-shop')[1], '<h1>Скоро</h1>') && !str_contains($html, 'product-card'), 'прежняя страница');
});
test('product.rest.refusals', function () use ($api, $rest, $other) {
    $bad = $api('cms_view_validate', ['source' => 'product', 'parts' => ['item' => '<b>{{ item.sale_price }}</b>{{ item.price | minus: 5 }}']]);
    same([false, ['field.unknown', 'filter.type']], [$bad['valid'], array_column($bad['issues'], 'code')]);
    ok(str_contains($bad['issues'][0]['message'], 'item.price') && str_contains($bad['issues'][1]['message'], 'item.discount'), json_encode($bad, JSON_UNESCAPED_UNICODE));
});
$clean();
$db->createCommand()->update('{{%shop_site}}', array_diff_key($was, ['id' => 1]), ['id' => 6])->execute();
finish();
