<?php
// Источник form: готовый HTML вместо записей. Сам источник и вид формы — в skeeks/cms-module-form2.
use skeeks\modules\cms\form2\blocks\FormSource;
use skeeks\modules\cms\form2\models\{Form2Form, Form2FormProperty};
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\cache\BlockCache;
require_once __DIR__.'/key.php';

$form = function (string $code, array $fields = ['phone' => 'Телефон'], array $row = []): Form2Form {
    $form = new Form2Form($row + ['name' => "Форма $code", 'code' => $code, 'cms_site_id' => Fixture::$site->id, 'is_add_legal_checkbox' => 1]);
    Fixture::saved($form);
    foreach ($fields as $field => $name) {
        Fixture::saved(new Form2FormProperty(['form_id' => $form->id, 'name' => $name, 'code' => $field, 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', 'property_type' => 'S', 'cms_site_id' => $form->cms_site_id]));
    }

    return $form;
};
$form('call', ['phone' => 'Телефон <script>hit()</script>'], ['emails' => 'secret@example.test', 'phones' => '+7 999 000-00-00', 'user_ids' => '777']);
$form('пустая форма', []);
$form('no-consent', ['phone' => 'Телефон'], ['is_add_legal_checkbox' => 0]);
$form('alien', ['phone' => 'Телефон'], ['cms_site_id' => Fixture::$other->id]);
$tag = fn (string $more = '', string $code = 'call') => "<sx-block type=\"form\" form=\"$code\"$more>ЗАПАСНОЙ</sx-block>";
/** Страница: HTML, итоги блоков, подключённые скрипты. */
$see = function (string $html, array $config = []): array {
    Yii::$app->view->js = Yii::$app->view->assetBundles = [];
    $page = Fixture::page($config);

    return [$page->prepare($html), array_map(fn ($result) => $result->status.':'.$result->code, $page->results()), count(Yii::$app->view->js, COUNT_RECURSIVE)];
};
$ids = fn (string $html) => preg_match_all('~\sid="([^"]+)"~', $html, $m) ? $m[1] : [];

test('form.show', function () use ($see, $tag, $ids) {
    [$html, $results] = $see('<main>'.$tag(' button="Жду звонка"').'</main>');
    same(['ok:'], $results);
    ok(str_starts_with($html, '<main><form data-sx-block="form:"') && str_ends_with($html, '</form></main>') && !str_contains($html, 'ЗАПАСНОЙ'), $html);
    ok(str_contains($html, 'data-form_code="call"') && str_contains($html, '>Жду звонка</button>') && str_contains($html, 'name="RelatedPropertiesModel[phone]"') && str_contains($html, 'data-form2-token="1"') && str_contains($html, 'data-form2-trap="1"'), $html);
    ok(str_contains($html, 'role="status"') && str_contains($html, 'role="alert"') && !str_contains($html, 'alert-success') && preg_match('~<input type="checkbox" required id="[\w-]+-rules"~', $html), 'сообщения и согласие');
    ok(str_contains($see($tag())[0], '>Отправить</button>'), 'подпись по умолчанию');
    // дважды и рядом с прежней вставкой: все id разные, подпись поля — у своей формы
    [$html] = $see($tag().$tag());
    same(count($all = $ids($html)), count(array_unique($all)), implode(' ', $all));
    preg_match_all('~<label[^>]* for="([^"]+)"~', $html, $m);
    same([], array_diff($m[1], $all), 'подпись без поля');
    same(4, count(array_unique($m[1])));
});

test('form.refusals', function () use ($see, $tag) {
    foreach ([[$tag('', 'nope'), 'form.unknown'], [$tag('', 'alien'), 'form.unknown'], [$tag('', 'пустая форма'), 'form.empty'], ['<sx-block type="form">ЗАПАСНОЙ</sx-block>', 'param.missing'], [$tag(' view="x"'), 'param.view'], [$tag(' min-items="2"'), 'param.unknown'],
        [$tag(' limit="2"'), 'param.unknown'], [$tag(' button=""'), 'param.value'], [$tag(' button="'.str_repeat('ы', 61).'"'), 'param.value'], [$tag(" button=\"a\nb\""), 'param.value']] as [$html, $code]) {
        [$out, $results, $scripts] = $see($html);
        same(['ЗАПАСНОЙ', ["error:$code"], 0], [$out, $results, $scripts], $html);
        $issues = Fixture::page()->checkText($html, 'text');
        same([$code], array_map(fn ($issue) => $issue->code, $issues), "проверка: $html");
    }
    same(['ok:'], $see($tag(' button="'.str_repeat('ы', 60).'"'))[1]);
    // Шаблон, место, параметр фрагмента: у готового HTML их нет.
    $store = Fixture::page()->views();
    ok(str_starts_with(refusal(fn () => $store->create('x-form', 'x', 'form')), 'source.html'), 'шаблон для form');
    same(['source.html'], array_map(fn ($issue) => $issue->code, Fixture::page()->checkFragment('f', ['item' => 'x'], ['a' => 'form'])));
    // Пакета форм нет — источника нет, остальные работают.
    same([['error:source.unknown'], 'ЗАПАСНОЙ'], [($r = $see($tag(), ['sources' => ['form' => null]]))[1], $r[0]]);
});

test('form.attack', function () use ($see, $tag) {
    [$html, $results] = $see($tag(' button="&lt;/button&gt;&lt;script&gt;hit()&lt;/script&gt;[sx]w=form[/sx]"'));
    same(['ok:'], $results);
    ok(!str_contains($html, '<script>hit()') && substr_count($html, '</button>') === 1 && str_contains($html, '&lt;script&gt;hit()') && !str_contains($html, '[sx]'), $html);
    same(1, substr_count($html, '<form'), 'подпись стала второй формой');
    [$html] = $see($tag(' button="[sx]w=form&amp;form_code=call[/sx]"'));
    ok(substr_count($html, '<form') === 1 && str_contains($html, '>&#91;sx]w=form&amp;form_code=call&#91;/sx]</button>'), $html);
    // Признаки ставит только платформа; код формы — значение, а не часть запроса.
    [$html] = $see('<p data-sx-block="form:"></p>'.$tag());
    same(1, substr_count($html, 'data-sx-block'));
    same(['error:form.unknown'], $see($tag('', "x' OR '1'='1"))[1]);
    // Настройки виджета, сохранённые в базе для всего сайта, блоку не указ: ни вид, ни кеш.
    $row = ['component' => skeeks\modules\cms\form2\cmsWidgets\form2\FormWidget::class, 'value' => json_encode(['is_cache' => 1, 'cache_duration' => 600, 'viewFile' => 'default', 'btnSubmit' => 'НЕЛЬЗЯ']), 'cms_site_id' => Fixture::$site->id, 'namespace' => 'FormWidget-block'];
    Yii::$app->db->createCommand()->insert('{{%cms_component_settings}}', $row)->execute();
    Yii::$app->cache->flush();
    [$first] = $see($tag(' button="Моя"'));
    [$second] = $see($tag(' button="Моя"'));
    Yii::$app->db->createCommand()->delete('{{%cms_component_settings}}', ['namespace' => 'FormWidget-block'])->execute();
    ok(str_contains($first, '>Моя</button>') && str_contains($first, 'class="sx-form2-block"'), $first);
    ok($first !== $second, 'форма взята из общего кеша');
});

test('form.period', function () use ($see, $tag) {
    same(['', ['off:']], array_slice($see($tag(' until="2020-01-01"')), 0, 2));
    same(['off:'], $see($tag(' from="2099-01-01"'))[1]);
    same(['ok:'], $see($tag(' from="2020-01-01" until="2099-01-01"'))[1]);
});

test('form.places', function () use ($tag) {
    $page = fn () => Fixture::page();
    $codes = fn (array $issues) => array_map(fn ($issue) => $issue->code.'/'.$issue->template, $issues);
    $form = $tag();
    same([], $codes($page()->checkParts('section', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => "<div>{{ items }}</div>$form"])), 'обёртка');
    same(['block.place/item'], $codes($page()->checkParts('section', ['item' => "<b>{{ item.name }}</b>$form"])), 'карточка');
    same(['block.place/item'], $codes($page()->checkParts('menu', ['item' => "{% for a in item.items %}$form{% endfor %}<b>{{ item.name }}</b>"])), 'цикл');
    same(['block.place/empty'], $codes($page()->checkParts('section', ['item' => '<b>{{ item.name }}</b>', 'empty' => $form])), 'пустой список');
    same(['fragment.block/f'], $codes($page()->checkFragment('f', ['item' => $form], [])), 'фрагмент');
    same(['html.nested/wrapper'], $codes($page()->checkParts('section', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => "<form><p>{{ items }}</p>$form</form>"])), 'форма в обёртке');
    same([], $codes($page()->checkParts('section', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => "<form></form>{{ items }}$form<form></form>"])), 'рядом с формой');
    same([], $codes($page()->checkPage(['item' => "<main>{{ item.name }}$form</main>"])));
    same(['html.nested/item'], $codes($page()->checkPage(['item' => "<main><form>{{ item.name }}$form</form></main>"])));
    foreach (['header', 'footer'] as $area) {
        same([], $codes($page()->checkArea($area, ['item' => "<$area>$form</$area>"])));
        same(['html.nested/item'], $codes($page()->checkArea($area, ['item' => "<$area><form>$form</form></$area>"])));
    }
    same(['form.unknown/item'], $codes($page()->checkPage(['item' => '<main>'.$tag('', 'nope').'</main>'])), 'нет формы');
    // В обёртке другого блока форма тоже считается.
    view('fm-wrap', 'section', ['item' => '<i>{{ item.name }}</i>', 'wrapper' => "<div>{{ items }}</div>$form"]);
    same(['html.nested/item'], $codes($page()->checkPage(['item' => '<main><form><sx-block type="section" view="fm-wrap"></sx-block></form></main>'])));
    same(['html.nested/item'], $codes($page()->checkPage(['item' => '<main><form><sx-block type="section" view="fm-wrap"></sx-block></form></main>'])));
    // Совет, а не отказ.
    same([['form.consent/text']], [$codes($page()->checkText($tag('', 'no-consent'), 'text'))]);
    same(['form.consent/wrapper'], $codes($page()->blockAdvice(['item' => 'x', 'wrapper' => $tag('', 'no-consent')])));
});

test('form.nested', function () use ($see, $tag) {
    foreach (['<form>'.$tag().'</form>', '<FORM action="/x"><p>'.$tag().'</p></form>', '<form><sx-block type="section" view="fm-wrap2"></sx-block></form>', '<form><i></i><sx-block type="menu" view="nope"></sx-block>'.$tag().'</form>'] as $html) {
        view('fm-wrap2', 'section', ['item' => '<i>{{ item.name }}</i>', 'wrapper' => '<div>{{ items }}</div>'.$tag()]);
        foreach ([1, 2] as $pass) { // второй раз внешний блок — из кеша
            [$out, $results] = $see($html);
            same(1, substr_count(strtolower($out), '<form'), $out);
            ok(in_array('error:html.nested', $results, true) && str_contains($out, 'ЗАПАСНОЙ'), json_encode($results));
        }
        same(['html.nested'], array_map(fn ($issue) => $issue->code, Fixture::page()->textErrors($html, 'text')), $html);
    }
    // Незакрытая форма одного текста соседнему не мешает: их разделяет страница.
    $page = Fixture::page();
    $page->prepare('<form>'.$tag());
    ok(!str_contains($page->prepare('<p></p>'.$tag()), 'ЗАПАСНОЙ'), 'другой текст страницы');
    foreach (['<form></form>'.$tag(), $tag().'<form></form>', '<sx-block type="section" view="fm-wrap2"></sx-block>'.$tag(), '<!-- <form> -->'.$tag(), '<textarea><form></textarea>'.$tag()] as $html) {
        ok(!in_array('error:html.nested', $see($html)[1], true), $html);
        same([], Fixture::page()->textErrors($html, 'text'));
    }
});

test('form.cache', function () use ($see, $tag) {
    view('fm-cache', 'section', ['item' => '<i>{{ item.name }}</i>', 'wrapper' => '<div>{{ items }}</div>'.$tag()]);
    $html = '<sx-block type="section" view="fm-cache"></sx-block>';
    [$first] = $see($html);
    $token = Yii::$app->request->csrfToken;
    Yii::$app->request->getCsrfToken(true); // другой посетитель
    $page = Fixture::page();
    $second = $page->prepare($html);
    $results = $page->results();
    same([true, false], [end($results)->cached, $results[0]->cached], 'список — из кеша, форма — нет');
    preg_match_all('~name="_csrf" value="([^"]+)"~', $first.$second, $m);
    same(2, count(array_unique($m[1])), 'ключ у каждого свой');
    // Ни ключа, ни самой формы в кеше нет.
    $stored = serialize((function () { return $this->_cache; })->call(Yii::$app->cache));
    ok(str_contains($stored, 'fm-cache') && !str_contains($stored, 'sx-form2-block') && !str_contains($stored, $m[1][0]) && !str_contains($stored, $m[1][1]) && !str_contains($stored, 'data-form2-token'), 'форма в общем кеше');
    // Ошибка тоже не запоминается: форму завели — она видна сразу.
    same(['error:form.unknown'], $see($tag('', 'later'))[1]);
    Fixture::saved($later = new Form2Form(['name' => 'Позже', 'code' => 'later', 'cms_site_id' => Fixture::$site->id]));
    Fixture::saved(new Form2FormProperty(['form_id' => $later->id, 'name' => 'Поле', 'code' => 'phone', 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', 'property_type' => 'S', 'cms_site_id' => Fixture::$site->id]));
    same(['ok:'], $see($tag('', 'later'))[1]);
});

test('form.preview', function () use ($see, $tag) {
    $off = function (string $html): void {
        ok(preg_match('~<button disabled aria-describedby="([\w-]+)"[^>]*>[^<]*</button><p id="\1" class="sx-form2-off">Это просмотр черновика~u', $html) === 1 && !str_contains($html, 'form2/backend/submit') && str_contains($html, 'onsubmit="return false"'), $html);
    };
    [$html, , $scripts] = $see($tag(), ['isolated' => true]);
    $off($html);
    same(0, substr_count(json_encode(Yii::$app->view->js), 'Form2Protection'), 'защита и отправка не подключены');
    ok(!isset(Yii::$app->params['siteBlocks']['preview']), 'обычная страница после просмотра');
    ok(str_contains($see($tag())[0], 'form2/backend/submit'), 'на сайте форма рабочая');
    // Любой вид формы, в том числе прежняя вставка и окно заявки: причина — в параметре приложения.
    Yii::$app->params['siteBlocks']['preview'] = 'Это просмотр черновика <b>';
    foreach (['default', 'with-messages', 'fancybox', 'block'] as $view) {
        $html = skeeks\modules\cms\form2\cmsWidgets\form2\FormWidget::widget(['form_code' => 'call', 'viewFile' => $view]);
        $off($html);
        ok(str_contains($html, 'черновика &lt;b&gt;'), $view);
    }
    unset(Yii::$app->params['siteBlocks']['preview']);
});

test('form.api', function () use ($tag) {
    person();
    $data = call('cms_view_source_get', ['source' => 'form']);
    same([['code' => 'call', 'name' => 'Форма call'], ['code' => 'пустая форма', 'name' => 'Форма пустая форма'], ['code' => 'no-consent', 'name' => 'Форма no-consent']], array_slice($data['forms'], 0, 3));
    same([['form', 'button'], [], 60], [array_keys($data['params']), $data['fields'], mb_strlen(str_repeat('ы', 60))]);
    ok(!isset($data['functions'], $data['tags']) && !preg_match('~secret@|999 000|777|alien~u', json_encode($data, JSON_UNESCAPED_UNICODE)), 'получатели и чужие формы');
    ok(in_array('form', array_column(call('cms_view_source_list')['items'], 'source'), true), 'источник в списке');
    denied('готовый HTML', fn () => call('cms_view_draft_save', ['code' => 'x-form', 'source' => 'form', 'parts' => ['item' => 'x']]));
    $answer = call('cms_view_validate', ['source' => 'section', 'parts' => ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '{{ items }}'.$tag('', 'no-consent')]]);
    same([true, ['form.consent']], [$answer['valid'], array_column($answer['advice'], 'code')]);
    view('fm-api', 'section', ['item' => '<i>{{ item.name }}</i>', 'wrapper' => '<div>{{ items }}</div>'.$tag()]);
    $html = call('cms_view_preview', ['code' => 'fm-api'])['html']['text'];
    ok(str_contains($html, 'sx-form2-off') && !str_contains($html, 'form2/backend/submit'), 'просмотр шаблона через API');
});

test('form.set', function () use ($tag) {
    person();
    $tree = Fixture::$trees[Fixture::$site->id.'/uslugi'];
    $set = call('cms_change_set_save', ['name' => 'Форма'])['change_set']['id'];
    $save = fn (string $html) => call('cms_tree_update', ['change_set_id' => $set, 'id' => $tree->id, 'description_full' => $html]);
    $save('<form>'.$tag().'</form>');
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    ok($check['valid'] === false && str_contains(json_encode($check['errors'], JSON_UNESCAPED_UNICODE), 'Форма внутри другой') && $check['warnings'] === [], json_encode($check, JSON_UNESCAPED_UNICODE));
    $state = call('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state'];
    denied('не опубликован', fn () => call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state]));
    ok(!str_contains((string) stored('cms_tree', (int) $tree->id, 'description_full'), '<form>'), 'сайт прежний');
    // Секция с такой ошибкой не сохраняется вовсе.
    denied('Форма внутри другой', fn () => call('cms_section_save', ['tree_id' => $tree->id, 'code' => 'zayavka', 'name' => 'Заявка', 'html' => '<section><form>'.$tag().'</form></section>', 'change_set_id' => $set]));
    same(true, (bool) call('cms_section_save', ['tree_id' => $tree->id, 'code' => 'zayavka', 'name' => 'Заявка', 'html' => '<section>'.$tag('', 'no-consent').'</section>', 'change_set_id' => $set]));
});

test('form.whole', function () use ($tag, $form) {
    // Страница записи и шапка: форма внутри, сбой источника следов не оставляет.
    view('fm-plain', 'section', '<i>{{ item.name }}</i>');
    $store = Fixture::page()->views();
    $header = $store->create('fm-head', 'fm-head', '', 'header');
    $store->publish($header, $store->addVersion($header, ['item' => '<header><b>Шапка</b>'.$tag(' button="Из шапки"').'</header>']));
    $store->setAreaPlace($header);
    visit('uslugi');
    $html = Fixture::page()->area('header');
    ok(str_contains((string) $html, 'Из шапки') && str_contains($html, '<form data-sx-block="form:"'), (string) $html);
    visit();
    $broken = new class implements skeeks\siteblocks\source\HtmlSourceInterface {
        public function title(): string { return 'x'; }
        public function params(): array { return []; }
        public function html(array $params, SourceContext $context): string { Yii::$app->view->registerJs('leak()'); throw new RuntimeException('секрет /var/www'); }
        public function check(array $params, SourceContext $context): array { return []; }
        public function sample(): string { return '<div></div>'; }
        public function offers(SourceContext $context): array { return []; }
    };
    Yii::$app->view->js = [];
    $page = Fixture::page(['sources' => ['broken' => get_class($broken)]]);
    same('ЗАПАСНОЙ', $page->prepare('<sx-block type="broken">ЗАПАСНОЙ</sx-block>'));
    same(['internal', []], [$page->results()[0]->code, Yii::$app->view->js]);
});

test('form.file', function () {
    $folder = sys_get_temp_dir().'/sx-file-'.getmypid();
    @mkdir($folder);
    file_put_contents($path = "$folder/мой план.txt", 'plan');
    $problem = function (array $rule, mixed $value) : ?string {
        $model = new yii\base\DynamicModel(['file' => $value]);
        (new skeeks\cms\validators\FileValidator($rule + ['attributes' => ['file'], 'skipOnEmpty' => false]))->validateAttributes($model);

        return $model->getFirstError('file');
    };
    try {
        foreach ([['minSize' => 100], ['maxSize' => 1], ['extensions' => ['png']], ['mimeTypes' => ['image/png']]] as $rule) {
            foreach ([[$rule, $path], [$rule + ['maxFiles' => 3], [$path]]] as [$all, $value]) {
                $text = (string) $problem($all, $value);
                ok(!isset($rule['minSize']) && !isset($rule['maxSize']) || str_contains($text, '«мой план.txt»'), $text);
                ok($text !== '' && !str_contains($text, $folder), json_encode($rule).": $text");
            }
        }
        $text = (string) $problem(['maxFiles' => 2], [$path, $path, $path]);
        ok($text !== '' && !str_contains($text, $folder), $text);
        // Подходящий файл проходит, как и прежде: содержимое и расширение читаются у самого файла.
        same([null, null], [$problem(['extensions' => ['txt'], 'maxSize' => 100, 'minSize' => 1], $path), $problem(['maxFiles' => 2, 'extensions' => ['txt']], [$path])]);
    } finally {
        unlink($path);
        rmdir($folder);
    }
});
test('favicon.action', function () {
    $folder = sys_get_temp_dir().'/sx-web-'.getmypid();
    @mkdir($folder);
    $web = Yii::getAlias('@webroot');
    Yii::setAlias('@webroot', $folder);
    $root = Yii::$app->storage->getCluster('local')->rootBasePath;
    @mkdir("$root/stand", 0777, true);
    $name = 'stand/f'.getmypid().'.ico'; // PNG под чужим расширением: вид говорит сам файл
    $image = imagecreatetruecolor(8, 8);
    imagepng($image, "$root/$name");
    $data = file_get_contents("$root/$name");
    $db = Yii::$app->db;
    $db->createCommand()->insert('{{%cms_storage_file}}', ['cms_site_id' => Fixture::$site->id, 'cluster_id' => 'local', 'cluster_file' => $name, 'extension' => 'ico', 'mime_type' => 'image/x-icon', 'size' => strlen($data), 'original_name' => 'f.ico'])->execute();
    $file = (int) $db->lastInsertID;
    $ask = function (?int $id, array $headers = [], string $extension = 'ico') use ($db): array {
        $db->createCommand()->update('{{%cms_site}}', ['favicon_storage_file_id' => $id], ['id' => Fixture::$site->id])->execute();
        Fixture::enter(CmsSiteOf::again());
        Yii::$app->set('response', new yii\web\Response);
        $_GET['extension'] = $extension;
        Yii::$app->request->setQueryParams(['extension' => $extension]);
        Yii::$app->request->headers->remove('If-None-Match');
        foreach ($headers as $key => $value) { Yii::$app->request->headers->set($key, $value); }
        $controller = new skeeks\cms\controllers\FaviconController('favicon', Yii::$app->getModule('cms'));
        $controller->runAction('on-request', ['extension' => $extension]);
        $response = Yii::$app->response;

        return [$response->statusCode, $response->data, $response->headers];
    };
    try {
        [$status, $body, $headers] = $ask($file);
        same([200, true, 'image/png', 'nosniff'], [$status, $body === $data, $headers->get('Content-Type'), $headers->get('X-Content-Type-Options')]);
        same(304, $ask($file, ['If-None-Match' => $headers->get('ETag')])[0]);
        same(200, $ask(null, ['If-None-Match' => $headers->get('ETag')])[0], 'значок убрали — метка другая');
        same('image/x-icon', Yii::$app->response->headers->get('Content-Type'));
        unlink("$root/$name");
        [$status, , $headers] = $ask($file);
        same([302, true], [$status, str_ends_with((string) $headers->get('Location'), $name)], 'файла на диске нет');
        // Подсказка — только пока файл лежит в папке сайта.
        $user = person();
        $key = new TestKey(['cms.site.read']);
        ok(!isset(call('cms_site_info_get', [], $key)['favicon_note']) && !str_contains(Fixture::$site->attributeHints()['favicon_storage_file_id'], 'папке сайта'), 'подсказка без файла');
        file_put_contents("$folder/favicon.ico", 'x');
        ok(str_contains(call('cms_site_info_get', [], $key)['favicon_note'] ?? '', 'важнее загруженного') && str_contains(Fixture::$site->attributeHints()['favicon_storage_file_id'], 'важнее загруженного'), 'подсказки нет');
    } finally {
        Yii::setAlias('@webroot', $web);
        @unlink("$folder/favicon.ico");
        @rmdir($folder);
    }
});
/** Сайт, прочитанный заново. */
final class CmsSiteOf
{
    public static function again(): skeeks\cms\models\CmsSite { return Fixture::$site = skeeks\cms\models\CmsSite::findOne(Fixture::$site->id); }
}
