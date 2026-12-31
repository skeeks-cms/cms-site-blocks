<?php
namespace skeeks\siteblocks\page;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\template\RenderHost;
use skeeks\siteblocks\template\TemplateError;

/**
 * Показ шаблона страницы, шапки или подвала. На месте готовой части в выводе движка стоит метка со случайным числом запроса: сама часть подставляется потом, и её HTML
 * шаблон ни прочитать, ни изменить не может.
 */
final class PageHost implements RenderHost
{
    /** @var list<array{0: string, 1: array<string, string|bool>}> часть и её параметры, по порядку в шаблоне */
    private array $parts = [];

    public function __construct(private readonly RenderHost $host, private readonly string $mark) {}

    public function thumb(array $image, int $width, int $height, ?string $crop = null): string
    {
        return $this->host->thumb($image, $width, $height, $crop);
    }

    public function element(string $name, array $record, array $args): string
    {
        if ($name !== 'part') {
            return $this->host->element($name, $record, $args);
        }
        $part = $args['name'];
        if (in_array($part, array_column($this->parts, 0), true) && !isset(MoreParts::all()[$part])) {
            throw new TemplateError('part.twice', "Готовая часть «{$part}» стоит на странице один раз");
        }
        $this->parts[] = [$part, array_diff_key($args, ['name' => 1])];
        $tag = "sx-{$this->mark}-part-".array_key_last($this->parts);

        return "<$tag></$tag>";
    }

    /** @return list<array{0: string, 1: array<string, string|bool>}> какие части вывел шаблон */
    public function parts(): array
    {
        return $this->parts;
    }

    /** @return list<string|PagePart> куски HTML и готовые части по порядку */
    public function split(string $html): array
    {
        $pieces = [];
        foreach ($this->parts ? Pcre::split("~<sx-{$this->mark}-part-(\d+)></sx-{$this->mark}-part-\\1>~", $html, -1, PREG_SPLIT_DELIM_CAPTURE) : [$html] as $i => $piece) {
            $pieces[] = $i % 2 ? new PagePart(...$this->parts[(int) $piece]) : $piece;
        }

        return $pieces;
    }
}
