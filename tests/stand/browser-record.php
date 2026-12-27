<?php
/**
 * Страница для настоящего браузера: случайные шаблоны страниц записей с вредными данными, показанные тем же кодом, что на сайте.
 *   docker exec <стенд>-php sh -c 'php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/browser-record.php 3000 1 > /app/new/frontend/web/uploads/sx-record.html'
 * Открыть /uploads/sx-record.html: в заголовке — «OK» или число нарушений. Нарушение: выполнился код из данных записи или подвал стоит не так, как без страницы.
 * Код из полного текста записи (own) выполняться вправе: штатная страница показывает его так же.
 * Третий параметр broken — для сверки самого испытания: из готовой страницы убран один закрывающий тег, и браузер обязан найти ломающие.
 */
require __DIR__.'/boot.php';
Fixture::make();
use skeeks\cms\models\CmsContentElement;
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\SiteBlocks;

mt_srand((int) ($argv[2] ?? 1));
$broken = ($argv[3] ?? '') === 'broken';
$pick = fn (array $list) => $list[mt_rand(0, count($list) - 1)];
$evil = ['<', '>', '"', "'", '=', ' ', '&lt;', '<p>', '</p>', '</div>', '<div>', '</main>', '</footer>', '<b title="', '<!--', '-->', '<script>hit(1)</script>', '</script>', '<img src=x onerror=hit(1)>', ' onmouseover=hit(1) ', 'javascript:hit(1)', '<svg onload=hit(1)>', '<table>', '<li>', '<textarea>',
    '<title>', '<plaintext>', '<style>', '<a href="', '<sx-block type="menu" view="x">', '{{ item.name }}', '{% part "text" %}', 'слово', "\n", '<template>', '<math><mtext>', '<select>', '<iframe srcdoc="<script>parent.hit(1)</script>">'];
$text = ['<p>абзац</p>', '<p>раз<p>два', '<b>жирный', '</b>', '<div class="q">', '</div>', '</section>', '<ul><li>раз<li>два</ul>', '<table><tr><td>1</table>', '<table><tr><td>1</td></tr></table>', '<a href="/x">ссылка</a>', '<a href="/x">', '<button onclick="own()">x</button>', '<script>own()</script>', '<!-- заметка -->', '<!--',
    'a < b', '<', '<h2>Раздел</h2>', '<h2>', '<img src="/x.png">', '<br>', '<form><input name="a"></form>', '<svg><path d="M0"/></svg>', '<svg>', '<iframe src="https://e.x/"></iframe>', '<textarea>', '</main>', '<sx-block type="content" content="NEWS" view="b-card" limit="2">запас</sx-block>', '<sx-block type="content" content="NEWS" view="b-open" limit="1"><i>запас</i></sx-block>',
    '<style>.x{}</style>', '<template><b>', '<o:p></o:p>', '<b title="', '<p align=center>', '</p>', '<font color=red>', '<noscript><p>', '<math><mi>x</mi></math>', '<li>', '<td>', '<select><option>1</select>', '<details><summary>x</summary>'];
$values = ['{{ item.name }}', '{{ item.intro | raw }}', '{{ item.text | raw }}', '{{ item.props.city }}', '{{ page.name }}', '{% part "text" %}', '{% part "breadcrumbs", class: "c" %}', '{% part "schema" %}', '<img src="{{ item.name }}" alt="{{ item.props.city }}">', '<a href="{{ item.props.city }}">{{ item.name }}</a>', 'текст', '<br>',
    '{{ item.props.body | raw }}', '<sx-block type="content" content="NEWS" view="b-card" limit="2"><b>запас</b></sx-block>', '<sx-block type="content" content="NEWS" view="b-open" limit="1"><i>запас</i></sx-block>', '{% render "b-hint", t: item.name %}', '<i title="{{ item.name }}">x</i>', '{{ item.intro | strip_html | truncate: 20 }}'];
$tags = ['div', 'section', 'p', 'h1', 'h2', 'a', 'b', 'ul', 'li', 'table', 'tr', 'td', 'button', 'span', 'details', 'summary', 'dl', 'dd', 'x-card', 'svg', 'select', 'option', 'label', 'form', 'nobr', 'figure'];
$tree = function (int $depth) use (&$tree, $pick, $tags, $values): string {
    $html = '';
    for ($i = mt_rand(1, 3); $i > 0; $i--) {
        $kind = mt_rand(0, 9);
        $html .= match (true) {
            $kind < 4 || $depth > 3 => $pick($values),
            $kind === 4 => '{% if item.props.city %}'.$tree($depth + 1).'{% else %}'.$tree($depth + 1).'{% endif %}',
            $kind === 5 => '{% for k in item.props.kind %}'.$tree($depth + 1).'{% endfor %}',
            default => '<'.($tag = $pick($tags)).$pick(['', ' class="a"', ' title="{{ item.name }}"']).'>'.$tree($depth + 1).(mt_rand(0, 30) ? "</$tag>" : ''),
        };
    }

    return $html;
};
view('b-card', 'content', '<div class="card">{{ item.name }}</div>');
view('b-open', 'content', '<div><b>{{ item.name }}');
fragment('b-hint', '<i title="{{ t }}">{{ t }}</i>', ['t' => 'string']);
$blocks = Fixture::page(['cacheDuration' => 0, 'errorDuration' => 0]);
$reset = function (array $texts) { $this->texts = $texts; };
$show = new ReflectionMethod(SiteBlocks::class, 'showRecord');
$model = CmsContentElement::findOne(Fixture::$ids['first']);
$model->populateRelation('cmsTree', $model->cmsTree);
Yii::$app->skeeks->trustedHtml('');
$cases = [];
$count = ['шаблонов' => 0, 'не прошли проверку' => 0, 'показана своя' => 0, 'штатная' => 0];
$until = microtime(true) + 50;
while (count($cases) < (int) ($argv[1] ?? 3000) && microtime(true) < $until) {
    $source = str_replace('NEWS', Fixture::$news->code, $tree(0));
    $count['шаблонов']++;
    $issues = $blocks->checkPage(['item' => $source], [(int) Fixture::$news->id]);
    if ($issues) {
        $count['не прошли проверку']++;
        continue;
    }
    for ($i = 0; $i < 3; $i++) { // один шаблон — несколько записей
        $some = function (array $list, int $max) use ($pick): string { $r = ''; for ($j = mt_rand(0, $max); $j > 0; $j--) { $r .= $pick($list); } return $r; };
        $model->name = $some($evil, 6);
        $model->description_short = $some($evil, 8);
        $model->description_full = str_replace('NEWS', Fixture::$news->code, $some($text, 6));
        Yii::$app->breadcrumbs->parts = [['name' => 'Главная', 'url' => '/'], ['name' => $some($evil, 4), 'url' => $some($evil, 2)], ['name' => $model->name, 'url' => '/x']];
        $blocks->beginPage();
        $version = 100000 + $count['шаблонов'];
        $reset->call($blocks, [$version => ['item' => $source, 'wrapper' => '', 'empty' => '', 'css' => '', 'js' => '']]);
        try {
            $html = $show->invoke($blocks, ['id' => 1, 'code' => 'random', 'source' => 'content', 'purpose' => 'page', 'version' => $version, 'active' => true], $model, Fixture::$site);
            $count['показана своя']++;
            if ($broken && preg_match_all('~</(?!script|b-hint)[a-z0-9-]+>~', $html, $m, PREG_OFFSET_CAPTURE)) {
                [$tag, $at] = $pick($m[0]);
                $html = substr_replace($html, '', $at, strlen($tag));
            }
            $cases[] = [$source, $model->description_full, $html];
        } catch (skeeks\siteblocks\BlockError|skeeks\siteblocks\template\TemplateError $error) {
            $count['штатная']++;
            if (!in_array($error->issueCode, ['page.text', 'page.html', 'page.blank'], true)) {
                exit("неожиданно: {$error->issueCode} {$error->getMessage()}\n$source");
            }
        }
    }
}
$json = json_encode($cases, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
$about = json_encode($count, JSON_UNESCAPED_UNICODE);
echo <<<HTML
<!doctype html><meta charset="utf-8"><title>идёт</title><pre id="log"></pre>
<script>
const cases = $json, bad = [];
let hits = 0; window.hit = () => { hits++; }; window.own = () => {};
// Как в макете темы: шапка, страница и подвал внутри <main>, дальше — конец страницы.
const footer = '<footer id="tail">т<p>1</p><a href="/">2</a><button>3</button><form><input name="z"></form><ul><li>4</li></ul><h2>7</h2><table><tbody><tr><td>8</td></tr></tbody></table><select><option>9</option></select><svg><g></g></svg><b>11</b></footer>';
const page = middle => '<!doctype html><html><head></head><body><div id="wrap"><main id="m"><header id="head">0</header>' + middle + footer + '</main></div><div id="after">12</div><script>window.done = 1<\/script></body></html>';
const tail = doc => { const n = doc.getElementById('tail'), a = doc.getElementById('after'); return n && a && [n.parentNode.id, n.parentNode.localName, n.outerHTML, a.parentNode.localName, a.previousElementSibling.id, a.outerHTML, doc.body.attributes.length, doc.querySelector('#tail input')?.form === doc.querySelector('#tail form')].join('|'); };
const parse = html => new DOMParser().parseFromString(html, 'text/html');
const right = tail(parse(page('')));
(async () => {
    const frame = document.createElement('iframe'); document.body.append(frame);
    for (let i = 0; i < cases.length; i++) {
        const html = page(cases[i][2]), problems = [];
        if (tail(parse(html)) !== right) problems.push('подвал: ' + tail(parse(html)));
        const d = frame.contentDocument, w = frame.contentWindow; d.open(); w.hit = window.hit; w.own = () => {}; d.write(html); d.close();
        if (tail(frame.contentDocument) !== right) problems.push('подвал со сценариями: ' + tail(frame.contentDocument));
        if (!frame.contentWindow.done) problems.push('страница оборвана');
        for (const e of frame.contentDocument.querySelectorAll('[onmouseover],[onerror],[onload]')) problems.push('обработчик ' + e.outerHTML);
        if (problems.length) bad.push([cases[i], problems]);
        if (i % 200 === 0) { document.title = 'идёт ' + i; await new Promise(r => setTimeout(r)); }
    }
    await new Promise(r => setTimeout(r, 1000));
    document.title = bad.length || hits ? 'НАРУШЕНИЙ ' + bad.length + ', код из данных выполнен ' + hits : 'OK ' + cases.length;
    bad.sort((a, b) => a[0][2].length - b[0][2].length);
    document.getElementById('log').textContent = document.title + ' ' + '$about' + '\\n' + JSON.stringify(bad.slice(0, 6), null, 1);
})();
</script>
HTML;
