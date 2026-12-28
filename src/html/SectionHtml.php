<?php
namespace skeeks\siteblocks\html;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\PcreError;

/**
 * Законченный HTML: где бы секция ни стояла, она не меняет чтение соседей.
 *
 * Мало парных тегов. Браузер сам закрывает и переносит: <li> внутри <li>, <a> внутри <a>, текст внутри <table>, <div> внутри <svg>. После
 * такого лишний закрывающий тег или незакрытое оформление достались бы следующей секции. Поэтому разрешено только то, что браузер
 * читает ровно так, как написано; каждый случай проверен в настоящем браузере (tests/stand/browser-sections.php).
 *
 * Те же правила — для готового HTML секции после блоков, но без требований к одному лишь виду (см. $strict).
 */
final class SectionHtml
{
    /** Признаки секции можно поставить на них самих. Остальным нужна обёртка: у <p>, <a>, таблиц и форм она поменяла бы чтение или смысл. */
    private const ROOTS = ['section' => 1, 'article' => 1, 'div' => 1, 'header' => 1, 'footer' => 1, 'main' => 1, 'nav' => 1, 'aside' => 1];

    private const SERVICE = ['script' => 1, 'style' => 1, 'template' => 1, 'link' => 1, 'meta' => 1, 'noscript' => 1];

    private const VOID = ['area' => 1, 'base' => 1, 'br' => 1, 'col' => 1, 'embed' => 1, 'hr' => 1, 'img' => 1, 'input' => 1, 'link' => 1, 'meta' => 1, 'param' => 1, 'source' => 1, 'track' => 1, 'wbr' => 1];
    private const RAW = ['script' => 1, 'style' => 1, 'textarea' => 1, 'title' => 1, 'xmp' => 1, 'iframe' => 1, 'noembed' => 1, 'noframes' => 1, 'noscript' => 1];
    /** Страница у сайта одна: эти теги относятся к ней. <image> браузер превращает в <img>. */
    private const PAGE = ['html' => 1, 'head' => 1, 'body' => 1, 'frameset' => 1, 'frame' => 1, 'plaintext' => 1, 'image' => 1];
    /** Второй такой же внутри браузер не откроет: он закроет первый. */
    private const SINGLE = ['a' => 1, 'button' => 1, 'form' => 1, 'nobr' => 1];
    private const HEADINGS = ['h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1];
    /** Тег => внутри чего он бывает. */
    private const PARENTS = ['caption' => ['table'], 'colgroup' => ['table'], 'col' => ['colgroup', 'table'], 'thead' => ['table'], 'tbody' => ['table'], 'tfoot' => ['table'], 'tr' => ['table', 'thead', 'tbody', 'tfoot'], 'td' => ['tr'], 'th' => ['tr'],
        'optgroup' => ['select'], 'option' => ['select', 'optgroup', 'datalist']];
    /** Внутри этих — только перечисленное, без текста: остальное браузер вынесет наружу или выбросит. */
    private const CHILDREN = ['table' => ['caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr'], 'colgroup' => ['col'], 'thead' => ['tr'], 'tbody' => ['tr'], 'tfoot' => ['tr'], 'tr' => ['td', 'th'], 'select' => ['optgroup', 'option', 'hr'], 'optgroup' => ['option']];
    private const ANYWHERE = ['script' => 1, 'template' => 1];
    /** Дальше них браузер не ищет незакрытый <li>, <dt> и <dd>. */
    private const SPECIAL = ['applet' => 1, 'article' => 1, 'aside' => 1, 'blockquote' => 1, 'button' => 1, 'caption' => 1, 'center' => 1, 'colgroup' => 1, 'dd' => 1, 'details' => 1, 'dir' => 1, 'dl' => 1, 'dt' => 1, 'fieldset' => 1, 'figcaption' => 1, 'figure' => 1,
        'footer' => 1, 'form' => 1, 'h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'header' => 1, 'hgroup' => 1, 'li' => 1, 'listing' => 1, 'main' => 1, 'marquee' => 1, 'menu' => 1, 'nav' => 1, 'object' => 1, 'ol' => 1, 'pre' => 1, 'search' => 1,
        'section' => 1, 'select' => 1, 'summary' => 1, 'table' => 1, 'tbody' => 1, 'td' => 1, 'template' => 1, 'tfoot' => 1, 'th' => 1, 'thead' => 1, 'tr' => 1, 'ul' => 1];
    /** Обычный тег внутри SVG и MathML выводит браузер из них. */
    private const BREAKOUT = '~^(b|big|blockquote|body|br|center|code|dd|div|dl|dt|em|embed|font|h[1-6]|head|hr|i|img|li|listing|menu|meta|nobr|ol|p|pre|ruby|s|small|span|strong|strike|sub|sup|table|tt|u|ul|var)$~';
    /** Внутри них снова обычный HTML, у каждого языка — своих. */
    private const POINTS = ['svg' => ['foreignobject' => 1, 'desc' => 1], 'math' => ['mi' => 1, 'mo' => 1, 'mn' => 1, 'ms' => 1, 'mtext' => 1]];
    /** Читаются по-своему и на страницах не встречаются. */
    private const FOREIGN_NO = ['annotation-xml' => 1, 'mglyph' => 1, 'malignmark' => 1];
    private const MAX_DEPTH = 100;

    /** @var list<string> */
    public array $ids = [];
    /** @var list<string> коды из data-part, по порядку */
    public array $parts = [];
    public int $h1 = 0;
    public bool $hasStyle = false;
    public bool $hasScript = false;
    /** @var array{0: string, 1: string, 2: int}|null код, что не так, строка */
    public ?array $error = null;
    /**
     * Куски верхнего уровня по порядку: тег целиком, текст, комментарий, блок.
     *
     * @var list<array{type: string, name: string, start: int, end: int, nameEnd: int, attributes: list<array>}>
     */
    public array $top = [];
    private bool $inBlock = false;

    /** @param bool $strict секция при сохранении; false — готовый HTML с данными записей: там прощается то, что соседей не меняет */
    public function __construct(private readonly string $html, private readonly bool $strict = true)
    {
        try {
            $this->read();
        } catch (PcreError) {
            $this->error = ['html.encoding', 'HTML не удалось разобрать', 1];
        }
    }

    private function fail(string $code, string $message, int $at): void
    {
        $this->error ??= [$code, $message, substr_count($this->html, "\n", 0, min($at, strlen($this->html))) + 1];
    }

    private function read(): void
    {
        if (!mb_check_encoding($this->html, 'UTF-8') || str_contains($this->html, "\0")) {
            $this->fail('html.encoding', 'HTML не в UTF-8 или в нём есть нулевой байт', 0);

            return;
        }
        /** @var list<array{0: string, 1: int}> $stack имя и место открытого тега */
        $stack = [];
        $block = null; // [место, глубина] открытого блока: его запасной текст должен быть законченным сам
        $raw = null;
        foreach (HtmlLexer::tokens($this->html) as $token) {
            if ($this->error) {
                return;
            }
            $type = $token['type'];
            $at = $token['start'];
            $text = substr($this->html, $at, $token['end'] - $at);
            $parent = $stack ? end($stack)[0] : '';
            $foreign = self::isForeign($stack);
            if ($type === 'text') {
                $this->text($text, $at, $token['end'], $parent);
                $stack || $this->put('text', '', $token);
                continue;
            }
            if ($type === 'other') {
                if ($raw !== null) {
                    $this->raw($raw, $text, $at, $foreign);
                    continue;
                }
                if (!str_starts_with($text, '<!--')) {
                    $this->fail('html.syntax', 'Объявления и «<![CDATA[» внутри страницы не ставятся: '.self::cut($text), $at);
                } elseif (!Pcre::match('~^<!--(-?>|.*--!?>$)~s', $text)) {
                    $this->fail('html.comment', 'Комментарий не закрыт: нужен «-->»', $at);
                }
                $stack || $this->put('comment', '', $token);
                continue;
            }
            $raw = null;
            $name = $token['name'];
            if (!$token['complete']) {
                $this->fail('html.syntax', 'Тег не дописан: '.self::cut($text).'. Проверьте кавычки и «>»', $at);
                continue;
            }
            if (!Pcre::match('~^[a-z][a-z0-9:._-]*$~D', $name)) {
                $this->fail('html.syntax', 'Непонятное имя тега: '.self::cut($text), $at);
                continue;
            }
            if ($name === AuthorHtml::TAG) {
                $this->block($type, $token, $stack, $block);
                continue;
            }
            if ($type === 'close') {
                if ($parent !== $name) {
                    $this->fail('html.close', "Лишний </{$name}>: ".($parent === '' ? 'открытого тега нет' : "сначала закройте <{$parent}>, он открыт в строке ".$this->line(end($stack)[1])), $at);
                    continue;
                }
                array_pop($stack);
                $stack || $this->inBlock || $this->top[array_key_last($this->top)]['end'] = $token['end'];
                continue;
            }
            $this->attributes($token, $text);
            $this->place($name, $token, $stack, $foreign, $parent);
            if ($this->error) {
                return;
            }
            $stack || $this->put('tag', $name, $token);
            $name === 'h1' && $this->h1++;
            $name === 'style' and $this->hasStyle = true;
            $name === 'script' and $this->hasScript = true;
            if ($foreign ? $token['selfClosing'] : isset(self::VOID[$name])) {
                continue;
            }
            $stack[] = [$name, $at];
            $raw = isset(self::RAW[$name]) ? $name : null;
            if (count($stack) > self::MAX_DEPTH) {
                $this->fail('html.depth', 'Теги вложены глубже '.self::MAX_DEPTH, $at);
            }
        }
        if (!$this->error && $stack) {
            [$name, $at] = end($stack);
            $this->fail('html.open', "Не закрыт <{$name}>", $at);
        }
        if (!$this->error && $block) {
            $this->fail('html.open', 'Не закрыт <sx-block>', $block[0]);
        }
    }

    private function text(string $text, int $at, int $end, string $parent): void
    {
        // «<» и «</» в самом конце срастутся с тем, что стоит дальше.
        if (Pcre::match('~</?$~D', $text) && ($end === strlen($this->html) || strncasecmp(substr($this->html, $end, 10), '</sx-block', 10) === 0 || strncasecmp(substr($this->html, $end, 9), '<sx-block', 9) === 0)) {
            $this->fail('html.syntax', 'Текст кончается на «<»: напишите &lt;', $end - 1);
        }
        if ($this->strict && isset(self::CHILDREN[$parent]) && trim($text, " \t\r\n\f") !== '') {
            $this->fail('html.place', "Текст прямо внутри <{$parent}>: браузер вынесет его наружу", $at);
        }
    }

    /** Содержимое script, style, textarea и подобных. */
    private function raw(string $name, string $text, int $at, bool $foreign): void
    {
        if ($name === 'script' && stripos($text, '<!--') !== false) {
            $this->fail('html.script', 'В скрипте есть «<!--»: где он кончится, браузер решает по-своему. Уберите эту запись', $at);
        } elseif ($foreign && str_contains($text, '<')) {
            $this->fail('html.place', "Внутри SVG в <{$name}> нельзя писать «<»: браузер прочтёт его как тег", $at);
        } elseif ($name === 'noscript' && ($error = (new self($text, $this->strict))->error)) {
            // Без сценариев это обычный HTML.
            $this->fail($error[0], 'Внутри <noscript>: '.$error[1], $at);
        }
    }

    /** @param list<array{0: string, 1: int}> $stack */
    private function block(string $type, array $token, array $stack, ?array &$block): void
    {
        $at = $token['start'];
        if ($type === 'open') {
            $stack || $this->put('block', AuthorHtml::TAG, $token);
            if ($block) {
                $this->fail('block.nested', 'Блок внутри запасного текста другого блока. Закройте первый: </sx-block>', $at);
            }
            $block = $token['selfClosing'] ? null : [$at, count($stack)];
            $this->inBlock = $block && !$stack;
        } elseif (!$block) {
            $this->fail('html.close', 'Лишний </sx-block>', $at);
        } elseif ($block[1] !== count($stack)) {
            $this->fail('block.fallback', 'Запасной текст блока открывает или закрывает чужой тег', $at);
        } else {
            // Запасной текст — часть самого блока.
            $stack || $this->top[array_key_last($this->top)]['end'] = $token['end'];
            $this->inBlock = false;
            $block = null;
        }
    }

    private function attributes(array $token, string $text): void
    {
        if (isset($token['more'])) {
            $this->fail('html.syntax', 'У тега слишком много атрибутов', $token['start']);
        }
        $seen = [];
        foreach ($token['attributes'] as $attribute) {
            $name = $attribute['name'];
            if (Pcre::match('~^=|[<"\']~', $name)) {
                $this->fail('html.syntax', 'Не сходятся кавычки в теге '.self::cut($text), $token['start']);
            }
            if (isset($seen[$name])) { // действует первый
                continue;
            }
            $seen[$name] = true;
            $value = html_entity_decode($attribute['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($name === 'id' && $value !== '') {
                $this->ids[] = $value;
            } elseif ($name === 'data-part') {
                $this->parts[] = $value;
            }
        }
    }

    /** @param list<array{0: string, 1: int}> $stack */
    private function place(string $name, array $token, array $stack, bool $foreign, string $parent): void
    {
        $at = $token['start'];
        if ($foreign) {
            if (Pcre::match(self::BREAKOUT, $name) || isset(self::FOREIGN_NO[$name]) || $name === 'template' || isset(self::PAGE[$name]) && $name !== 'image') {
                $this->fail('html.place', "<{$name}> внутри SVG или MathML: браузер прочтёт его не там, где он написан", $at);
            } elseif (isset(self::VOID[$name]) && !$token['selfClosing']) {
                $this->fail('html.open', "Внутри SVG <{$name}> нужно закрыть: <{$name}/>", $at);
            } elseif (isset(self::RAW[$name]) && $token['selfClosing']) {
                $this->fail('html.place', "Внутри SVG <{$name}/> пишется с закрывающим тегом", $at);
            }

            return;
        }
        if (isset(self::PAGE[$name]) || isset(self::FOREIGN_NO[$name])) {
            $this->fail('html.place', "<{$name}> внутри секции не ставится", $at);

            return;
        }
        if ($token['selfClosing'] && !isset(self::VOID[$name]) && $name !== 'svg' && $name !== 'math') {
            $this->fail('html.open', "<{$name}/> для браузера не закрыт: напишите <{$name}></{$name}>", $at);
        }
        if ($token['selfClosing'] && ($name === 'svg' || $name === 'math')) {
            $this->fail('html.open', "Пустой <{$name}/> напишите с закрывающим тегом", $at);
        }
        $names = array_column($stack, 0);
        // <template> — отдельный документ: снаружи него ничего не видно.
        $template = array_keys($names, 'template', true);
        $inside = $template ? array_slice($names, end($template) + 1) : $names;
        if (isset(self::SINGLE[$name]) && in_array($name, $inside, true)) {
            $this->fail('html.nested', "<{$name}> внутри <{$name}>: браузер закроет внешний", $at);
        }
        if (in_array($name, ['li', 'dt', 'dd'], true)) {
            $same = $name === 'li' ? ['li'] : ['dt', 'dd'];
            foreach (array_reverse($inside) as $open) {
                if (in_array($open, $same, true)) {
                    $this->fail('html.nested', "<{$name}> внутри <{$open}>: сначала закройте <{$open}> или поставьте вложенный список", $at);
                }
                if (isset(self::SPECIAL[$open])) {
                    break;
                }
            }
        }
        // Браузер закроет внешний заголовок, а его закрывающий тег достанется следующему заголовку выше: прощается это, только когда выше его нет.
        if (isset(self::HEADINGS[$name]) && isset(self::HEADINGS[$parent]) && ($this->strict || count(array_filter($inside, fn ($open) => isset(self::HEADINGS[$open]))) > 1)) {
            $this->fail('html.nested', "<{$name}> внутри <{$parent}>: браузер закроет внешний заголовок", $at);
        }
        // Готовому HTML прощается лишнее прямо в таблице: браузер вынесет его целиком. Части таблицы не на своём месте — нет.
        $table = !$this->strict && $parent !== 'select' && $parent !== 'optgroup';
        if (isset(self::PARENTS[$name]) && $parent !== 'template' && !in_array($parent, self::PARENTS[$name], true)) {
            $this->fail('html.place', "<{$name}> бывает только внутри <".implode('>, <', self::PARENTS[$name]).'>', $at);
        } elseif (!$table && isset(self::CHILDREN[$parent]) && !isset(self::ANYWHERE[$name]) && !in_array($name, self::CHILDREN[$parent], true)) {
            $this->fail('html.place', "<{$name}> прямо внутри <{$parent}>: браузер вынесет его наружу", $at);
        } elseif ($parent === 'option' && !isset(self::ANYWHERE[$name])) {
            $this->fail('html.place', "Внутри <option> — только текст, а не <{$name}>", $at);
        }
    }

    /**
     * Стоит ли следующий тег в SVG или MathML. У каждого из них свои места, где снова начинается обычный HTML: <mtext> внутри SVG и <desc>
     * внутри MathML ничего не начинают, а <svg> прямо внутри MathML — лишь тег с таким именем.
     *
     * @param list<array{0: string}> $stack открытые теги, внешний первым
     */
    public static function isForeign(array $stack): bool
    {
        $language = '';
        foreach ($stack as [$name]) {
            if ($language === '') {
                $language = $name === 'svg' || $name === 'math' ? $name : '';
            } elseif (isset(self::POINTS[$language][$name])) {
                $language = '';
            }
        }

        return $language !== '';
    }

    private function put(string $type, string $name, array $token): void
    {
        if ($this->inBlock) {
            return;
        }
        $this->top[] = ['type' => $type, 'name' => $name, 'start' => $token['start'], 'end' => $token['end'], 'nameEnd' => $token['nameEnd'] ?? 0, 'attributes' => $token['attributes'] ?? []];
    }

    private function line(int $at): int
    {
        return substr_count($this->html, "\n", 0, $at) + 1;
    }

    private static function cut(string $text): string
    {
        return mb_strlen($text) > 60 ? mb_substr($text, 0, 60).'…' : $text;
    }

    /**
     * Единственный внешний элемент, на который можно поставить признаки секции; null — нужна обёртка.
     *
     * @param string|null $code элемент с этим кодом в data-part — уже секция, каким бы ни был его тег
     */
    public function root(?string $code = null): ?array
    {
        $root = null;
        foreach ($this->top as $piece) {
            if ($this->isService($piece)) {
                continue;
            }
            if ($root || $piece['type'] !== 'tag' || !isset(self::ROOTS[$piece['name']]) && ($code === null || isset(self::RAW[$piece['name']]) || self::attribute($piece, 'data-part') !== $code)) {
                return null;
            }
            $root = $piece;
        }

        return $root;
    }

    /** Не место на странице, а приписка к соседу: пробелы, комментарий, стили, скрипт. Элементу рядом с ними обёртка не нужна. */
    public function isService(array $piece): bool
    {
        return match ($piece['type']) {
            'comment' => true,
            'text' => trim($this->piece($piece), " \t\r\n\f") === '',
            'tag' => isset(self::SERVICE[$piece['name']]),
            default => false,
        };
    }

    public function piece(array $piece): string
    {
        return substr($this->html, $piece['start'], $piece['end'] - $piece['start']);
    }

    /** Значение атрибута внешнего элемента; null — его нет. */
    public static function attribute(?array $root, string $name): ?string
    {
        foreach ($root['attributes'] ?? [] as $attribute) {
            if ($attribute['name'] === $name) {
                return html_entity_decode($attribute['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return null;
    }

    /**
     * Ставит признаки на внешний элемент. То, что уже стоит с тем же значением, не трогается, поэтому такой HTML остаётся байт в байт.
     *
     * @param array<string, string|null> $values null — убрать
     */
    public static function mark(string $html, array $root, array $values): string
    {
        $new = $cuts = [];
        foreach ($values as $name => $value) {
            $now = self::attribute($root, $name);
            if ($now === $value) {
                continue;
            }
            foreach ($root['attributes'] as $attribute) {
                $attribute['name'] === $name and $cuts[] = [$attribute['start'], $attribute['end']];
            }
            $value === null or $new[$name] = $value;
        }
        rsort($cuts);
        foreach ($cuts as [$start, $end]) {
            // Пробел на место вырезанного: иначе соседи слиплись бы.
            $html = substr_replace($html, ' ', $start, $end - $start);
        }

        return $new ? substr_replace($html, self::attributeText($new), $root['nameEnd'], 0) : $html;
    }

    /** @param array<string, string> $values */
    public static function attributeText(array $values): string
    {
        $text = '';
        foreach ($values as $name => $value) {
            $text .= " $name=\"".htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
        }

        return $text;
    }

    /** Есть ли что показать: одни пробелы и комментарии секцией не считаются. */
    public static function isBlank(string $html): bool
    {
        foreach (HtmlLexer::tokens($html) as $token) {
            $text = substr($html, $token['start'], $token['end'] - $token['start']);
            if ($token['type'] === 'text' ? trim($text, " \t\r\n\f") !== '' : !str_starts_with($text, '<!--')) {
                return false;
            }
        }

        return true;
    }
}
