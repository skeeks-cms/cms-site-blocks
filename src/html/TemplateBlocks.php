<?php
namespace skeeks\siteblocks\html;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\security\Executable;
use skeeks\siteblocks\template\TemplateError;

/**
 * Блоки внутри шаблона. Ищутся в тексте шаблона до показа, а не в готовом HTML: <sx-block>, попавший в название записи,
 * остаётся текстом. На время показа на месте блока стоит метка с числом, которого в данных быть не может.
 */
final class TemplateBlocks
{
    /**
     * @param list<BlockTag> $blocks
     * @param list<bool> $inForm стоит ли блок внутри <form> этого шаблона
     */
    private function __construct(public readonly string $source, public readonly array $blocks, private readonly string $mark, public readonly array $inForm = []) {}

    /** @param string $mark случайное для каждого запроса */
    public static function extract(string $source, string $mark): self
    {
        if (stripos($source, '<'.AuthorHtml::TAG) === false) {
            return new self($source, [], $mark);
        }
        // Теги шаблона закрываются заглушкой той же длины: кавычки и «>» внутри них — не HTML.
        $masked = self::masked($source);
        $tags = $inForm = [];
        $open = null;
        $form = false;
        foreach (HtmlLexer::tokens($masked) as $token) {
            if (($token['name'] ?? '') === 'form') {
                $form = $token['type'] === 'open';
            }
            if (($token['name'] ?? '') !== AuthorHtml::TAG || !$token['complete']) {
                continue;
            }
            if ($token['type'] === 'open') {
                $tags[] = [$token['start'], $token['end'], $token['end'], $token['end'], $token];
                $inForm[] = $form;
                $open = $token['selfClosing'] ? null : array_key_last($tags);
            } elseif ($open !== null) {
                $tags[$open][2] = $token['start'];
                $tags[$open][3] = $token['end'];
                $open = null;
            }
        }
        $result = '';
        $at = 0;
        $blocks = [];
        foreach ($tags as $i => [$start, $fallbackStart, $fallbackEnd, $end, $token]) {
            $text = substr($source, $start, $end - $start);
            if (Pcre::match('~\{[%{]~', $text)) {
                throw new TemplateError('block.dynamic', 'Параметры и запасной текст блока в шаблоне пишутся прямо, без {{ … }} и {% … %}', substr_count($source, "\n", 0, $start) + 1);
            }
            $fallback = AuthorHtml::withoutReserved(substr($source, $fallbackStart, $fallbackEnd - $fallbackStart));
            // Проверка шаблона на месте блока видит метку, а посетитель, если блок не показан, — этот текст.
            if ($code = Executable::added('', $fallback)) {
                throw new TemplateError('block.fallback', 'Запасной текст блока в шаблоне не может выполнять код или обрываться на «<»: '.mb_substr(mb_scrub($code[0]), 0, 80), substr_count($source, "\n", 0, $start) + 1);
            }
            $attributes = [];
            foreach ($token['attributes'] as $attribute) {
                $attributes[$attribute['name']] ??= html_entity_decode($attribute['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $blocks[] = new BlockTag($attributes, $fallback, substr($source, $start, $fallbackStart - $start));
            // Переводы строк остаются: ошибки ниже должны указывать на свою строку.
            $result .= substr($source, $at, $start - $at)."<sx-$mark-$i".str_repeat("\n", substr_count($text, "\n"))."></sx-$mark-$i>";
            $at = $end;
        }

        return new self($result.substr($source, $at), $blocks, $mark, $inForm);
    }

    /** Теги шаблона — заглушкой той же длины. Незакрытый остаётся как есть, и дальше такой же больше не ищется. */
    private static function masked(string $source): string
    {
        $result = '';
        $at = $from = 0;
        $open = ['%' => true, '{' => true];
        while (($at = strpos($source, '{', $at)) !== false) {
            $kind = $source[$at + 1] ?? '';
            $end = $open[$kind] ?? false ? strpos($source, $kind === '%' ? '%}' : '}}', $at + 2) : false;
            if ($end === false) {
                isset($open[$kind]) and $open[$kind] = false;
                $at++;
                continue;
            }
            $result .= substr($source, $from, $at - $from).str_repeat($kind === '%' ? ' ' : '_', $end + 2 - $at);
            $from = $at = $end + 2;
        }

        return $result.substr($source, $from);
    }

    /** Готовый HTML => куски и блоки по порядку. */
    public function split(string $html): array
    {
        if (!$this->blocks) {
            return $html === '' ? [] : [$html];
        }
        $parts = [];
        foreach (Pcre::split("~<sx-{$this->mark}-(\\d+)\\s*></sx-{$this->mark}-\\d+>~", $html, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            if ($i % 2) {
                $parts[] = $this->blocks[(int) $part];
            } elseif ($part !== '') {
                $parts[] = $part;
            }
        }

        return $parts;
    }
}
