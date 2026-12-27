<?php
/**
 * Страница для настоящего браузера: случайные шаблоны шапок и подвалов с вредными данными, показанные тем же кодом, что на сайте.
 *   docker exec <стенд>-php sh -c 'php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/browser-area.php 2500 1 > /app/new/frontend/web/uploads/sx-area.html'
 * Открыть /uploads/sx-area.html: в заголовке — «OK» или число нарушений. Нарушение: выполнился код из данных или содержимое страницы стоит не между шапкой и подвалом.
 * Третий параметр broken — для сверки самого испытания: из готовой шапки убран один закрывающий тег, и браузер обязан найти ломающие.
 */
require __DIR__.'/boot.php';
Fixture::make();
use skeeks\siteblocks\SiteBlocks;

mt_srand((int) ($argv[2] ?? 1));
$broken = ($argv[3] ?? '') === 'broken';
$pick = fn (array $list) => $list[mt_rand(0, count($list) - 1)];
$evil = ['<', '>', '"', "'", '=', ' ', '&lt;', '<p>', '</p>', '</div>', '<div>', '</main>', '</header>', '</footer>', '<b title="', '<!--', '-->', '<script>hit(1)</script>', '</script>', '<img src=x onerror=hit(1)>', ' onmouseover=hit(1) ', 'javascript:hit(1)', '<svg onload=hit(1)>', '<table>', '<li>', '<textarea>',
    '<title>', '<plaintext>', '<style>', '<a href="', '<sx-block type="menu" view="x">', '{{ site.name }}', '{% part "login" %}', '[sx]w=form[/sx]', 'слово', "\n", '<template>', '<math><mtext>', '<select>', '<iframe srcdoc="<script>parent.hit(1)</script>">', '</form>', '<form>', '</details>'];
$values = ['{{ site.name }}', '{{ page.name }}', '{{ section.name }}', '{% part "search", class: "s" %}', '{% part "login", label: "Кабинет" %}', '{% part "mobile-menu" %}', '<a href="{{ site.url }}">{{ site.name }}</a>', '<img src="{{ page.name }}" alt="{{ site.name }}">', '<a href="{{ page.url }}">{{ page.name }}</a>', 'текст', '<br>',
    '<sx-block type="menu" view="a-menu"><b>запас</b></sx-block>', '<sx-block type="contacts" view="a-phone"></sx-block>', '<sx-block type="menu" view="a-open"><i>запас</i></sx-block>', '{% render "a-hint", t: site.name %}', '<i title="{{ section.name }}">x</i>', '<input name="q">'];
$tags = ['div', 'header', 'footer', 'nav', 'section', 'p', 'h2', 'a', 'b', 'ul', 'li', 'table', 'tr', 'td', 'button', 'span', 'details', 'summary', 'form', 'label', 'svg', 'select', 'option', 'nobr', 'main', 'x-head'];
$tree = function (int $depth) use (&$tree, $pick, $tags, $values): string {
    $html = '';
    for ($i = mt_rand(1, 3); $i > 0; $i--) {
        $kind = mt_rand(0, 9);
        $html .= match (true) {
            $kind < 5 || $depth > 3 => $pick($values),
            $kind === 5 => '{% if page.kind == "section" %}'.$tree($depth + 1).'{% else %}'.$tree($depth + 1).'{% endif %}',
            default => '<'.($tag = $pick($tags)).$pick(['', ' class="a"', ' title="{{ site.name }}"']).'>'.$tree($depth + 1).(mt_rand(0, 30) ? "</$tag>" : ''),
        };
    }

    return $html;
};
view('a-menu', 'menu', ['wrapper' => '<ul>{{ items }}</ul>', 'item' => '<li><a href="{{ item.url }}">{{ item.name }}</a></li>']);
view('a-phone', 'contacts', '<a href="{{ item.phones[0].url }}">{{ item.phones[0].value }}</a>');
view('a-open', 'menu', '<div><b>{{ item.name }}');
fragment('a-hint', '<i title="{{ t }}">{{ t }}</i>', ['t' => 'string']);
$db = Yii::$app->db;
$some = function (array $list, int $max) use ($pick): string { $r = ''; for ($j = mt_rand(0, $max); $j > 0; $j--) { $r .= $pick($list); } return $r; };
$blog = Fixture::$trees[Fixture::$site->id.'/blog'];
$blocks = Fixture::page(['cacheDuration' => 0, 'errorDuration' => 0]);
$inject = function (int $version, string $source, string $path) {
    $this->texts = [$version => ['item' => $source, 'wrapper' => '', 'empty' => '', 'css' => '', 'js' => '']];
    $view = ['id' => 1, 'code' => 'random', 'source' => '', 'purpose' => 'header', 'version' => $version, 'active' => true];
    $this->areaViews = [$path => ['header' => $view, 'footer' => $view]];
};
$show = new ReflectionMethod(SiteBlocks::class, 'showArea');
$cases = $good = [];
$count = ['шаблонов' => 0, 'не прошли проверку' => 0, 'показана своя' => 0, 'шапка темы' => 0];
$until = microtime(true) + 45;
visit('blog');
$path = implode('/', skeeks\siteblocks\services\PlaceStore::above(Yii::$app->cms->currentTree));
while (count($cases) < (int) ($argv[1] ?? 2500) && microtime(true) < $until) {
    if ($count['шаблонов'] % 60 === 0) { // данные меняются в базе, как их поменял бы редактор
        $db->createCommand()->update('{{%cms_tree}}', ['name' => mb_substr($some($evil, 6), 0, 200) ?: 'x'], ['id' => $blog->id])->execute();
        $db->createCommand()->update('{{%cms_site_phone}}', ['value' => mb_substr($some($evil, 5), 0, 200) ?: '1'], ['cms_site_id' => Fixture::$site->id])->execute();
        Yii::$app->cache->flush();
        visit('blog');
    }
    $source = $tree(0);
    $count['шаблонов']++;
    if ($blocks->checkArea('header', ['item' => $source])) {
        $count['не прошли проверку']++;
        continue;
    }
    for ($i = 0; $i < 2; $i++) {
        Fixture::$site->name = $some($evil, 6) ?: 'x';
        Yii::$app->request->setQueryParams(['q' => $some($evil, 6)]);
        $blocks->beginPage();
        $inject->call($blocks, 100000 + $count['шаблонов'], $source, $path);
        $result = $show->invoke($blocks, 'header');
        if ($result->status !== 'ok') {
            $count['шапка темы']++;
            in_array($result->code, ['page.html', 'page.blank'], true) or exit("неожиданно: $result->code $result->message\n$source");
            continue;
        }
        $count['показана своя']++;
        $html = $result->html;
        if ($broken && preg_match_all('~</(?!script)[a-z0-9-]+>~', $html, $m, PREG_OFFSET_CAPTURE)) {
            [$tag, $at] = $pick($m[0]);
            $html = substr_replace($html, '', $at, strlen($tag));
        }
        $good[] = $html;
        // Шапка — этот шаблон, подвал — любой из прежних.
        $cases[] = [$source, $html, $broken ? '' : $pick($good)];
    }
}
$json = json_encode($cases, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
$about = json_encode($count, JSON_UNESCAPED_UNICODE);
echo <<<HTML
<!doctype html><meta charset="utf-8"><title>идёт</title><pre id="log"></pre>
<script>
const cases = $json, bad = [], mode = '{$broken}';
let hits = 0; window.hit = () => { hits++; };
// Как в макете темы: шапка, страница и подвал внутри <main>, дальше — окно заявки и конец страницы.
const middle = '<section id="page">т<p>1</p><a href="/">2</a><button>3</button><form id="own"><input name="z"></form><ul><li>4</li></ul><h2>7</h2><table><tbody><tr><td>8</td></tr></tbody></table><select><option>9</option></select><svg><g></g></svg><b>11</b></section>';
const page = (head, foot) => '<!doctype html><html><head></head><body><div id="wrap"><main id="m"><i id="top"></i>' + head + middle + foot + '<i id="end"></i></main></div><div id="after">12</div><script>window.done = 1<\/script></body></html>';
const state = doc => { const p = doc.getElementById('page'), a = doc.getElementById('after'), t = doc.getElementById('top'), e = doc.getElementById('end'); return p && a && t && e && [p.parentNode.id, p.outerHTML, t.parentNode.id, e.parentNode.id, a.parentNode.localName, a.previousElementSibling.id, a.outerHTML, !!(t.compareDocumentPosition(p) & 4), !!(p.compareDocumentPosition(e) & 4), doc.body.attributes.length, doc.querySelector('#page input')?.form?.id].join('|'); };
const parse = html => new DOMParser().parseFromString(html, 'text/html');
const right = state(parse(page('', '')));
(async () => {
    const frame = document.createElement('iframe'); document.body.append(frame);
    for (let i = 0; i < cases.length; i++) {
        const html = page(cases[i][1], cases[i][2]), problems = [];
        if (state(parse(html)) !== right) problems.push('страница: ' + state(parse(html)));
        const d = frame.contentDocument, w = frame.contentWindow; d.open(); w.hit = window.hit; d.write(html); d.close();
        if (state(frame.contentDocument) !== right) problems.push('со сценариями: ' + state(frame.contentDocument));
        if (!frame.contentWindow.done) problems.push('страница оборвана');
        for (const e of frame.contentDocument.querySelectorAll('[onmouseover],[onerror],[onload],a[href^="javascript:" i]')) problems.push('код ' + e.outerHTML);
        if (problems.length) bad.push([cases[i], problems]);
        if (i % 200 === 0) { document.title = 'идёт ' + i; await new Promise(r => setTimeout(r)); }
    }
    await new Promise(r => setTimeout(r, 1000));
    document.title = mode ? 'ЛОМАЮТ ' + bad.length + ' из ' + cases.length : bad.length || hits ? 'НАРУШЕНИЙ ' + bad.length + ', код из данных выполнен ' + hits : 'OK ' + cases.length;
    bad.sort((a, b) => a[0][1].length - b[0][1].length);
    document.getElementById('log').textContent = document.title + ' ' + '$about' + '\\n' + JSON.stringify(bad.slice(0, 6), null, 1);
})();
</script>
HTML;
