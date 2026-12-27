<?php
namespace skeeks\siteblocks\page;

use skeeks\cms\models\CmsSite;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\html\BlockTag;
use skeeks\siteblocks\html\HtmlLexer;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\template\CheckResult;
use skeeks\siteblocks\template\Issue;

/** Советы автору шапки или подвала: публикации не мешают, но посетитель заметил бы. */
final class AreaAdvice
{
    /** Классы Bootstrap и темы: со сменой темы их вид пропадёт. sx-part-… — свои. */
    private const FOREIGN = '~^(?:row|container(?:-fluid)?|col(?:-[a-z0-9-]+)?|btn(?:-[a-z-]+)?|nav(?:bar)?(?:-[a-z-]+)|navbar|d-(?:none|flex|block|inline|grid|sm|md|lg|xl)[a-z-]*|list-inline(?:-item)?|input-group(?:-[a-z]+)?|form-control|[ug]-[a-z][\w-]*|sx-(?!part-)[\w-]+)$~D';

    /** @param list<BlockTag> $blocks */
    public function __construct(private readonly string $area, private readonly CheckResult $check, private readonly array $blocks, private readonly ViewStore $views, private readonly CmsSite $site) {}

    /** @return list<Issue> */
    public function issues(): array
    {
        $h1 = $home = false;
        $foreign = [];
        foreach ($this->check->samples as $sample) {
            foreach (HtmlLexer::tokens($sample) as $token) {
                if ($token['type'] !== 'open') {
                    continue;
                }
                $h1 = $h1 || $token['name'] === 'h1';
                foreach ($token['attributes'] as $attribute) {
                    if ($attribute['name'] === 'href' && $token['name'] === 'a') {
                        $home = $home || $attribute['value'] === '/';
                    } elseif ($attribute['name'] === 'class') {
                        foreach (Pcre::split('~[ \t\r\n\f]+~', $attribute['value']) as $class) {
                            Pcre::match(self::FOREIGN, $class) and $foreign[$class] = true;
                        }
                    }
                }
            }
        }
        $advice = [];
        $say = function (string $code, string $message) use (&$advice): void { $advice[] = new Issue($code, $message, 'item'); };
        $h1 and $say('area.h1', 'h1 — заголовок самой страницы, а '.($this->area === 'header' ? 'шапка' : 'подвал').' стоит на всех: возьмите обычный тег с классом');
        $foreign and $say('area.classes', 'Классы Bootstrap или темы: '.implode(', ', array_slice(array_keys($foreign), 0, 8)).'. Своя шапка их стили не подключает, а со сменой темы они пропадут: задайте вид своими классами в части css');
        if ($this->area === 'header') {
            $home || in_array('site.url', $this->check->uses, true) or $say('area.home', 'Нет ссылки на главную: <a href="{{ site.url }}">');
            array_filter($this->blocks, fn (BlockTag $tag) => ($tag->attributes['type'] ?? '') === 'menu') && !in_array('mobile-menu', $this->check->parts, true)
                and $say('area.menu', 'Есть меню, но нет меню для телефона: {% part "mobile-menu" %}. Шапка одна на все экраны, отдельную мобильную тема к ней не добавляет');
        }
        in_array('search', $this->check->parts, true) && !AreaPart::hasSearch() and $say('part.search', 'Поиска на сайте нет: часть «search» ничего не выведет');
        in_array('site.logo', array_map(fn ($use) => implode('.', array_slice(explode('.', $use), 0, 2)), $this->check->uses), true) && !$this->site->image_id
            and $say('area.logo', 'У сайта не загружена картинка: site.logo пустой. Логотип из настроек темы сюда не попадает');
        foreach ($this->blocks as $tag) {
            if (!isset($tag->attributes['view'], $tag->attributes['type'])) {
                continue;
            }
            try {
                $this->views->published($tag->attributes['view'], $tag->attributes['type']);
            } catch (BlockError $error) {
                $say($error->issueCode, $error->getMessage().': вместо блока будет запасной текст');
            }
        }

        return $advice;
    }
}
