<?php
namespace skeeks\siteblocks\services;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\html\AuthorHtml;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\template\FragmentSource;
use skeeks\siteblocks\template\Template;
use skeeks\siteblocks\template\TemplateError;
use skeeks\siteblocks\template\Type;

/** Фрагменты одного сайта: опубликованные и включённые. Тексты читаются пачкой на каждый уровень вложенности. */
final class SiteFragments implements FragmentSource
{
    public const TYPES = ['string', 'int', 'float', 'bool', 'date', 'url', 'html', 'image'];
    private const MAX_PARAMS = 20;

    /** @var array<string, Template> */
    private array $templates = [];
    /** @var array<string, string> код => стили */
    private array $css = [];
    /** @var array<string, string> код => скрипт */
    private array $js = [];

    /**
     * @param array<string, array{id: int, version: int}> $pointers опубликованные фрагменты сайта
     * @param array<string, array{text: string, params: array<string, string>}> $drafts вместо опубликованных: так проверяется новая редакция
     */
    public function __construct(private readonly SiteBlocks $blocks, private readonly array $pointers, private readonly SourceContext $context, private readonly array $drafts = []) {}

    /** Читает фрагменты, названные в текстах, и те, что названы в них самих. */
    public function preload(string ...$sources): void
    {
        $sources = [...$sources, ...array_column($this->drafts, 'text')];
        for ($level = 0; $sources && $level < 6; $level++) {
            $wanted = [];
            foreach ($sources as $source) {
                foreach (self::named($source) as $code) {
                    if (!isset($this->templates[$code]) && isset($this->pointers[$code]) && !isset($this->drafts[$code])) {
                        $wanted[$this->pointers[$code]['version']] = $code;
                    }
                }
            }
            $sources = [];
            foreach ($wanted ? CmsSiteViewVersion::find()->andWhere(['id' => array_keys($wanted)])->all() : [] as $version) {
                $code = $wanted[(int) $version->id];
                $sources[] = $this->put($code, (string) $version->item_html, $version->fragmentParams(), (string) $version->css, (string) $version->js);
            }
        }
    }

    public function find(string $code): ?Template
    {
        if (!isset($this->templates[$code])) {
            if (isset($this->drafts[$code])) {
                $this->put($code, $this->drafts[$code]['text'], $this->drafts[$code]['params'], '');
            } elseif (isset($this->pointers[$code])) {
                $this->preload('{% render "'.$code.'" %}');
            }
        }
        $template = $this->templates[$code] ?? null;
        if ($template && stripos($template->source, '<'.AuthorHtml::TAG) !== false) {
            throw new TemplateError('fragment.block', "Во фрагменте «{$code}» стоит блок: блоки ставятся в шаблоне, а во фрагмент передают готовые значения");
        }

        return $template;
    }

    public function js(string $code): string
    {
        return $this->js[$code] ?? '';
    }

    public function css(string $code): string
    {
        return $this->css[$code] ?? '';
    }

    /**
     * Имена по тексту: чтобы прочитать фрагменты пачкой или когда шаблон не разбирается. Точный ответ — CheckResult::$fragments.
     *
     * @return list<string>
     */
    public static function named(string $source): array
    {
        Pcre::matchAll('~\{%-?\s*render\s*["\']([a-z0-9][a-z0-9_-]{0,63})["\']~', $source, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * Виды параметров: string, int, float, bool, date, url, html, image или источник — тогда это его запись: content, content=dealers, section.
     * «[]» на конце — список, «?» — можно не передавать.
     *
     * @param array<string, string> $params
     * @return array<string, Type>
     */
    public static function types(array $params, SiteBlocks $blocks, SourceContext $context): array
    {
        if (count($params) > self::MAX_PARAMS) {
            throw new TemplateError('fragment.params', 'У фрагмента не больше '.self::MAX_PARAMS.' параметров');
        }
        $types = [];
        foreach ($params as $name => $kind) {
            if (!is_string($kind) || !Pcre::match('~^[a-z][a-z0-9_]{0,39}$~D', (string) $name) || in_array($name, ['forloop', 'tablerowloop', 'self'], true)) {
                throw new TemplateError('fragment.params', "Параметр фрагмента «{$name}»: имя — строчные латинские буквы, цифры и «_», значение — вид");
            }
            if (!Pcre::match('~^([a-z][a-z0-9_-]*)(?:=([\w-]+))?(\[\])?(\?)?$~D', $kind, $m)) {
                throw new TemplateError('fragment.params', "Параметр фрагмента «{$name}»: непонятный вид «{$kind}»");
            }
            if (in_array($m[1], self::TYPES, true) && ($m[2] ?? '') === '') {
                $type = Type::{$m[1]}();
            } elseif (in_array($m[1], $blocks->sourceCodes(), true)) {
                $type = $blocks->source($m[1])->type(($m[2] ?? '') === '' ? null : [$m[1] => $m[2]], $context);
            } else {
                throw new TemplateError('fragment.params', "Параметр фрагмента «{$name}»: вида «{$kind}» нет, есть: ".implode(', ', [...self::TYPES, ...$blocks->sourceCodes()]));
            }
            $type = ($m[3] ?? '') === '' ? $type : Type::list($type);
            $types[$name] = ($m[4] ?? '') === '' ? $type : $type->optional();
        }

        return $types;
    }

    private function put(string $code, string $text, array $params, string $css, string $js = ''): string
    {
        $this->templates[$code] = new Template($code, $text, self::types($params, $this->blocks, $this->context));
        $this->css[$code] = $css;
        $this->js[$code] = $js;

        return $text;
    }
}
