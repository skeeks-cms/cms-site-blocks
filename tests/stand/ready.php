<?php
// Образцы с готовым поведением: окно с формой, большое меню, «открыто сейчас». Помощник берёт их из ответа API и публикует без правок. И что набор изменений говорит о том, чего не вернёт.
// Само поведение — в настоящем Chrome: browser-ready.py.
use skeeks\modules\cms\form2\models\{Form2Form, Form2FormProperty};
use skeeks\siteblocks\mcp\Examples;
require_once __DIR__.'/key.php';

$db = Yii::$app->db;
$site = (int) Fixture::$site->id;
$script = new TestKey([...SCOPES, 'cms.view.script']);
$form = function (string $code): void {
    $form = new Form2Form(['name' => "Форма $code", 'code' => $code, 'cms_site_id' => Fixture::$site->id, 'is_add_legal_checkbox' => 1]);
    Fixture::saved($form);
    foreach (['phone' => 'textInput', 'source' => 'hiddenInput'] as $field => $element) {
        Fixture::saved(new Form2FormProperty(['form_id' => $form->id, 'name' => $field, 'code' => $field, 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', 'component_settings' => ['fieldElement' => $element], 'property_type' => 'S', 'cms_site_id' => $form->cms_site_id]));
    }
};
$shop = Fixture::tree(Fixture::$site, Fixture::$trees["$site/"], 'ready-catalog', 'Каталог');
foreach (['Столы', 'Стулья'] as $i => $name) {
    $tree = Fixture::tree(Fixture::$site, $shop, "ready-$i", $name, ['priority' => $i]);
    for ($n = 0; $n < 8 * (1 - $i); $n++) {
        Fixture::tree(Fixture::$site, $tree, "ready-$i-$n", "Вложенный $n", ['priority' => $n]);
    }
}
$file = (int) $db->createCommand("SELECT id FROM {{%cms_storage_file}} WHERE mime_type LIKE 'image/%' AND image_width>0 LIMIT 1")->queryScalar();
$file and $db->createCommand()->update('{{%cms_tree}}', ['image_id' => $file], ['id' => $db->createCommand("SELECT id FROM {{%cms_tree}} WHERE cms_site_id=$site AND code='ready-0'")->queryScalar()])->execute();
const READY = ['form-window' => 'contacts', 'big-menu' => 'section', 'open-now' => 'contacts'];
/** Образец из ответа API — на сайт, ничего в нём не меняя. */
$put = function (string $code, TestKey $key): string {
    $example = call('cms_view_source_get', ['source' => READY[$code], 'example' => $code], $key)['example'];
    same([], $example['fragments'] + $example['also'], 'лишнего в ответе нет');
    $known = Fixture::page()->views()->find($code) ? ['version' => call('cms_view_get', ['code' => $code])['version']] : [];
    $saved = call('cms_view_draft_save', ['code' => $code, 'source' => READY[$code], 'parts' => $example['parts']] + $known, $key);
    ok($saved['valid'] && !isset($saved['advice']), "$code: ".json_encode($saved, 256));
    call('cms_view_publish', ['code' => $code, 'version' => $saved['version'], 'current_version' => $saved['published_version']], $key);

    return json_encode($example['parts'], 320);
};
/** @return array{0: string, 1: string} HTML блока и его итог */
$show = function (string $tag): array {
    Yii::$app->cache->flush();
    $page = Fixture::page();
    $html = $page->prepare($tag);

    return [$html, implode(',', array_map(fn ($result) => $result->status.':'.$result->code.$result->message, $page->results()))];
};

test('ready.named', function () use ($script, $form) {
    person();
    $list = call('cms_view_source_list')['ready'];
    same([], array_diff_key(READY, $list));
    same(READY, array_map(fn ($one) => $one['source'], array_replace(READY, array_intersect_key($list, READY))), 'у какого источника искать');
    same(['brand-page' => 'brand', 'collection-page' => 'collection'], array_map(fn ($one) => $one['source'], array_diff_key($list, READY)), 'готовые страницы названы там же');
    foreach (array_intersect_key($list, READY) as $one) { ok(str_contains($one['title'], 'права cms.view.script') || str_contains($one['title'], 'право cms.view.script'), 'о праве на скрипт сказано до сохранения: '.$one['title']); }
    // Спрашивают о форме и меню — образец назван и там.
    same(['form-window'], array_keys(call('cms_view_source_get', ['source' => 'form'])['examples_near']));
    same(['big-menu'], array_keys(call('cms_view_source_get', ['source' => 'menu'])['examples_near']));
    ok(!isset(call('cms_view_source_get', ['source' => 'contacts'])['examples_near']) && isset(call('cms_view_source_get', ['source' => 'contacts'])['examples']['open-now']), 'у своего источника — в examples');
    // Формы нет — об этом сказано; чужая и своя другая: в образец вписана та, что на сайте есть.
    $answer = call('cms_view_source_get', ['source' => 'contacts', 'example' => 'form-window']);
    ok(str_contains($answer['message'], 'сначала создайте') && str_contains($answer['example']['parts']['wrapper'], 'form="callback"'), $answer['message']);
    ok(!isset($answer['example']['parts']['js']) && str_contains($answer['message'], 'работает без них'), 'ключ без права');
    $form('zvonok');
    $answer = call('cms_view_source_get', ['source' => 'contacts', 'example' => 'form-window'], $script);
    ok(str_contains($answer['example']['parts']['wrapper'], 'form="zvonok"') && str_contains($answer['message'], '«zvonok»') && str_contains($answer['message'], 'form2_form_property_create'), $answer['message']);
    ok(isset($answer['example']['parts']['js']), 'ключ с правом');
    $form('callback');
    $answer = call('cms_view_source_get', ['source' => 'contacts', 'example' => 'form-window'], $script);
    ok(str_contains($answer['example']['parts']['wrapper'], 'form="callback"') && str_contains($answer['message'], 'другие: zvonok'), $answer['message']);
    foreach (READY as $code => $source) { ok(str_contains(call('cms_view_source_get', ['source' => $source, 'example' => $code])['message'], "view=\"$code\""), "$code: как поставить"); }
    // Без модуля форм окна с формой нет, остальные есть.
    $sources = Yii::$app->params['siteBlocks']['sources'];
    Yii::$app->params['siteBlocks']['sources'] = array_diff_key($sources, ['form' => 1]);
    try {
        ok(!isset(Examples::of('contacts')['form-window']) && isset(Examples::of('contacts')['open-now']) && !Examples::ready('form'), 'образец без своего источника');
    } finally {
        Yii::$app->params['siteBlocks']['sources'] = $sources;
    }
});
test('ready.published', function () use ($script, $put, $show, $form, $db, $site) {
    person();
    Form2Form::findOne(['code' => 'callback', 'cms_site_id' => $site]) or $form('callback');
    foreach ([keyOf(), $script] as $key) {
        foreach (READY as $code => $source) { $put($code, $key); }
        [$html, $result] = $show('<sx-block type="contacts" view="form-window"></sx-block>');
        ok(str_starts_with($result, 'ok:') && !str_contains($result, 'error'), $result);
        ok(str_contains($html, 'id="zayavka"') && str_contains($html, 'name="RelatedPropertiesModel[source]"') && str_contains($html, 'href="tel:') && str_contains($html, '>Перезвоните мне</button>'), $html);
        [$html, $result] = $show('<sx-block type="section" parent="ready-catalog" limit="24" view="big-menu"></sx-block>');
        same('ok:', $result);
        ok(substr_count($html, 'big-menu__group') === 2 && substr_count($html, 'Вложенный') === 6 && substr_count($html, '<ul') === 1, $html);
        $file = $db->createCommand("SELECT image_id FROM {{%cms_tree}} WHERE cms_site_id=$site AND code='ready-0'")->queryScalar();
        same($file ? 1 : 0, substr_count($html, '<img'), 'картинка раздела');
        [$html, $result] = $show('<sx-block type="contacts" view="open-now"></sx-block>');
        same('ok:', $result);
        ok(str_contains($html, 'data-days="Пн–Пт" data-from="09:00" data-to="18:30"') && str_contains($html, 'Пн–Пт 09:00–18:30') && str_contains($html, 'data-zone="'.skeeks\siteblocks\SiteTime::zone()->getName().'"'), $html);
    }
    // Своё место окна — подвал.
    same([], array_map('strval', Fixture::page()->checkArea('footer', ['item' => '<footer><sx-block type="contacts" view="form-window"></sx-block></footer>'])));
    same([], array_map('strval', Fixture::page()->checkArea('header', ['item' => '<header><sx-block type="section" parent="ready-catalog" view="big-menu"></sx-block><sx-block type="contacts" view="open-now"></sx-block></header>'])));
});
test('ready.zone', function () {
    person();
    $was = Yii::$app->formatter->timeZone;
    try {
        Yii::$app->formatter->timeZone = 'Asia/Vladivostok';
        $parts = call('cms_view_source_get', ['source' => 'contacts', 'example' => 'open-now'])['example']['parts'];
        ok(str_contains($parts['item'], 'data-zone="Asia/Vladivostok"') && !str_contains($parts['item'], 'Moscow'), $parts['item']);
    } finally {
        Yii::$app->formatter->timeZone = $was;
    }
});
test('ready.outside', function () {
    person();
    $set = newSet();
    call('cms_tree_update', ['change_set_id' => $set, 'id' => Fixture::$trees[Fixture::$site->id.'/']->id, 'description_full' => '<p>Черновик</p>']);
    foreach (['cms_change_set_validate', 'cms_change_set_preview'] as $tool) {
        $answer = call($tool, ['change_set_id' => $set]);
        ok(str_contains($answer['not_in_set'] ?? '', 'брендов и коллекций') && str_contains($answer['not_in_set'], 'возврат набора их не вернёт'), json_encode($answer, 256));
        same(1, substr_count(json_encode($answer, 256), 'не вернёт'), 'один раз');
        ok(mb_strlen($answer['not_in_set']) < 290 && str_contains($answer['not_in_set'], 'новые разделы') && str_contains($answer['not_in_set'], 'Контакты'), 'коротко, и названо всё');
    }
    // Магазина нет — о брендах ни слова.
    $sources = Yii::$app->params['siteBlocks']['sources'];
    Yii::$app->params['siteBlocks']['sources'] = array_diff_key($sources, ['brand' => 1]);
    try {
        $said = call('cms_change_set_validate', ['change_set_id' => $set])['not_in_set'];
        ok(!str_contains($said, 'бренд') && str_contains($said, 'не вернёт'), $said);
    } finally {
        Yii::$app->params['siteBlocks']['sources'] = $sources;
    }
    call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)]);
    ok(!isset(call('cms_change_set_validate', ['change_set_id' => $set])['not_in_set']), 'набор уже на сайте: решать нечего');
});
test('ready.guide', function () {
    person();
    $list = call('cms_view_source_list');
    ok(str_contains($list['guide'] ?? '', 'source=guide'), 'о порядке работы сказано там, с чего начинают');
    $text = call('cms_view_source_get', ['source' => 'guide'])['text'];
    // Порядок называет только то, что есть: инструменты, их параметры, образцы.
    $tools = [];
    foreach (Yii::$app->cmsMcp->getTools() as $tool) { $tools[$tool->getName()] = $tool->getInputSchema(); }
    preg_match_all('~`((?:cms|shop|form2)_[a-z0-9_]+)`~', $text, $named);
    preg_match_all('~^((?:cms|shop|form2)_\w+) (\{.*\})$~m', $text, $calls, PREG_SET_ORDER);
    $fields = ['shop_has_collections', 'shop_show_collections'];
    same([], array_values(array_diff(array_unique([...$named[1], ...array_column($calls, 1)]), array_keys($tools), $fields)), 'названных инструментов нет');
    ok(count($calls) >= 12, 'вызовов '.count($calls));
    foreach ($calls as [, $name, $json]) {
        $arguments = json_decode($json, true);
        ok(is_array($arguments), "$name: не JSON: $json");
        $schema = json_decode(json_encode($tools[$name]), true);
        same([], array_values(array_diff(array_keys($arguments), array_keys($schema['properties']))), "$name: таких параметров нет");
        same([], array_values(array_diff($schema['required'] ?? [], array_keys($arguments))), "$name: не хватает обязательных");
    }
    // Главное, на чём теряли время.
    foreach (['add_view', '"publish": false', '"publish": true', '"revert": true', '"dry_run": true', 'font_css', 'shown_on_site'] as $must) { ok(str_contains($text, $must), "нет: $must"); }
    // Без магазина его порядка нет: ни в списке, ни по коду.
    $sources = Yii::$app->params['siteBlocks']['sources'];
    Yii::$app->params['siteBlocks']['sources'] = array_diff_key($sources, ['product' => 1]);
    try {
        ok(!isset(call('cms_view_source_list')['guide']), 'предложен без магазина');
        denied('guide', fn () => call('cms_view_source_get', ['source' => 'guide']));
    } finally {
        Yii::$app->params['siteBlocks']['sources'] = $sources;
    }
});
