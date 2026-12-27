<?php
namespace skeeks\siteblocks\section;

use skeeks\siteblocks\changes\ChangeError;
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\html\VisibleText;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\Pcre;

/**
 * Как разделить HTML страницы на секции: по внешним элементам с data-part, иначе по внешним элементам. Куски — точные отрезки текста:
 * склеенные обратно, они дают его же, байт в байт. Стили, скрипты и комментарии между элементами остаются приписанными к соседу.
 */
final class SectionSplit
{
    /** @var list<array{code: string, name: string, question: string|null, html: string, wrapped: bool}> */
    public array $pieces = [];

    private function __construct(public readonly string $by, public readonly string $text) {}

    /**
     * @param string $by auto, parts или tags
     * @param list<array{code?: string, name?: string, question?: string}> $names свои названия и коды, по порядку секций
     */
    public static function of(string $text, string $by = 'auto', array $names = []): self
    {
        $html = new SectionHtml($text);
        if ($html->error) {
            throw new ChangeError($html->error[0], "Текст страницы нельзя разделить, строка {$html->error[2]}: {$html->error[1]}. Исправьте его через cms_html_patch и повторите");
        }
        $own = array_filter($html->top, fn ($piece) => $piece['type'] === 'tag' && SectionHtml::attribute($piece, 'data-part') !== null);
        if ($by === 'parts' && !$own) {
            throw new ChangeError('split', 'На верхнем уровне страницы нет элементов с data-part. Разделить по внешним элементам — by=tags');
        }
        $split = new self($by === 'auto' ? ($own ? 'parts' : 'tags') : $by, $text);
        $split->cut($html);
        if (implode('', array_column($split->pieces, 'html')) !== $text) {
            throw new ChangeError('split', 'Склеенные обратно секции не дают прежний текст. Ничего не изменено, сообщите разработчику');
        }
        $split->name($names);

        return $split;
    }

    private function cut(SectionHtml $html): void
    {
        $starts = [];
        $open = false; // подряд стоящее без своего кода — одна секция
        foreach ($html->top as $i => $piece) {
            if ($html->isService($piece)) {
                continue;
            }
            $coded = $piece['type'] === 'tag' && SectionHtml::attribute($piece, 'data-part') !== null;
            $new = $this->by === 'tags' ? $piece['type'] !== 'text' || !$open : $coded || !$open;
            if ($new) {
                $starts[] = [$i, $piece];
            }
            $open = $this->by === 'tags' ? $piece['type'] === 'text' : !$coded;
        }
        if (!$starts) {
            throw new ChangeError('split', 'В тексте страницы нечего делить: в нём нет ни одного элемента');
        }
        $from = 0;
        foreach ($starts as $n => [$i]) {
            $end = strlen($this->text);
            if (isset($starts[$n + 1])) {
                // Приписка после элемента: пробелы — к нему, остальное вместе с тем, что за ним, — к следующему.
                $next = $starts[$n + 1][0];
                $end = $html->top[$next]['start'];
                for ($k = $i + 1; $k < $next; $k++) {
                    if ($html->isService($html->top[$k]) && $html->top[$k]['type'] !== 'text' && $this->isTail($html, $k, $next)) {
                        $end = $html->top[$k]['start'];
                        break;
                    }
                }
            }
            $this->pieces[] = ['code' => '', 'name' => '', 'question' => null, 'html' => substr($this->text, $from, $end - $from), 'wrapped' => false];
            $from = $end;
        }
    }

    /** От этого места до следующей секции — одни приписки. */
    private function isTail(SectionHtml $html, int $from, int $next): bool
    {
        for ($i = $from; $i < $next; $i++) {
            if (!$html->isService($html->top[$i])) {
                return false;
            }
        }

        return true;
    }

    /** @param list<array{code?: string, name?: string, question?: string}> $names */
    private function name(array $names): void
    {
        if (count($names) > count($this->pieces)) {
            throw new ChangeError('split', 'В sections названий '.count($names).', а секций выходит '.count($this->pieces));
        }
        $used = [];
        foreach ($this->pieces as $piece) { // коды из текста занимают место первыми
            $code = $this->ownCode($piece['html']);
            $code !== null and $used[$code] = true;
        }
        foreach ($this->pieces as $i => $piece) {
            $html = new SectionHtml($piece['html']);
            $own = $this->ownCode($piece['html']);
            $root = $html->root($own);
            $code = $names[$i]['code'] ?? $own;
            if ($code === null) {
                $id = SectionHtml::attribute($root, 'id');
                $code = $id !== null && Pcre::match(CmsSiteSection::CODE, $id) && !isset($used[$id]) ? $id : null;
                for ($n = $i + 1; $code === null || isset($used[$code]) && $code !== $id; $n++) {
                    $code = isset($used["part-$n"]) ? null : "part-$n";
                }
            }
            $used[$code] = true;
            $heading = Pcre::match('~<(h[1-6])\b[^>]*>(.*?)</\1\s*>~is', $piece['html'], $m) ? mb_substr(VisibleText::of($m[2]), 0, 80) : '';
            $this->pieces[$i] = ['code' => (string) $code, 'name' => trim((string) ($names[$i]['name'] ?? '')) ?: ($heading !== '' ? $heading : 'Секция '.($i + 1)),
                'question' => $names[$i]['question'] ?? SectionHtml::attribute($root, 'data-common'), 'wrapped' => $root === null] + $piece;
        }
    }

    private function ownCode(string $html): ?string
    {
        foreach (($parsed = new SectionHtml($html))->top as $piece) {
            if (!$parsed->isService($piece)) {
                return $piece['type'] === 'tag' ? SectionHtml::attribute($piece, 'data-part') : null;
            }
        }

        return null;
    }

    /** Отпечаток показанного деления: сохраняется именно оно. */
    public function state(): string
    {
        return substr(hash('sha256', serialize([$this->text, array_map(fn ($piece) => [$piece['code'], $piece['name'], $piece['question'], strlen($piece['html'])], $this->pieces)])), 0, 32);
    }
}
