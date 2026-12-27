<?php
/**
 * Страница для настоящего браузера: случайные секции, которые SectionHtml считает законченными. Браузер разбирает каждую вместе с
 * соседями и отдельно; следующая секция обязана остаться той же, на том же месте, и всё после неё — тоже.
 *   docker exec sxsct-php sh -c 'php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/browser-sections.php 6000 1 > /app/new/frontend/web/uploads/sx-sections.html'
 * Третий параметр: strict — правила сохранения (по умолчанию), output — правила готового HTML после блоков, broken — для сверки самого
 * испытания: секции, которым отказано; браузер обязан найти среди них такие, что ломают соседей.
 * Четвёртый параметр foreign — почти один SVG и MathML друг в друге; rich — большие вложенные секции: таблицы, списки, формы заполнены как положено, брака мало.
 * Открыть /uploads/sx-sections.html: в заголовке — «OK» или число пропусков.
 */
require __DIR__.'/../vendor/autoload.php';
use skeeks\siteblocks\html\SectionHtml;

mt_srand((int) ($argv[2] ?? 1));
$mode = $argv[3] ?? 'strict';
$rich = in_array($argv[4] ?? '', ['rich', 'foreign'], true);
$any = ['div', 'p', 'span', 'b', 'i', 'a', 'nobr', 'font', 'em', 'u', 'code', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'menu', 'h1', 'h2', 'h6', 'section', 'article', 'main', 'header', 'footer', 'nav', 'aside', 'address', 'blockquote', 'pre', 'center', 'details', 'summary', 'figure', 'fieldset', 'legend',
    'form', 'button', 'label', 'select', 'option', 'optgroup', 'datalist', 'table', 'caption', 'colgroup', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'ruby', 'rt', 'rp', 'object', 'marquee', 'applet', 'video', 'picture', 'svg', 'math', 'g', 'desc', 'foreignObject', 'mi', 'mtext', 'path', 'template',
    'x-card', 'dialog', 'search', 'hgroup', 'big', 'tt', 'strike', 'dir', 'listing', 'noscript', 'canvas', 'audio', 'output', 'slot'];
$inside = ['table' => ['tr', 'tbody', 'thead', 'caption', 'colgroup', 'tfoot'], 'tbody' => ['tr'], 'thead' => ['tr'], 'tfoot' => ['tr'], 'tr' => ['td', 'th'], 'ul' => ['li'], 'ol' => ['li'], 'dl' => ['dt', 'dd'], 'select' => ['option', 'optgroup'], 'optgroup' => ['option'], 'svg' => ['g', 'path', 'desc', 'foreignObject'], 'math' => ['mi', 'mtext'], 'ruby' => ['rt', 'rp']];
$pieces = ['x', ' ', "\n", 'слово', '&amp', '&lt;', 'a < b', '<br>', '<hr>', '<img src=x>', '<input>', '<wbr>', '<!-- a -->', '<!-->', '<!--->', '<!-- x --!>', '<style>.a>b{}</style>', '<textarea><b></textarea>', '<title><p></title>', '<script type="text/x"></b></script>', '<iframe></p></iframe>', '<svg><path/></svg>', '<svg></svg>', '<link>', '<meta>', '<source>', '<col>', '<param>', '<embed>',
    '<xmp><i></xmp>', '<noembed></div></noembed>', '<image>', '</p>', '</br>', '<p>', '<li>', '</div>', '<b>', '</b>', '<plaintext>', '<body>', '<html class=q>', '<frameset>', '<![CDATA[x]]>', '<?php ?>', '</ x>', '<div/>', '<svg/>', '<p title="', '">', '<', '</', '<a href=x', '<g/>', '<mglyph></mglyph>', '<annotation-xml encoding="text/html"><b></b></annotation-xml>', '<keygen>', '<isindex>', '<base>', '<bgsound>', '<template><td>x</td></template>', '<template><b></template>'];
if (($argv[4] ?? '') === 'foreign') { // языки внутри друг друга: где снова начинается HTML, у каждого свои места
    $any = ['svg', 'math', 'svg', 'math', 'desc', 'foreignObject', 'mi', 'mtext', 'ms', 'g', 'p', 'b', 'ul', 'table', 'a', 'x-card', 'title', 'span', 'template'];
    $inside = ['svg' => ['desc', 'foreignObject', 'mtext', 'mi', 'math', 'svg', 'g', 'a', 'x-card', 'title'], 'math' => ['mi', 'mtext', 'desc', 'svg', 'math', 'g', 'foreignObject', 'x-card'], 'table' => ['tr'], 'tr' => ['td'], 'ul' => ['li']];
}
$pick = fn (array $list) => $list[mt_rand(0, count($list) - 1)];
$tree = function (int $depth, string $parent = '') use (&$tree, $any, $inside, $pieces, $pick, $rich): string {
    $html = '';
    for ($i = mt_rand($depth > 4 ? 0 : 1, 3); $i > 0; $i--) {
        $only = $rich ? $inside[$parent] ?? null : null;
        if (!$only && ($depth > ($rich ? 7 : 5) || mt_rand(0, 3) === 0)) {
            $html .= $pick($rich ? array_slice($pieces, 0, 20) : (mt_rand(0, 3) ? array_slice($pieces, 0, 29) : $pieces));
            continue;
        }
        $name = isset($inside[$parent]) && ($rich || mt_rand(0, 9)) ? $pick($inside[$parent]) : $pick($any);
        $html .= "<$name".$pick(['', '', ' class="q"', ' title=">"', ' hidden']).($name === 'path' ? '/>' : '>'.$tree($depth + 1, $name).($rich || mt_rand(0, 40) ? "</$name>" : ''));
    }

    return $html;
};
$cases = $seen = [];
$all = 0;
while (count($cases) < (int) ($argv[1] ?? 6000)) {
    $all++;
    $html = $tree(0);
    $section = new SectionHtml($html, $mode !== 'output');
    if (strlen($html) < 12 || isset($seen[$html]) || ($section->error === null) === ($mode === 'broken')) {
        continue;
    }
    $seen[$html] = true;
    // Так же, как SiteBlocks: внешний элемент сам становится секцией, иначе вокруг ставится <section>.
    $root = $section->error ? null : $section->root();
    $cases[] = $root ? SectionHtml::mark($html, $root, ['data-part' => 'q']) : "<section data-part=\"q\">$html</section>";
}
$json = json_encode($cases, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
echo <<<HTML
<!doctype html><meta charset="utf-8"><title>идёт</title><pre id="log"></pre>
<script>
const cases = $json, bad = [], mode = '$mode';
// В следующей секции — всё, на что могло бы подействовать незакрытое раньше.
const next = '<section id="next">т<p>1</p><a href="/">2</a><button>3</button><form><input name="z"></form><ul><li>4</li></ul><dl><dt>5</dt><dd>6</dd></dl><h2>7</h2><table><tbody><tr><td>8</td></tr></tbody></table><select><option>9</option></select><svg><g></g></svg><nobr>10</nobr><b>11</b></section>';
const page = middle => '<!doctype html><html><head></head><body><main id="m"><div id="before">0</div>' + middle + next + '<div id="after">12</div></main><footer id="tail">13</footer></body></html>';
const parse = html => new DOMParser().parseFromString(html, 'text/html');
const alone = parse(page(''));
const tail = doc => { const n = doc.getElementById('next'); return n && [n.parentNode.id, n.outerHTML, n.nextSibling && n.nextSibling.outerHTML, doc.getElementById('after')?.parentNode.id, doc.getElementById('tail')?.parentNode.localName, doc.getElementById('tail')?.outerHTML, doc.getElementById('m').childNodes[0].outerHTML, doc.body.attributes.length + doc.documentElement.attributes.length, doc.body.children.length].join('|'); };
const right = tail(alone);
// Форма, к которой браузер приписал поле, — тоже окружение; без сценариев страница читается иначе (<noscript>).
const live = document.implementation.createHTMLDocument('');
(async () => {
    const frame = document.createElement('iframe'); document.body.append(frame);
    for (let i = 0; i < cases.length; i++) {
        const html = page(cases[i]), doc = parse(html);
        const problems = [];
        if (tail(doc) !== right) problems.push('соседи: ' + tail(doc));
        const field = doc.querySelector('#next input');
        if (!field || field.form !== field.parentNode) problems.push('форма');
        // Сама секция — один узел сразу перед следующей.
        const own = doc.querySelectorAll('#m > [data-part="q"]');
        if (own.length !== 1 || !(own[0].compareDocumentPosition(doc.getElementById('next') || own[0]) & 4)) problems.push('место секции');
        if (i % 4 === 0) { // со включёнными сценариями
            const d = frame.contentDocument; d.open(); d.write(html); d.close();
            if (tail(frame.contentDocument) !== right) problems.push('со сценариями: ' + tail(frame.contentDocument));
        }
        if (problems.length) bad.push([cases[i], problems]);
        if (i % 500 === 0) { document.title = 'идёт ' + i; await new Promise(r => setTimeout(r)); }
    }
    document.title = mode === 'broken' ? 'ЛОМАЮТ ' + bad.length + ' из ' + cases.length : bad.length ? 'ПРОПУСКОВ ' + bad.length : 'OK ' + cases.length;
    bad.sort((a, b) => a[0].length - b[0].length);
    document.getElementById('log').textContent = document.title + ' (просмотрено $all)\\n' + JSON.stringify(bad.slice(0, 12), null, 1);
})();
</script>
HTML;
