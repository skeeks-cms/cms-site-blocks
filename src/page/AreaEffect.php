<?php
namespace skeeks\siteblocks\page;

use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\source\ContentRecords;
use skeeks\siteblocks\source\SectionRecords;
use skeeks\siteblocks\source\SourceContext;
use yii\helpers\Url;

/** Где сменятся шапка и подвал и на каких страницах это посмотреть: сравниваются два состояния сайта, до и после. Сами страницы не показываются. */
final class AreaEffect
{
    /** Разделов, среди которых ищется страница для просмотра. */
    private const CANDIDATES = 300;

    private readonly SourceContext $context;
    /** @var array<int, CmsTree>|null */
    private ?array $trees = null;

    private function __construct(private readonly ViewStore $before, private readonly ViewStore $after, private readonly CmsSite $site)
    {
        $this->context = new SourceContext($site, new BlockCache(new \yii\caching\ArrayCache, 60));
    }

    /**
     * @return array{changes: list<array{area: string, where: string, section: ?string, except: list<string>, view: ?string, published_view: ?string}>, look: list<array{why: string, object: ?string, id: ?int, name: ?string, url: string}>}|null null — шапку и подвал это не меняет
     */
    public static function of(ViewStore $before, ViewStore $after, CmsSite $site): ?array
    {
        $scopes = [];
        foreach ([$before, $after] as $store) {
            foreach ($store->places()->all() as $row) {
                $area = $row['on'] ? PlaceStore::areaOf($row) : null;
                $area === null or $scopes[$area][$row['scope_id']] = true;
            }
        }
        if (!$scopes) {
            return null;
        }
        $self = new self($before, $after, $site);
        $changes = $look = [];
        foreach (array_intersect_key(PlaceStore::AREAS, $scopes) as $area => $name) {
            ksort($scopes[$area]);
            foreach (array_keys($scopes[$area]) as $treeId) {
                $self->scope($area, $treeId, array_keys($scopes[$area]), $changes, $look);
            }
        }

        return $changes ? ['changes' => $changes, 'look' => array_values($look)] : null;
    }

    /** @param list<int> $scopes разделы, у которых было или будет своё место этой области */
    private function scope(string $area, int $treeId, array $scopes, array &$changes, array &$look): void
    {
        $tree = $treeId ? CmsTree::findOne(['id' => $treeId, 'cms_site_id' => $this->site->id]) : null;
        if ($treeId && !$tree) {
            return; // раздел удалили, а место осталось
        }
        [$was, $will] = [$this->before->places()->areaResolver($area), $this->after->places()->areaResolver($area)];
        $above = PlaceStore::above($tree);
        [$old, $new] = [$was($above), $will($above)];
        if ($this->before->fingerprint($old) === $this->after->fingerprint($new)) {
            return;
        }
        $works = fn (?array $view) => $view && $view['active'] && $view['version'] ? $view['code'] : null;
        // Разделы внутри, у которых останется своё: там ничего не поменяется.
        $own = array_values(array_filter($scopes, fn ($id) => $id && $id !== $treeId && $this->after->places()->hasOwn($area, $id)));
        $inside = $own ? CmsTree::find()->andWhere(['id' => $own, 'cms_site_id' => $this->site->id])->all() : [];
        $inside = array_values(array_filter($inside, fn ($other) => !$tree || in_array($treeId, PlaceStore::above($other), true)));
        $changes[] = ['area' => $area, 'where' => $tree ? "раздел «{$tree->name}» с подразделами" : 'весь сайт', 'section' => $tree ? (string) $tree->dir : null,
            'except' => array_map(fn ($other) => (string) $other->name, $inside), 'view' => $works($new), 'published_view' => $works($old)];
        $this->look($treeId, $tree, array_map(fn ($other) => (int) $other->id, $inside), $look);
    }

    /**
     * Главная, внутренняя страница, страница записи и страница без раздела; у раздела — он сам, подраздел и запись в нём.
     *
     * @param list<int> $except разделы внутри со своей шапкой
     */
    private function look(int $treeId, ?CmsTree $tree, array $except, array &$look): void
    {
        $add = function (string $why, CmsTree|CmsContentElement|null $record) use (&$look): void {
            if ($record) {
                $object = $record instanceof CmsTree ? 'cms_tree' : 'cms_content_element';
                $look["$object:{$record->id}"] ??= ['why' => $why, 'object' => $object, 'id' => (int) $record->id, 'name' => (string) $record->name, 'url' => (string) $record->getUrl(true)];
            }
        };
        $this->trees ??= SectionRecords::visible($this->context)->andWhere(['>', 'level', 0])->andWhere(['or', ['redirect' => null], ['redirect' => '']])->andWhere(['redirect_tree_id' => null])
            ->orderBy(['level' => SORT_ASC, 'priority' => SORT_ASC, 'id' => SORT_ASC])->limit(self::CANDIDATES)->indexBy('id')->all();
        $fits = array_filter($this->trees, function ($candidate) use ($treeId, $except) {
            $above = PlaceStore::above($candidate);

            return (!$treeId || in_array($treeId, $above, true)) && !array_intersect($except, $above);
        });
        if ($tree) {
            $tree->active === 'Y' and $add('сам раздел', $tree);
            $add('подраздел', array_values(array_filter($fits, fn ($candidate) => (int) $candidate->id !== $treeId))[0] ?? null);
        } else {
            $add('главная', $this->site->rootCmsTree);
            $add('внутренняя страница', array_values($fits)[0] ?? null);
        }
        $table = CmsContentElement::tableName();
        // У товаров страницы есть всегда, даже если у их вида содержимого это не отмечено.
        $contents = CmsContent::find()->select(['base_role', 'id'])->andWhere(['or', ['is_have_page' => 1], ['base_role' => CmsContent::ROLE_PRODUCTS]])->indexBy('id')->column();
        $record = $fits && $contents ? ContentRecords::visible(CmsContentElement::find(), $this->context, null)->andWhere(["$table.tree_id" => array_keys($fits), "$table.content_id" => array_keys($contents)])->orderBy(["$table.id" => SORT_DESC])->limit(1)->one() : null;
        $add($record && $contents[$record->content_id] === CmsContent::ROLE_PRODUCTS ? 'страница товара' : 'страница записи', $record);
        if (!$tree) {
            $isSearch = AreaPart::hasSearch();
            $look['none'] ??= ['why' => $isSearch ? 'страница без раздела: поиск' : 'страница без раздела: вход', 'object' => null, 'id' => null, 'name' => null, 'url' => Url::to([$isSearch ? '/cmsSearch/result/index' : '/cms/auth/login'], true)];
        }
    }
}
