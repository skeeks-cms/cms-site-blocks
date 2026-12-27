<?php
namespace skeeks\siteblocks\page;

use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\source\ContentRecords;
use skeeks\siteblocks\source\SourceContext;

/**
 * Сколько страниц записей поменяют вид: сравниваются два состояния сайта, до и после. Считаются только записи, открытые посетителю.
 *
 * Страницы не показываются: сверяется, какой шаблон, какие фрагменты и карточки выйдут на каждой. Тексты читаются только чтобы узнать, у кого останется
 * штатная страница, и не дольше отведённого.
 */
final class PageEffect
{
    private const SECONDS = 4.0;
    private const TEXTS = 3000;
    private const EXAMPLES = 5;

    /** @var array<string, string> код шаблона => отпечаток всего, что с ним выводится */
    private array $prints = [];

    private function __construct(private readonly ViewStore $before, private readonly ViewStore $after, private readonly SourceContext $context) {}

    /**
     * @return array{records: int, contents: list<array>, examples: list<array{why: string, id: int, name: string, url: string}>, standard: array{records: int, checked: int, total: int, ids: list<int>}}|null null — страниц записей это не касается
     */
    public static function of(ViewStore $before, ViewStore $after, \skeeks\cms\models\CmsSite $site): ?array
    {
        $contents = [];
        foreach ([$before, $after] as $store) {
            foreach ($store->places()->all() as $row) {
                $content = $row['on'] ? PlaceStore::contentOf($row) : null;
                $content === null or $contents[$content] = true;
            }
        }
        $self = new self($before, $after, new SourceContext($site, new BlockCache(new \yii\caching\ArrayCache, 60)));
        $result = ['records' => 0, 'contents' => [], 'examples' => [], 'standard' => ['records' => 0, 'checked' => 0, 'total' => 0, 'ids' => []]];
        $deadline = microtime(true) + self::SECONDS;
        ksort($contents);
        foreach (CmsContent::find()->andWhere(['id' => array_keys($contents)])->orderBy(['id' => SORT_ASC])->all() as $content) {
            $content->base_role === CmsContent::ROLE_PRODUCTS or $self->content($content, $result, $deadline);
        }

        return $result['records'] ? $result : null;
    }

    private function query(int $contentId): \skeeks\cms\query\CmsContentElementActiveQuery
    {
        return ContentRecords::visible(CmsContentElement::find(), $this->context, $contentId);
    }

    private function content(CmsContent $content, array &$result, float $deadline): void
    {
        $table = CmsContentElement::tableName();
        $counts = $this->query((int) $content->id)->select(['tree' => "$table.tree_id", 'n' => 'COUNT(*)'])->groupBy("$table.tree_id")->orderBy([])->asArray()->all();
        $trees = CmsTree::find()->select(['id', 'pids', 'cms_site_id'])->andWhere(['id' => array_filter(array_column($counts, 'tree')), 'cms_site_id' => (int) $this->context->site->id])->indexBy('id')->all();
        [$was, $will] = [$this->before->places()->pageResolver((int) $content->id), $this->after->places()->pageResolver((int) $content->id)];
        $changed = $views = [];
        $records = 0;
        foreach ($counts as $row) {
            $above = PlaceStore::above($trees[(int) $row['tree']] ?? null);
            [$old, $new] = [$was($above), $will($above)];
            if ($this->print($this->before, $old) === $this->print($this->after, $new)) {
                continue;
            }
            $changed[] = $row['tree'] === null ? null : (int) $row['tree'];
            $records += (int) $row['n'];
            $shown = $new && $new['active'] && $new['version'];
            $views[$shown ? $new['code'] : ''][] = $row['tree'] === null ? null : (int) $row['tree'];
        }
        if (!$records) {
            return;
        }
        $result['records'] += $records;
        $result['contents'][] = ['content' => $content->code, 'name' => $content->name, 'records' => $records, 'views' => array_map(fn ($code) => $code === '' ? null : (string) $code, array_keys($views))];
        $this->examples($content, $changed, $result);
        foreach ($views as $code => $treeIds) {
            $code === '' or $this->standard((int) $content->id, (string) $code, $treeIds, $result, $deadline);
        }
    }

    /** Всё, из чего выйдет страница; пусто — штатная. */
    private function print(ViewStore $store, ?array $view): string
    {
        if (!$view || !$view['active'] || !$view['version']) {
            return '';
        }

        return $this->prints[($store === $this->before ? 'b:' : 'a:').$view['code']] ??= (function () use ($store, $view) {
            $versions = array_map(fn ($pair) => (int) $pair[1]->id, $store->reach([$view['code']]));
            ksort($versions);

            return $view['code'].serialize($versions);
        })();
    }

    private static function in(array $treeIds): array
    {
        $table = CmsContentElement::tableName();
        $where = ['or', ["$table.tree_id" => array_values(array_filter($treeIds, 'is_int'))]];
        in_array(null, $treeIds, true) and $where[] = ["$table.tree_id" => null];

        return $where;
    }

    /** Самая длинная, без картинки и обычная: по ним видно почти всё, что ломается в вёрстке. */
    private function examples(CmsContent $content, array $treeIds, array &$result): void
    {
        $table = CmsContentElement::tableName();
        $seen = [];
        foreach (['самый длинный текст' => [[], [new \yii\db\Expression("LENGTH($table.[[description_full]]) DESC"), "$table.id" => SORT_ASC]],
            'без картинки' => [['or', ["$table.image_id" => null], ["$table.image_id" => 0]], ["$table.id" => SORT_DESC]],
            'обычная' => [['>', "$table.image_id", 0], ["$table.published_at" => SORT_DESC, "$table.id" => SORT_DESC]]] as $why => [$where, $order]) {
            if (count($result['examples']) >= self::EXAMPLES) {
                return;
            }
            $record = $this->query((int) $content->id)->andWhere(self::in($treeIds))->andWhere($where)->andWhere(['not in', "$table.id", $seen])->orderBy($order)->limit(1)->one();
            if ($record) {
                $seen[] = (int) $record->id;
                $result['examples'][] = ['why' => $why, 'id' => (int) $record->id, 'name' => (string) $record->name, 'url' => (string) $record->getUrl(true)];
            }
        }
    }

    /** У скольких записей из-за незакрытого текста останется штатная страница. */
    private function standard(int $contentId, string $code, array $treeIds, array &$result, float $deadline): void
    {
        $version = $this->after->reach([$code])[$code][1] ?? null;
        if (!$version || !in_array('text', $this->after->pageParts($version), true)) {
            return;
        }
        $table = CmsContentElement::tableName();
        $query = $this->query($contentId)->andWhere(self::in($treeIds))->andWhere(['>', new \yii\db\Expression("LENGTH($table.[[description_full]])"), 0]);
        $result['standard']['total'] += (int) (clone $query)->count();
        foreach ($query->select(["$table.id", "$table.description_full"])->orderBy(["$table.id" => SORT_ASC])->asArray()->batch(50) as $rows) {
            foreach ($rows as $row) {
                if ($result['standard']['checked'] >= self::TEXTS || microtime(true) > $deadline) {
                    return;
                }
                $result['standard']['checked']++;
                $text = (string) $row['description_full'];
                if ((new SectionHtml($text, false))->error && (($closed = ClosedText::of($text)) === null || (new SectionHtml($closed, false))->error)) {
                    $result['standard']['records']++;
                    count($result['standard']['ids']) < 20 and $result['standard']['ids'][] = (int) $row['id'];
                }
            }
        }
    }
}
