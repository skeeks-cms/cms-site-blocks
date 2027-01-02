<?php
namespace skeeks\siteblocks\mcp;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\PcreError;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\models\CmsSiteChangeSet;
use skeeks\siteblocks\page\AreaEffect;
use skeeks\siteblocks\page\InsertEffect;
use skeeks\siteblocks\page\ListEffect;
use skeeks\siteblocks\page\PageEffect;
use skeeks\siteblocks\preview\PreviewLink;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\template\Issue;
use yii\base\UserException;

/** Общее у инструментов API: сайт запроса, права ключа, разбор параметров и предел размера ответа. */
abstract class Service
{
    /** Байт текста в одном ответе. */
    public const MAX_TEXT = 131072;

    /** Отказ базы — в журнал. Наружу текст SQL не выходит: в нём таблицы, значения и чужие тексты. */
    public static function guarded(callable $call): mixed
    {
        try {
            return $call();
        } catch (PcreError $error) {
            \Yii::warning($error, SiteBlocks::LOG);
            throw new BlockError('text.parse', 'Текст слишком большой или записан так, что разобрать его не удалось. Ничего не изменено: упростите или разделите его');
        } catch (\yii\db\Exception $error) {
            \Yii::error($error, SiteBlocks::LOG);
            throw in_array((int) ($error->errorInfo[1] ?? 0), [1062, 1205, 1213], true)
                ? new BlockError('busy', 'Это же сейчас меняет кто-то ещё. Ничего не изменено: прочитайте заново и повторите')
                : new BlockError('database', 'База данных не выполнила запрос, подробности в журнале сайта');
        }
    }

    protected function blocks(): SiteBlocks
    {
        return \Yii::$app->get('siteBlocks');
    }

    /** Только сайт, по адресу которого пришёл запрос: чужой недоступен и на чтение. */
    protected function site(array $arguments = []): CmsSite
    {
        $site = \Yii::$app->skeeks->site ?? throw new UserException('Сайт не определён');
        if (isset($arguments['cms_site_id']) && (int) $arguments['cms_site_id'] !== (int) $site->id) {
            throw new UserException("Шаблоны и наборы работают только с сайтом, к которому обращён запрос: «{$site->name}» (#{$site->id}). Для другого сайта обратитесь по его адресу");
        }

        return $site;
    }

    protected function access(): Access
    {
        return Access::current();
    }

    /** Скрипт шаблона и общий скрипт сохраняет и ставит на сайт только тот, у кого есть право на скрипты. */
    protected function scriptGuard(): \Closure
    {
        return function (string $was, string $new): void {
            if (trim($new) !== '' && $new !== $was) {
                $this->access()->assert(ChangeSets::SCRIPT, 'скрипт добавляется или меняется');
            }
        };
    }

    private function mcp(): ?\skeeks\cms\mcp\McpComponent
    {
        $mcp = \Yii::$app->get('cmsMcp', false);

        return $mcp instanceof \skeeks\cms\mcp\McpComponent ? $mcp : null;
    }

    protected function sets(): ChangeSets
    {
        return new ChangeSets($this->blocks(), (int) $this->site()->id, $this->access(), $this->client());
    }

    protected function client(): string
    {
        return mb_substr((string) $this->mcp()?->getCurrentClientName(), 0, 128);
    }

    protected function assertUser(): void
    {
        if (!\Yii::$app->user->id) {
            throw new UserException('OAuth CMS user is required.');
        }
    }

    /** Лишний параметр — опечатка или чужое ожидание: молча пропустить его нельзя. @param list<string> $known */
    protected function only(array $arguments, array $known): void
    {
        $unknown = array_diff(array_map('strval', array_keys($arguments)), $known);
        if ($unknown) {
            throw new UserException('Нет таких параметров: '.implode(', ', array_map(fn ($name) => mb_substr(mb_scrub($name), 0, 64), $unknown)).'. Есть: '.implode(', ', $known).'. Ничего не изменено');
        }
    }

    protected function text(array $arguments, string $name, bool $required = false): ?string
    {
        $value = $arguments[$name] ?? null;
        if ($value === null || $value === '') {
            return $required ? throw new UserException("Нужен параметр $name") : null;
        }

        return is_string($value) ? $value : throw new UserException("$name — строка");
    }

    protected function number(array $arguments, string $name, bool $required = false): ?int
    {
        $value = $arguments[$name] ?? null;
        if ($value === null) {
            return $required ? throw new UserException("Нужен параметр $name") : null;
        }
        if (is_int($value) && $value >= 0 || is_string($value) && Pcre::match('~^\d{1,10}$~D', $value)) {
            return (int) $value;
        }
        throw new UserException("$name — целое число");
    }

    /** Имя => строка: параметры блока, части шаблона, параметры фрагмента. @return array<string, string>|null */
    protected function map(array $arguments, string $name): ?array
    {
        $value = $arguments[$name] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_array($value) || ($value && array_is_list($value))) {
            throw new UserException("$name — объект вида {\"имя\": \"значение\"}");
        }
        $result = [];
        foreach ($value as $key => $item) {
            if ($item !== null && !is_scalar($item)) {
                throw new UserException("$name.$key — строка");
            }
            $result[(string) $key] = is_bool($item) ? ($item ? 'true' : 'false') : (string) $item;
        }

        return $result;
    }

    /** @return array{0: int, 1: int} */
    protected function page(array $arguments, int $default = 50): array
    {
        return [min(100, max(1, $this->number($arguments, 'limit') ?? $default)), $this->number($arguments, 'offset') ?? 0];
    }

    /**
     * Что увидят посетители: сколько записей поменяют вид, где сменятся шапка и подвал и на чём это посмотреть.
     *
     * @param CmsSiteChangeSet|null $set набор, который это меняет: тогда страницы для просмотра — сразу ссылками с его черновиками
     */
    protected function effect(SiteBlocks $before, SiteBlocks $after, ?CmsSiteChangeSet $set = null): array
    {
        $site = $this->site();
        $access = $this->access();
        $pages = PageEffect::of($before->views(), $after->views(), $site) ?? ['records' => 0];
        // Названия и адреса записей — их содержание: без права читать записи остаётся только число.
        if (!$access->has('cms.content.read')) {
            unset($pages['examples'], $pages['standard']['ids'], $pages['look']);
        }
        $areas = AreaEffect::of($before->views(), $after->views(), $site);
        $lists = ListEffect::of($after, $before->views(), $after->views(), $site);
        $inserts = InsertEffect::of($after, $before->views(), $after->views(), $site);
        $records = $pages['look'] ?? [];
        unset($pages['look']);
        if (!$areas && !$lists && !$inserts && !$records) {
            return ['pages' => $pages];
        }
        $rights = ['cms_tree' => 'cms.tree.read', 'cms_content_element' => 'cms.content.read'];
        $look = array_values(array_filter([...$records, ...($areas['look'] ?? []), ...($lists['look'] ?? []), ...($inserts['look'] ?? [])], fn ($page) => $page['object'] === null || $access->has($rights[$page['object']])));
        // На странице видно весь набор, поэтому подписанная ссылка — тому, кто вправе читать каждый его предмет.
        if ($set && !array_filter($set->items, fn ($item) => !$this->sets()->canRead($item))) {
            $look = array_map(fn ($page) => ['preview' => PreviewLink::sign($set, $page['url'])] + $page, $look);
        }
        // Место названо разделом: его код и название видны и в самом списке мест.
        return ['pages' => $pages] + ($areas ? ['areas' => $areas['changes']] : []) + ($lists ? ['lists' => $lists['changes']] : []) + ($inserts ? ['inserts' => $inserts['changes']] : []) + ['look' => $look];
    }

    /** @return CmsTree|CmsContentElement страница этого сайта, открытая посетителю */
    protected function record(string $object, int $id): CmsTree|CmsContentElement
    {
        $class = ['cms_tree' => CmsTree::class, 'cms_content_element' => CmsContentElement::class][$object] ?? throw new UserException('object: cms_tree, cms_content_element');
        $record = $class::findOne($id);
        if (!$record || (int) $record->cms_site_id !== (int) $this->site()->id) {
            throw new UserException("$object #$id: на этом сайте такого номера нет");
        }

        return $record;
    }

    /** @param iterable<Issue> $issues @return list<array> */
    protected static function issues(iterable $issues): array
    {
        $result = [];
        foreach ($issues as $issue) {
            $advice = Advice::for($issue->code);
            $result[] = ['code' => $issue->code, 'part' => ltrim($issue->template, '/'), 'line' => $issue->line, 'message' => $issue->message] + ($advice === null ? [] : ['advice' => $advice]);
        }

        return $result;
    }

    protected static function person(int|string|null $id): ?array
    {
        $user = $id ? \skeeks\cms\models\CmsUser::findOne((int) $id) : null;

        return $user ? ['id' => (int) $user->id, 'name' => (string) $user->shortDisplayName] : null;
    }

    /** Кусок текста по знакам, а не по байтам. @return array{text: string, size: int, next_offset?: int} */
    protected static function slice(string $text, int $offset, int $room = self::MAX_TEXT): array
    {
        $size = strlen($text);
        $piece = $room > 0 ? mb_strcut($text, min($offset, $size), $room, 'UTF-8') : '';
        $next = min($offset, $size) + strlen($piece);

        return ['text' => $piece, 'size' => $size] + ($next < $size ? ['next_offset' => $next] : []);
    }

    protected static function viewUnknown(string $code): BlockError
    {
        return new BlockError('view.unknown', 'На этом сайте нет шаблона «'.mb_substr(mb_scrub($code), 0, 64).'». Какие есть — cms_view_list');
    }
}
