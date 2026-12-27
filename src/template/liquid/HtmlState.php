<?php
namespace skeeks\siteblocks\template\liquid;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\template\TemplateError;

/**
 * Где мы сейчас в HTML шаблона. Неизменяемое состояние: по ветвям условий идут копии,
 * после ветвления состояния обязаны совпасть.
 *
 * Правило одно: чего разборщик не понимает так же, как браузер, того в шаблоне нет.
 */
final class HtmlState
{
    /**
     * text    текст между тегами
     * lt      сразу после «<»
     * tag     внутри тега, можно начинать атрибут
     * sep     внутри тега, дальше обязателен разделитель
     * value   ждём значение после «=»
     * dq, sq  значение в кавычках
     * uq      значение без кавычек
     */
    private const URL_ATTRIBUTE = '~(^|[-:_])(href|src|srcset|url|action|formaction|poster|background|cite|data|ping|manifest|codebase|longdesc|usemap)$~';

    /** Выполняют код, меняют страницу целиком или читаются браузером не как обычный HTML. */
    private const FORBIDDEN_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet', 'base', 'meta', 'link', 'frame', 'frameset',
        'noscript', 'noembed', 'noframes', 'template', 'textarea', 'title', 'xmp', 'plaintext', 'listing',
        'html', 'head', 'body', 'math', 'foreignobject', 'animate', 'animatetransform', 'animatemotion', 'set',
        'portal', 'fencedframe',
    ];

    public const SCHEMES = ['http', 'https', 'mailto', 'tel', 'sms', 'tg', 'viber', 'whatsapp'];

    private function __construct(
        public readonly string $mode = 'text',
        public readonly string $tag = '',
        public readonly string $attribute = '',
        /** none — не адрес; open — схема ещё не решена; after — перед этим был вывод; safe; closed — выводить нельзя */
        public readonly string $url = 'none',
        public readonly string $prefix = '',
    ) {}

    public static function text(): self
    {
        return new self;
    }

    public function isText(): bool
    {
        return $this->mode === 'text';
    }

    /** Совпадение состояний двух ветвей; null — ветви оставляют HTML в разных местах. */
    public function join(self $other): ?self
    {
        if ($this == $other) {
            return $this;
        }
        // <a {% if x %}hidden{% endif %} href> — после имени атрибута нужен разделитель
        if (in_array($this->mode, ['tag', 'sep'], true) && in_array($other->mode, ['tag', 'sep'], true) && $this->tag === $other->tag) {
            return new self('sep', $this->tag);
        }
        // href="{% if a %}{{ url }}{% else %}/x{% endif %}" — берём строгое состояние: дальше ни вывода, ни двоеточия.
        // Недописанную сущность (&#) через ветвление не переносим: разобрать её потом нельзя.
        if ($this->mode === $other->mode && $this->tag === $other->tag && $this->attribute === $other->attribute
            && !in_array('closed', [$this->url, $other->url], true) && !str_contains($this->prefix.$other->prefix, '&')) {
            return new self($this->mode, $this->tag, $this->attribute, 'after');
        }

        return null;
    }

    /**
     * Готовый текст шаблона.
     *
     * @param \Closure(TemplateError): void|null $report проверка собирает все ошибки: после каждой разбор идёт со следующего тега
     */
    public function feed(string $text, ?int $line, ?\Closure $report = null): self
    {
        $state = $this;
        $length = strlen($text);
        $i = 0;
        while ($i < $length) {
            try {
                [$state, $i] = $state->step($text, $i, $line);
            } catch (TemplateError $error) {
                // Узел текста начинается своей строкой, а ошибка может быть на сто строк ниже.
                $error->lineNumber = $line === null ? null : $line + substr_count($text, "\n", 0, $i);
                if (!$report) {
                    throw $error;
                }
                $report($error);
                // Содержимое script и style — не HTML: разбирать его значит придумывать ошибки.
                $from = Pcre::match('~\G(script|style)\b~i', $text, $m, 0, $i) ? (stripos($text, '</'.$m[1], $i) ?: $i) : $i;
                $end = strpos($text, '>', $from);
                $state = new self;
                $i = $end === false ? $length : $end + 1;
            }
        }

        return $state;
    }

    /** @return array{0: self, 1: int} состояние и место после одного шага */
    private function step(string $text, int $i, ?int $line): array
    {
        $state = $this;
        $length = strlen($text);
        switch ($state->mode) {
            case 'text':
                $i += strcspn($text, '<', $i);
                if ($i < $length) {
                    $i++;
                    $state = new self('lt');
                }
                break;

            case 'lt':
                if (!Pcre::match('~\G(/?)([a-zA-Z][a-zA-Z0-9-]*)(?=[ \t\r\n\f/>]|\z)~', $text, $m, 0, $i)) {
                    if (substr($text, $i, 3) === '!--') {
                        // Целиком в одном куске: разрезанный тегами шаблона комментарий браузер закрыл бы в другом месте.
                        if (!Pcre::match('~\G!--(?!-?>)((?!--!?>).)*-->~s', $text, $m, 0, $i)) {
                            throw self::error('html.comment', 'Комментарий HTML не закрыт или внутри него есть вывод или тег шаблона; для заметок есть {% comment %}', $line);
                        }
                        $i += strlen($m[0]);
                        $state = new self;
                        break;
                    }
                    if (Pcre::match('~[a-zA-Z/!?]~', $text[$i])) {
                        throw self::error('html.syntax', 'Непонятный тег «<'.mb_substr(mb_scrub(substr($text, $i, 24)), 0, 12).'»: имя тега пишется целиком', $line);
                    }
                    $state = new self;
                    break;
                }
                $i += strlen($m[0]);
                $name = strtolower($m[2]);
                if (in_array($name, self::FORBIDDEN_TAGS, true)) {
                    throw self::error('html.tag', "Тег <$name> в шаблоне не ставится".($name === 'script' || $name === 'style' ? ': для CSS и JS у шаблона есть отдельные поля' : ''), $line);
                }
                if ($m[1] === '/') {
                    $i += strspn($text, " \t\r\n\f", $i);
                    if (($text[$i] ?? '') !== '>') {
                        throw self::error('html.syntax', "Закрывающий тег </$name> не закончен", $line);
                    }
                    $i++;
                    $state = new self;
                    break;
                }
                $state = new self('sep', $name);
                break;

            case 'sep':
            case 'tag':
                $spaces = strspn($text, " \t\r\n\f/", $i);
                if ($spaces > 0) {
                    $i += $spaces;
                    $state = new self('tag', $state->tag);
                    break;
                }
                if ($text[$i] === '>') {
                    $i++;
                    $state = new self;
                    break;
                }
                if ($state->mode === 'sep') {
                    throw self::error('html.syntax', "В теге <{$state->tag}> не хватает пробела между атрибутами", $line);
                }
                if (!Pcre::match('~\G[a-zA-Z_:@][a-zA-Z0-9_:.@-]*~', $text, $m, 0, $i)) {
                    throw self::error('html.syntax', "Непонятный атрибут в теге <{$state->tag}>", $line);
                }
                $i += strlen($m[0]);
                $attribute = strtolower($m[0]);
                if (str_starts_with($attribute, 'on') || $attribute === 'srcdoc' || $attribute[0] === '@' || $attribute[0] === ':') {
                    throw self::error('html.handler', "Атрибут $attribute выполняет код, в шаблоне он не ставится", $line);
                }
                if (($text[$i] ?? '') !== '=') {
                    $state = new self('sep', $state->tag);
                    break;
                }
                $i++;
                $state = new self('value', $state->tag, $attribute, Pcre::match(self::URL_ATTRIBUTE, $attribute) ? 'open' : 'none');
                break;

            case 'value':
                $quote = $text[$i];
                if ($quote === '"' || $quote === "'") {
                    $i++;
                    $state = $state->with($quote === '"' ? 'dq' : 'sq');
                    break;
                }
                if (str_contains(" \t\r\n\f>", $quote)) {
                    throw self::error('html.syntax', "У атрибута {$state->attribute} нет значения", $line);
                }
                $state = $state->with('uq');
                break;

            case 'dq':
            case 'sq':
            case 'uq':
                $size = strcspn($text, $state->mode === 'dq' ? '"' : ($state->mode === 'sq' ? "'" : " \t\r\n\f>"), $i);
                if ($size > 0) {
                    // Блок внутри значения атрибута разорвал бы тег: на его место встаёт готовый HTML.
                    if (stripos(substr($text, $i, $size), '<sx-') !== false) {
                        throw self::error('block.place', "Блок ставится между тегами, а не в атрибут {$state->attribute}", $line);
                    }
                    $state = $state->urlPart(substr($text, $i, $size), $line);
                    $i += $size;
                }
                if ($i < $length) {
                    $i += $state->mode === 'uq' ? 0 : 1;
                    $state = new self('sep', $state->tag);
                }
                break;
        }

        return [$state, $i];
    }

    /**
     * Вывод значения в этом месте.
     *
     * @return array{0: string, 1: self} вид места (text, attribute, url) и состояние после вывода
     */
    public function output(?int $line): array
    {
        if ($this->mode === 'text') {
            return ['text', $this];
        }
        if ($this->mode === 'dq' || $this->mode === 'sq') {
            if ($this->attribute === 'style') {
                throw self::error('output.style', 'Значение в атрибуте style не выводится: используйте класс', $line);
            }
            if (str_starts_with($this->tag, 'sx-')) {
                throw self::error('output.block', "Значение в параметрах <{$this->tag}> не выводится", $line);
            }
            if ($this->url === 'none') {
                return ['attribute', $this];
            }
            if (str_ends_with($this->attribute, 'srcset')) {
                return ['url', $this];
            }
            if ($this->url === 'safe') {
                return ['attribute', $this];
            }
            if ($this->url === 'open' && $this->prefix === '') {
                return ['url', new self($this->mode, $this->tag, $this->attribute, 'after')];
            }
            throw self::error('output.url', "Адрес в {$this->attribute} нельзя склеивать из кусков до первого «/», «?» или «#»", $line);
        }

        throw match ($this->mode) {
            'uq', 'value' => self::error('output.unquoted', "Значение атрибута {$this->attribute} ставится в кавычки", $line),
            default => self::error('output.tag', 'Имя тега или атрибута из значения не собирается', $line),
        };
    }

    private function with(string $mode): self
    {
        return new self($mode, $this->tag, $this->attribute, $this->url, $this->prefix);
    }

    private function urlPart(string $part, ?int $line): self
    {
        if (!in_array($this->url, ['open', 'after'], true) || str_ends_with($this->attribute, 'srcset')) {
            return $this;
        }
        $prefix = $this->prefix.$part;
        // Как браузер: числовая сущность действует и без «;», а недописанную в конце куска ещё могут дописать.
        $text = Pcre::replace(['~&[#a-z0-9]*$~i', '~&#(x[0-9a-f]+|[0-9]+);?~i'], ['', '&#$1;'], $prefix);
        $plain = Pcre::replace('~[\x00-\x20]+~', '', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $stop = strcspn($plain, ':/?#');
        $sign = $plain[$stop] ?? '';
        if ($sign === '') {
            return new self($this->mode, $this->tag, $this->attribute, $this->url, $prefix);
        }
        if ($sign !== ':') {
            return new self($this->mode, $this->tag, $this->attribute, 'safe');
        }
        $scheme = strtolower(substr($plain, 0, $stop));
        if ($this->url === 'open' && in_array($scheme, self::SCHEMES, true)) {
            return new self($this->mode, $this->tag, $this->attribute, 'safe');
        }
        if ($this->url === 'open' && $scheme === 'data' && $this->tag === 'img' && Pcre::match('~^data:image/(png|gif|jpeg|webp)[;,]~i', $plain)) {
            return new self($this->mode, $this->tag, $this->attribute, 'closed', 'data');
        }
        throw self::error('html.url', "Недопустимый адрес в {$this->attribute}: «".mb_substr($plain, 0, 30).'»', $line);
    }

    private static function error(string $code, string $message, ?int $line): TemplateError
    {
        return new TemplateError($code, $message, $line);
    }
}
