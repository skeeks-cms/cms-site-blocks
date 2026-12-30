<?php
namespace skeeks\siteblocks\page;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\html\BlockTag;
use skeeks\siteblocks\html\HtmlLexer;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\source\MenuSource;
use skeeks\siteblocks\source\SectionRecords;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\template\CheckResult;
use skeeks\siteblocks\template\Issue;
use skeeks\siteblocks\theme\SiteLogos;
use yii\helpers\Url;

/** Советы автору шапки или подвала: публикации не мешают, но посетитель заметил бы. */
final class AreaAdvice
{
    /** Классы Bootstrap и темы: со сменой темы их вид пропадёт. sx-part-… — свои. */
    private const FOREIGN = '~^(?:row|container(?:-fluid)?|col(?:-[a-z0-9-]+)?|btn(?:-[a-z-]+)?|nav(?:bar)?(?:-[a-z-]+)|navbar|d-(?:none|flex|block|inline|grid|sm|md|lg|xl)[a-z-]*|list-inline(?:-item)?|input-group(?:-[a-z]+)?|form-control|[ug]-[a-z][\w-]*|sx-(?!part-)[\w-]+)$~D';

    /** Ссылка на политику: такое слово в её адресе или в её тексте. Страница бывает своей, поэтому признак широкий: лишнее молчание лучше ложного совета. */
    private const POLICY = '~legal|privacy|privat|policy|polit|konfid|confid|personal|persdan|gdpr|(?<![a-z])pdn?(?![a-z])|политик|конфиденц|персональн|приватн|обработк\w*\s+данных~iu';

    /** @param string $source текст шаблона @param list<BlockTag> $blocks */
    public function __construct(private readonly string $area, private readonly string $source, private readonly CheckResult $check, private readonly array $blocks, private readonly ViewStore $views, private readonly SourceContext $context) {}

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
            // Второй блок меню — почти всегда своё меню для телефона: лишнее молчание лучше ложного совета.
            count(array_filter($this->blocks, fn (BlockTag $tag) => ($tag->attributes['type'] ?? '') === 'menu')) === 1 && !in_array('mobile-menu', $this->check->parts, true)
                and $say('area.menu', 'Меню одно на все экраны: отдельную мобильную шапку тема не добавляет. Если на телефоне оно не сворачивается вашими css и js, поставьте готовую часть {% part "mobile-menu" %} или второй блок menu для телефона');
        }
        in_array('search', $this->check->parts, true) && !AreaPart::hasSearch() and $say('part.search', 'Поиска на сайте нет: часть «search» ничего не выведет');
        foreach ($this->check->partArgs as $name => $places) {
            $problem = MoreParts::problem((string) $name, $places[0], $this->context);
            $problem === null or $say("part.$name", "Часть «{$name}» сейчас ничего не выведет: $problem");
        }
        $logos = array_intersect(array_map(fn ($name) => "site.$name", SiteLogos::NAMES), array_map(fn ($use) => implode('.', array_slice(explode('.', $use), 0, 2)), $this->check->uses));
        $logos && array_diff_key(array_flip($logos), array_filter(array_combine(array_map(fn ($name) => "site.$name", SiteLogos::NAMES), SiteLogos::of($this->context))))
            and $say('area.logo', implode(' и ', $logos).': логотипа нет ни в настройках темы, ни у сайта (главная картинка). Загрузите его или выведите название: {% if site.logo %}…{% else %}{{ site.name }}{% endif %}');
        $this->area === 'footer' && !$this->hasPolicy()
            and $say('area.policy', 'Нет ссылки на политику конфиденциальности, а в подвале темы она есть. Штатные страницы сайта: '.Url::to(['/cms/legal/privacy-policy']).' и '.Url::to(['/cms/legal/personal-data']).'. Есть своя страница — поставьте ссылку на неё');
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

    /** Есть ли в подвале ссылка на политику: в самом шаблоне, во фрагменте или среди пунктов меню. */
    private function hasPolicy(): bool
    {
        foreach ($this->check->samples as $sample) {
            $link = null;
            foreach (HtmlLexer::tokens($sample) as $token) {
                if ($token['type'] === 'text' && $link !== null) {
                    $link .= substr($sample, $token['start'], $token['end'] - $token['start']);
                } elseif ($token['type'] === 'open' && $token['name'] === 'a') {
                    $link = implode(' ', array_map(fn ($attribute) => in_array($attribute['name'], ['href', 'title', 'aria-label'], true) ? $attribute['value'] : '', $token['attributes'])).' ';
                } elseif ($token['type'] === 'close' && $token['name'] === 'a') {
                    if (self::isPolicy((string) $link)) {
                        return true;
                    }
                    $link = null;
                }
            }
        }
        // Адрес или подпись ссылки, переданные во фрагмент: в образце вместо них «x».
        foreach (Pcre::split('~\{%-?~', $this->source) as $tag) {
            if (Pcre::match('~^\s*render\b(.*?)%\}~s', $tag, $m) && self::isPolicy($m[1])) {
                return true;
            }
        }
        foreach ($this->blocks as $tag) {
            $type = $tag->attributes['type'] ?? '';
            if ($type === 'menu' && $this->inMenu($tag)) {
                return true;
            }
            if ($type === 'section') { // какие разделы он выведет, решают отборы: есть такой раздел на сайте — верим, что он там
                foreach (SectionRecords::visible($this->context)->select(['name', 'dir'])->asArray()->each(500) as $row) {
                    if (self::isPolicy($row['name'].' '.$row['dir'])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function inMenu(BlockTag $tag): bool
    {
        try {
            $source = new MenuSource;
            $params = ['limit' => 60];
            foreach (array_intersect_key($tag->attributes, ['root' => 1, 'items' => 1]) as $name => $text) {
                $params[$name] = $source->params()[$name]->parse($name, $text);
            }

            return self::nested($source->load($params, new SourceContext($this->context->site, $this->context->cache, ['item.items'], $this->context->page))->items);
        } catch (BlockError) {
            return true; // меню не выводится: об этом скажет проверка, а о ссылке судить не по чему
        }
    }

    private static function nested(array $items): bool
    {
        foreach ($items as $item) {
            if (self::isPolicy($item['name'].' '.$item['url']) || self::nested($item['items'] ?? [])) {
                return true;
            }
        }

        return false;
    }

    private static function isPolicy(string $text): bool
    {
        return Pcre::match(self::POLICY, mb_scrub(html_entity_decode(rawurldecode($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
