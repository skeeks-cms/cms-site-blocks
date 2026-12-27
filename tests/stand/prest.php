<?php
/**
 * Страница записи настоящим путём: REST с ключом OAuth, страницы сайта и ссылка просмотра. Статья и дилер собраны только инструментами API.
 *   php prest.php           сценарий с возвратом, после него страницы прежние до байта
 *   php prest.php example   оставить примеры на стенде и напечатать адреса
 */
require __DIR__.'/http.php';
$example = ($argv[1] ?? '') === 'example';
$flush = fn () => exec('rm -rf /app/new/frontend/runtime/cache');
$hook(null);
$db->createCommand('UPDATE cms_content SET is_count_views=0')->execute();

// Данные: дилеры, города, регионы. Записи заводят отдельно от вида, поэтому они уже есть.
$prefix = $example ? 'primer' : 'sxp';
$clean = function () use ($db, $prefix) {
    $db->createCommand("DELETE FROM cms_content_element WHERE code LIKE '$prefix-%'")->execute();
    $db->createCommand("DELETE FROM cms_content_property WHERE cms_site_id=6 AND code IN ('{$prefix}_city','{$prefix}_region','{$prefix}_address','{$prefix}_phone')")->execute();
    $db->createCommand("DELETE FROM cms_content WHERE code LIKE '$prefix-%'")->execute();
    $db->createCommand("DELETE p FROM cms_site_view_place p LEFT JOIN cms_content c ON p.place = CONCAT('page.content.', c.id) WHERE p.cms_site_id=6 AND (p.place LIKE 'page.content.%')")->execute();
    $db->createCommand("DELETE FROM cms_site_view WHERE cms_site_id=6 AND code LIKE '$prefix-%'")->execute();
};
$clean();
$content = function (string $code, string $name) use ($db, $prefix): int {
    $db->createCommand()->insert('cms_content', ['code' => "$prefix-$code", 'name' => $name, 'is_active' => 1, 'is_have_page' => 1, 'view_file' => 'default'])->execute();

    return (int) $db->lastInsertID;
};
[$regions, $cities, $dealers] = [$content('regions', 'Регионы'), $content('cities', 'Города'), $content('dealers', 'Дилеры')];
$property = function (int $content, string $code, string $name, ?int $target = null) use ($db, $prefix): int {
    $db->createCommand()->insert('cms_content_property', ['name' => $name, 'code' => "{$prefix}_$code", 'property_type' => $target ? 'E' : 'S', 'is_multiple' => 0, 'cms_site_id' => 6,
        'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyType'.($target ? 'Element' : 'Text'), 'component_settings' => $target ? serialize(['content_id' => (string) $target]) : null])->execute();
    $id = (int) $db->lastInsertID;
    $db->createCommand()->insert('cms_content_property2content', ['cms_content_property_id' => $id, 'cms_content_id' => $content])->execute();

    return $id;
};
[$region, $city, $address, $phone] = [$property($cities, 'region', 'Регион', $regions), $property($dealers, 'city', 'Город', $cities), $property($dealers, 'address', 'Адрес'), $property($dealers, 'phone', 'Телефон')];
$tree = (int) $db->createCommand("SELECT id FROM cms_tree WHERE cms_site_id=6 AND level=1 AND active='Y' AND redirect_tree_id IS NULL ORDER BY id LIMIT 1")->queryScalar();
$record = function (int $content, string $code, string $name, array $props = [], array $more = []) use ($db, $prefix): int {
    $db->createCommand()->insert('cms_content_element', $more + ['content_id' => $content, 'cms_site_id' => 6, 'code' => "$prefix-$code", 'name' => $name, 'active' => 'Y', 'published_at' => time() - 1000, 'created_at' => time() - 1000, 'updated_at' => time() - 900, 'meta_title' => '', 'seo_h1' => '', 'description_short' => '', 'description_full' => ''])->execute();
    $id = (int) $db->lastInsertID;
    foreach ($props as $property => $value) {
        $db->createCommand()->insert('cms_content_element_property', ['element_id' => $id, 'property_id' => $property, 'value' => (string) $value, 'value_string' => (string) $value, 'value_enum' => (int) $value])->execute();
    }

    return $id;
};
$khimki = $record($cities, 'khimki', 'Химки', [$region => $record($regions, 'mo', 'Московская область')]);
$tver = $record($cities, 'tver', 'Тверь', [$region => $record($regions, 'to', 'Тверская область')]);
$shops = [];
foreach ([['Салон «Керамика на Мира»', $khimki, 'ул. Мира, 1', '+7 495 000-00-01'], ['Плитка и камень', $khimki, 'Ленинградское шоссе, 12', '+7 495 000-00-02'], ['Дом плитки', $khimki, 'ул. Победы, 7', ''], ['Верхневолжский салон', $tver, 'пр-т Чайковского, 3', '+7 4822 00-00-03']] as $i => [$name, $town, $street, $number]) {
    $shops[] = "/$prefix-dealer-$i-".$record($dealers, "dealer-$i", $name, array_filter([$city => $town, $address => $street, $phone => $number]), ['tree_id' => $tree, 'description_full' => '<p>Салон работает с 2012 года. Образцы можно взять домой на два дня.</p>']);
}
$post = (string) $db->createCommand("SELECT CONCAT('/', code, '-', id) FROM cms_content_element WHERE cms_site_id=6 AND content_id=1 AND active='Y' AND image_id IS NOT NULL ORDER BY LENGTH(description_full) DESC LIMIT 1 OFFSET 8")->queryScalar();
$work = (string) $db->createCommand("SELECT CONCAT('/', code, '-', id) FROM cms_content_element WHERE cms_site_id=6 AND content_id=8 AND active='Y' ORDER BY id LIMIT 1")->queryScalar();
$flush();

$base = '.rp{max-width:1080px;margin:0 auto;padding:32px 24px 64px;box-sizing:border-box;color:var(--site-color-text)}.rp h1{margin:12px 0 16px;font-size:clamp(28px,4vw,44px);line-height:1.15;font-family:var(--site-font-heading)}.rp h2{margin:40px 0 16px;font-size:26px}'
    .'.rp-crumbs ol{display:flex;flex-wrap:wrap;gap:4px 10px;margin:0;padding:0;list-style:none;font-size:14px}.rp-crumbs li+li:before{content:"/";margin-right:10px;opacity:.5}.rp-text{margin-top:28px;font-size:18px;line-height:1.65}.rp-text img{max-width:100%;height:auto}';
$views = [
    ['near', 'card', ['wrapper' => '<h2 class="rp-near">{% if count == 1 %}И ещё{% else %}Смотрите также{% endif %}</h2><div class="rp-cards">{{ items }}</div>', 'item' => '<a class="rp-card" href="{{ item.url }}">{% if item.image %}<img src="{{ item.image | thumb: 480, 280, "crop" }}" alt="{{ item.name }}" loading="lazy">{% endif %}<b>{{ item.name }}</b></a>',
        'css' => '.rp-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px}.rp-card{display:block;overflow:hidden;border:1px solid rgba(0,0,0,.12);border-radius:12px;color:inherit}.rp-card img{display:block;width:100%;height:150px;object-fit:cover}.rp-card b{display:block;padding:14px 16px}'], 'news'],
    ['city', 'card', ['wrapper' => '<h2>Другие дилеры города</h2><div class="rp-cards">{{ items }}</div>', 'item' => "<a class=\"rp-card\" href=\"{{ item.url }}\"><b>{{ item.name }}</b><span class=\"rp-street\">{{ item.props.{$prefix}_address }}</span></a>",
        'css' => '.rp-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px}.rp-card{display:block;border:1px solid rgba(0,0,0,.12);border-radius:12px;color:inherit}.rp-card b{display:block;padding:14px 16px 4px}.rp-street{display:block;padding:0 16px 14px;opacity:.7}'], "$prefix-dealers"],
    ['post', 'page', ['item' => '<article class="rp">
  {% part "breadcrumbs", class: "rp-crumbs" %}
  <h1>{{ item.name }}</h1>
  <p class="rp-about">{{ item.date | date: "%-d %B %Y" }}{% if item.section %} · {{ item.section.name }}{% endif %}</p>
  {% if item.image %}<img class="rp-cover" src="{{ item.image | thumb: 1080, 460, "crop" }}" alt="{{ item.name }}">{% endif %}
  <div class="rp-text">{% part "text" %}</div>
  {% if item.faq.size > 0 %}<h2>Вопросы и ответы</h2>{% for q in item.faq %}<details><summary>{{ q.question }}</summary>{{ q.answer | raw }}</details>{% endfor %}{% endif %}
  <sx-block type="content" content="news" exclude="current" has="image" sort="date" limit="3" view="'.$prefix.'-near"></sx-block>
</article>
{% part "schema", type: "article" %}', 'css' => $base.'.rp-about{opacity:.7}.rp-cover{display:block;width:100%;height:auto;border-radius:14px}.rp-text{max-width:760px}'], 'news'],
    ['dealer', 'page', ['item' => "<article class=\"rp\">
  {% part \"breadcrumbs\", class: \"rp-crumbs\" %}
  <h1>{{ item.name }}</h1>
  <dl class=\"rp-facts\">
    <div><dt>Город</dt><dd>{{ item.props.{$prefix}_city.name }}{% if item.props.{$prefix}_city.props.{$prefix}_region %}, {{ item.props.{$prefix}_city.props.{$prefix}_region.name }}{% endif %}</dd></div>
    <div><dt>Адрес</dt><dd>{{ item.props.{$prefix}_address }}</dd></div>
    {% if item.props.{$prefix}_phone %}<div><dt>Телефон</dt><dd><a href=\"tel:{{ item.props.{$prefix}_phone }}\">{{ item.props.{$prefix}_phone }}</a></dd></div>{% endif %}
  </dl>
  <div class=\"rp-text\">{% part \"text\" %}</div>
  <sx-block type=\"content\" content=\"$prefix-dealers\" filter-{$prefix}_city=\"same\" exclude=\"current\" limit=\"6\" view=\"$prefix-city\"></sx-block>
</article>", 'css' => $base.'.rp-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin:0}.rp-facts div{padding:18px 20px;border-radius:12px;background:var(--site-color-bg-alt)}.rp-facts dt{font-weight:400;font-size:14px;opacity:.7}.rp-facts dd{margin:4px 0 0;font-size:20px}'], "$prefix-dealers"],
];
$names = ['near' => 'Соседняя запись', 'city' => 'Дилер того же города', 'post' => 'Страница статьи', 'dealer' => 'Страница дилера'];
$build = function () use ($rest, $views, $names, $prefix): int {
    $set = $rest('cms_change_set_save', ['name' => 'Страницы записей '.bin2hex(random_bytes(3))])['change_set']['id'];
    foreach ($views as [$code, $purpose, $parts, $with]) {
        $saved = $rest('cms_view_draft_save', ['code' => "$prefix-$code", 'name' => $names[$code], 'purpose' => $purpose, 'source' => 'content', 'with' => ['content' => $with], 'parts' => $parts, 'change_set_id' => $set]);
        same([], $saved['issues'], $code);
    }
    $rest('cms_view_place_set', ['content' => 'news', 'view' => "$prefix-post", 'change_set_id' => $set]);
    $rest('cms_view_place_set', ['content' => "$prefix-dealers", 'view' => "$prefix-dealer", 'change_set_id' => $set]);

    return $set;
};
$state = fn (int $set) => $rest('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state'];
if ($example) {
    $set = $build();
    $check = $rest('cms_change_set_validate', ['change_set_id' => $set]);
    $check['valid'] or exit(json_encode($check, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $rest('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state($set)]);
    exec('rm -rf /app/*/frontend/runtime/cache');
    $port = (int) ($argv[2] ?? 8094);
    foreach (['статья' => $post, 'дилер' => $shops[0], 'дилер без телефона' => $shops[2], 'единственный дилер города' => $shops[3]] as $name => $path) {
        printf("%s\n  своя:     http://127.0.0.1:%d%s\n  штатная:  http://127.0.0.1:%d%s\n", $name, $port, $path, $port + 1, $path);
    }
    exit;
}
/** Без того, что у каждого ответа своё. */
$csrf = fn (string $html) => preg_match('~name="csrf-token" content="([^"]+)"~', $html, $m) ? str_replace([$m[1], htmlspecialchars($m[1])], 'CSRF', $html) : $html;
$set = 0;
$before = [];
test('prest.preview', function () use ($rest, $build, $local, $post, $shops, $work, $csrf, $flush, &$set, &$before) {
    foreach ([$post, $shops[0], $shops[3], $work] as $path) {
        http($path);
        $before[$path] = $csrf(http($path)[1]);
        ok(!str_contains($before[$path], 'class="rp"'), "$path: сначала штатная");
    }
    $set = $build();
    $check = $rest('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, []], [$check['valid'], $check['conflicts']], json_encode($check, JSON_UNESCAPED_UNICODE));
    ok($check['pages']['records'] >= 90 && count($check['pages']['contents']) === 2 && $check['pages']['standard']['checked'] === $check['pages']['standard']['total'], json_encode($check['pages'], JSON_UNESCAPED_UNICODE));
    printf("  записей: %d, из них останется штатная: %d\n", $check['pages']['records'], $check['pages']['standard']['records']);
    foreach ([$post => ['<h1>', 'rp-crumbs', 'ld+json', 'Смотрите также'], $shops[0] => ['Химки, Московская область', 'ул. Мира, 1', '+7 495 000-00-01', 'Другие дилеры города', 'Плитка и камень', 'Дом плитки'], $shops[3] => ['Тверь, Тверская область']] as $path => $texts) {
        $id = (int) substr($path, strrpos($path, '-') + 1);
        $link = $rest('cms_change_set_preview', ['change_set_id' => $set, 'object' => 'cms_content_element', 'id' => $id])['links'][0]['url'];
        [$status, $html, $headers] = http($local($link));
        same(200, $status, $path);
        foreach (['class="rp"', ...$texts] as $text) {
            ok(str_contains($html, $text), "$path: в просмотре нет «{$text}»");
        }
        ok(str_contains($html, '.rp{max-width') && !str_contains($html, '/uploads/site-blocks/'), 'стили черновика — в самой странице');
        ok(stripos($headers, 'no-store') !== false, 'не хранится');
        same($before[$path], $csrf(http($path)[1]), "$path: посетитель в это время видит прежнее");
    }
    ok(!str_contains(http($local($rest('cms_change_set_preview', ['change_set_id' => $set, 'object' => 'cms_content_element', 'id' => (int) substr($shops[3], strrpos($shops[3], '-') + 1)])['links'][0]['url']))[1], 'Другие дилеры города'), 'единственный в городе: блока нет вместе с заголовком');
    $links = $rest('cms_change_set_preview', ['change_set_id' => $set])['links'];
    ok(count($links) >= 3 && !array_filter($links, fn ($link) => http($local($link['url']))[0] !== 200), 'ссылки сами ведут на записи: '.count($links));
});
test('prest.publish', function () use ($rest, $state, $post, $shops, $work, $csrf, $before, &$set) {
    $rest('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state($set)]);
    foreach ([$post, $shops[0], $shops[3]] as $path) {
        [$status, $html] = http($path);
        same([200, true], [$status, str_contains($html, 'class="rp"')], $path);
        ok(preg_match('~/uploads/site-blocks/sxp-(post|dealer)-\d+-~', $html) === 1, "$path: стили");
    }
    $dealer = http($shops[0])[1];
    ok(str_contains($dealer, 'Плитка и камень') && str_contains($dealer, 'Дом плитки') && !str_contains($dealer, 'Верхневолжский'), 'только дилеры этого города');
    same($before[$work], $csrf(http($work)[1]), 'другой вид содержимого не изменился');
    $places = $rest('cms_view_place_list', [])['items'];
    same([['news', true], ['sxp-dealers', true]], array_values(array_map(fn ($row) => [$row['content'], $row['works']], array_filter($places, fn ($row) => $row['place'] === 'page'))));
});
test('prest.revert', function () use ($rest, $csrf, $before, &$set) {
    same(true, $rest('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true])['changed']);
    foreach ($before as $path => $html) {
        same(md5($html), md5($csrf(http($path)[1])), "$path: после возврата — прежняя до байта");
    }
});
$clean();
$flush();
finish();
