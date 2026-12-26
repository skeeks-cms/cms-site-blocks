<?php
// Атаки раздела 13: посетитель, запись и чужой сайт не управляют блоками и не выходят из своего места.
use skeeks\siteblocks\html\{AuthorHtml, HtmlLexer};

view('line', 'content', '<i>{{ item.name }}</i>');
view('card', 'content', ['wrapper' => '<div class="cards">{{ items }}</div>', 'item' => '<article title="{{ item.name }}"><a href="{{ item.url }}">{{ item.name }}</a>{{ item.intro | raw }}<p>{{ item.intro | strip_html }}</p>{{ item.props.city }}{{ item.props.body | raw }}<img src="{{ item.image | thumb: 60, 60 }}" alt="{{ item.image.alt }}"></article>']);
view('phones', 'contacts', '<b>{% for x in item.phones %}<a href="{{ x.url }}">{{ x.value }} {{ x.name }}</a>{% endfor %}{% for x in item.socials %}<a href="{{ x.url }}">{{ x.name }}</a>{% endfor %}</b>');
const PHONES = '<sx-block type="contacts" view="phones"></sx-block>';

/** Теги и атрибуты вывода: одинаковы, что бы ни лежало в данных. */
function skeleton(string $html): array
{
    $result = [];
    foreach (HtmlLexer::tokens($html) as $token) {
        if ($token['type'] === 'open' || $token['type'] === 'close') {
            $result[] = $token['type'].' '.$token['name'].' '.implode(',', array_column($token['attributes'], 'name'));
        } elseif ($token['type'] === 'other') {
            $result[] = 'other';
        }
    }

    return $result;
}

test('attack.name', function () {
    // блок и HTML в названии, поле и адресе записи
    $clean = skeleton(Fixture::page()->prepare(block(news('view="card" ids="'.Fixture::element('clean', ['name' => 'Чисто', 'image_id' => Fixture::$image], ['city' => 'x']).'"'))));
    foreach ([PHONES, '"><script>alert(1)</script>', '\' onmouseover=\'alert(1)', '</article></div>', '<!--', '{{ item.id }}{% for x in (1..999999) %}', '[sx]w=form&form_id=1[/sx]', "\u{2028}<sx-block"] as $evil) {
        $id = Fixture::element('evil', ['name' => $evil, 'image_id' => Fixture::$image], ['city' => $evil]);
        $page = Fixture::page();
        $html = $page->prepare(block(news("view=\"card\" ids=\"$id\"")));
        same($clean, skeleton($html), $evil);
        same(1, count($page->results()), "блок из данных не выполняется: $evil");
        ok(!str_contains($html, '111-22-33'), $evil);
    }
});
test('attack.html-field', function () {
    // HTML-поле записи: блок не выполняется, разметка вокруг цела
    foreach ([PHONES.'<p>текст', '<p title="не закрыт', '<div><div><div>', '</article></div></div>', '<script>alert(1)</script>', '<!-- не закрыт', '<textarea>', '<style>', '<b data-sx-item="tree:1" data-sx-block="content:x" data-sx-list>1</b>', '<svg/onload=alert(1)>'] as $evil) {
        $id = Fixture::element('evil', ['name' => 'x', 'description_short' => $evil, 'image_id' => Fixture::$image], ['body' => $evil]);
        $page = Fixture::page();
        $html = $page->prepare(block(news("view=\"card\" ids=\"$id\"")).'<main id="after">дальше</main>');
        same(1, count($page->results()), $evil);
        ok(!preg_match('~<(script|style|textarea|svg)|111-22-33|<!--~', $html), "$evil => $html");
        same([1, 1, 1], [substr_count($html, 'data-sx-item'), substr_count($html, 'data-sx-block'), substr_count($html, 'data-sx-list')], "признаки ставит только платформа: $evil");
        // страница после блока на своём месте: main не внутри чего-либо
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><body>'.$html);
        $main = (new DOMXPath($dom))->query('//main')->item(0);
        ok($main && $main->parentNode->nodeName === 'body' && $main->textContent === 'дальше', "$evil => $html");
    }
});
test('attack.contacts', function () {
    $db = Yii::$app->db;
    $db->createCommand()->insert('{{%cms_site_phone}}', ['cms_site_id' => Fixture::$site->id, 'value' => '"><script>1</script>'.random_int(1, 1 << 30), 'name' => PHONES])->execute();
    $phone = (int) $db->lastInsertID;
    $db->createCommand()->insert('{{%cms_site_social}}', ['cms_site_id' => Fixture::$site->id, 'social_type' => 'other', 'url' => 'javascript:alert(1)', 'name' => 'x'])->execute();
    $social = (int) $db->lastInsertID;
    Yii::$app->cache->flush();
    $page = Fixture::page();
    $html = $page->prepare(PHONES);
    same(1, count($page->results()));
    ok(!preg_match('~<script|href="javascript|<sx-~', $html) && str_contains($html, 'href="#"'), $html);
    $db->createCommand()->delete('{{%cms_site_phone}}', ['id' => $phone])->execute();
    $db->createCommand()->delete('{{%cms_site_social}}', ['id' => $social])->execute();
    Yii::$app->cache->flush();
});
test('attack.foreign', function () {
    // чужой сайт: его записи, разделы и контакты не видны, что ни пиши в параметрах
    foreach ([news('view="card" ids="'.Fixture::$ids['foreign'].'"'), 'type="section" view="secs" ids="'.Fixture::$trees[Fixture::$other->id.'/blog']->id.'"'] as $attributes) {
        view('secs', 'section', '{{ item.name }}');
        same('', show(block($attributes)));
    }
    ok(!str_contains(Fixture::page()->prepare(PHONES), 'НЕЛЬЗЯ'), 'контакты чужого сайта');
    // шаблон чужого сайта
    Fixture::enter(Fixture::$other);
    $theirs = reason(block(news('view="card"')));
    Fixture::enter(Fixture::$site);
    same('error:view.unknown', $theirs);
});
test('attack.hidden', function () {
    $html = Fixture::page()->prepare(block(news('view="line" limit="60"')).block('type="section" view="secs" subsections="yes"'));
    ok(!preg_match('~НЕЛЬЗЯ|Скрытый|Под скрытым~u', $html), $html);
});
test('attack.fields', function () {
    // поле, которого источник не описал, до шаблона не доходит, даже если проверку обошли
    foreach (['item.created_by', 'item.cms_site_id', 'item.external_id', 'item.image.file_id', 'item.props.client', 'site', 'item.model', 'self.item'] as $path) {
        ok(Fixture::page()->checkParts('content', ['item' => "{{ $path }}"]) !== [], $path);
    }
});
test('attack.thumb', function () {
    // подставить номер файла нельзя: функция принимает только картинку из данных
    foreach (['item.id', '1', 'item.image.src', 'item'] as $value) {
        $issues = Fixture::page()->checkParts('content', ['item' => "<img src=\"{{ $value | thumb: 1, 1 }}\">"]);
        same('filter.type', $issues[0]->code ?? '', $value);
    }
});
test('attack.reserved', function () {
    // автор страницы не может выдать свой текст за живой
    $html = '<div data-sx-block="content:news"><p data-sx-item=\'content_element:5\' class="x">выдумка</p></div>';
    same('<div><p class="x">выдумка</p></div>', Fixture::page()->prepare($html));
    same('<div><p class="x">выдумка</p></div>', Yii::$app->skeeks->trustedHtml($html));
});
test('attack.core', function () {
    // штатная точка ядра: блоки работают в тексте раздела, без пакета текст прежний, ошибка фильтра страницу не уносит
    Fixture::page();
    ok(str_contains(Yii::$app->skeeks->trustedHtml('<p>'.PHONES.'</p>'), '111-22-33'), 'блок в тексте раздела');
    $filters = Yii::$app->skeeks->trustedHtmlFilters;
    Yii::$app->skeeks->trustedHtmlFilters = [];
    foreach ([null, '', '0', '<p>'.PHONES.'</p>', "a\r\n\0<b data-sx-item=1>"] as $html) {
        same((string) $html, Yii::$app->skeeks->trustedHtml($html));
    }
    Yii::$app->skeeks->trustedHtmlFilters = ['off' => null, 'bad' => fn () => throw new RuntimeException('x'), 'good' => fn (string $html) => $html.'!'];
    same('1!', Yii::$app->skeeks->trustedHtml('1'));
    Yii::$app->skeeks->trustedHtmlFilters = $filters;
});
test('attack.log', function () {
    // одна и та же ошибка — одна строка в журнале, посетителю причина не видна
    $logger = Yii::getLogger();
    $logger->flushInterval = PHP_INT_MAX;
    $from = count($logger->messages);
    for ($i = 0; $i < 3; $i++) {
        same('ЗАПАСНОЙ', Fixture::page()->prepare(block('type="nope" view="x'.getmypid().'"')));
    }
    same(1, count(array_filter(array_slice($logger->messages, $from), fn ($message) => $message[2] === 'skeeks\siteblocks')));
});
