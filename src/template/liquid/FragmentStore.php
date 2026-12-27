<?php
namespace skeeks\siteblocks\template\liquid;

use skeeks\siteblocks\Pcre;
use Keepsuit\Liquid\Contracts\LiquidFileSystem;
use skeeks\siteblocks\template\FragmentSource;
use skeeks\siteblocks\template\Limits;
use skeeks\siteblocks\template\Template;
use skeeks\siteblocks\template\TemplateError;

/** Единственный путь тега render к другим шаблонам: фрагменты этого же сайта, файлов нет. */
final class FragmentStore implements LiquidFileSystem
{
    /** @var array<string, Template> */
    private array $read = [];

    public function __construct(private readonly FragmentSource $source, private readonly Limits $limits) {}

    public function readTemplateFile(string $templateName): string
    {
        // Разобранный фрагмент движок берёт из памяти. Второе чтение значит, что первое ещё не закончено.
        if (isset($this->read[$templateName])) {
            unset($this->read[$templateName]);
            throw new TemplateError('fragment.loop', "Фрагмент «{$templateName}» вставляет сам себя");
        }
        if (count($this->read) >= $this->limits->fragments) {
            throw new TemplateError('fragment.count', "Больше {$this->limits->fragments} разных фрагментов");
        }
        $fragment = Pcre::match('~^[a-z0-9][a-z0-9_-]{0,63}$~', $templateName) ? $this->source->find($templateName) : null;
        if ($fragment === null) {
            throw new TemplateError('fragment.unknown', 'На сайте нет фрагмента «'.mb_substr($templateName, 0, 64).'»');
        }
        LiquidEngine::checkSource($fragment, $this->limits);
        $this->read[$templateName] = $fragment;

        return $fragment->source;
    }

    public function get(string $name): Template
    {
        return $this->read[$name];
    }
}
