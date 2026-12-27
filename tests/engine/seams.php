<?php
// Случайный текст автора с блоками и признаками платформы: из него выходит страница, и кода в ней не должно стать больше.
use skeeks\siteblocks\html\{AuthorHtml, BlockTag};

return new class
{
    private const BITS = ['<', '<', '>', '/', '"', "'", '=', ' ', "\n", '!--', '-->', 'x', 'a()', 'script>a()', 'img src=x onerror=a()>', '/script>', '<p>', '</p>', '<p title="', '<p title=', '<a href=x ', 'onerror=a() ', '<script>', '</script>', '<script type="application/json">', '{"a":"<b>"}',
        '<!--', '<!', '<?', '</', '<svg>', '</svg>', '<math>', '</math>', '<template>', '</template>', '<table>', '</table>', '<select>', '</select>', '<desc>', '<style>', '</style>', '<textarea>', '</textarea>', '<title>', '</title>', '<![CDATA[ a > ', ']]>', '<p title=" ]]><img src=x onerror=a()>">',
        '<sx-block type="contacts" until="2020-01-01">', '<sx-block type="contacts" until="2020-01-01"></sx-block>', '<sx-block type="contacts" until="2020-01-01"/>', '<sx-block type="net">', '<sx-block type="net"></sx-block>', '<sx-block type="net"/>', '<sx-block>', '</sx-block>', '</sx-block>', '<sx-block type="net"><svg></sx-block>', '<sx-block type="contacts" until="2020-01-01"></svg></sx-block>',
        ' data-sx-item', ' data-sx-item="x"', '/data-sx-block=x', "data-sx-list='", '"data-sx-item="a"', '<p data-sx-item="x"', '<img data-sx-list '];
    private const CODE = ['<script>a()</script>', '<b onclick="a()">x</b>', '<svg><script>a()</script></svg>', '<template><script>a()</script></template>'];

    public function text(): string
    {
        return implode('', $this->bits(2, 12));
    }

    /** @return array{0: string, 1: string} текст со стоящим кодом и правка рядом */
    public function edit(): array
    {
        $was = [...$this->bits(0, 6), self::CODE[mt_rand(0, count(self::CODE) - 1)], ...$this->bits(1, 6)];
        $new = $was;
        array_splice($new, mt_rand(0, count($new)), mt_rand(0, 2), $this->bits(0, 2));

        return [implode('', $was), implode('', $new)];
    }

    /** Не вслепую: каждый случай — место, где разбор мог бы разойтись с браузером. */
    public function directed(): string
    {
        $pick = fn (array $list) => $list[mt_rand(0, count($list) - 1)];
        $spaces = ['', ' ', "\n", "\t", "\f", "\x0B", '/', "\0", 'x', "\u{a0}", "\r"];
        $raw = $pick(['style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'script type="application/json"']);
        $name = explode(' ', $raw)[0];
        $end = fn () => "</$name".$pick($spaces).'>';
        $before = '';
        for ($i = mt_rand(0, 2); $i > 0; $i--) {
            $before .= $pick(["<$raw".$pick($spaces).'>'.$pick(['', 'x', '<p title="', '<!--', '<b>']).$end(), "<$raw>", $end(), '<svg>', '</svg>', '<math>', '<mi>', '<desc>', '<table>', '<select>', '<template>', '</template>', '<p>', '</p>', '<!-->', '<!--->', '<!-- --!>', '<!x>', '</ x>', '<sx-block type="net">', '</sx-block>', '<sx-block type="net"/>']);
        }
        $code = $pick(['<img src=x onerror=a()>', '<svg/onload=a()>', '<a href=javascript:a()>', '<script>a()</script>']);
        switch (mt_rand(0, 3)) {
            case 0:
                return $before.'<p title="'.$pick(['', $end(), '-->', ']]>', '>', '--!>', "'"]).$code.'">'.$pick(['', 'x', '</p>', $end()]);
            case 1:
                return $before.'<!--'.$pick(['', '-', 'x', '>', '->', $end()]).$code.'-->'.$pick(['', $end()]);
        }
        $between = [' ', '=', '/', '"', "'", "\t", "\f", "\x0B", ' data-sx-item="x"', " data-sx-list='y'", ' data-sx-block', ' data-sx-item=z', '/data-sx-item="q"', ' data-sx-item="x"', ' b', ' b=c', ' b="c"'];
        $some = function (int $from, int $to) use ($pick, $between): string {
            $result = '';
            for ($i = mt_rand($from, $to); $i > 0; $i--) {
                $result .= $pick($between);
            }

            return $result;
        };

        return $before.$pick(['<iframe src', '<a href', '<form action', '<button formaction', '<svg><a xlink:href', '<svg><animate attributeName=href to', '<iframe srcdo', '<p o', '<p onclick']).$some(1, 5).$pick(['=', '', '="', '= ']).$pick(['javascript:a()', 'a()', "java\nscript:a()", 'nclick=a()', 'c=a()']).$some(0, 3).'>x';
    }

    /** Страница из текста: блоки вне срока пропадают, у остальных виден запасной текст. */
    public function shown(string $html): string
    {
        $parts = AuthorHtml::split($html);
        $result = '';
        foreach ($parts as $i => $part) {
            $piece = $part instanceof BlockTag ? (isset($part->attributes['until']) ? '' : $part->fallback) : $part;
            $result .= $part instanceof BlockTag || isset($parts[$i + 1]) ? AuthorHtml::seal($piece) : $piece;
        }

        return $result;
    }

    private function bits(int $from, int $to): array
    {
        $list = [];
        for ($i = mt_rand($from, $to); $i > 0; $i--) {
            $list[] = self::BITS[mt_rand(0, count(self::BITS) - 1)];
        }

        return $list;
    }
};
