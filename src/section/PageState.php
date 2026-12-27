<?php
namespace skeeks\siteblocks\section;

use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionOrder;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\Period;
use yii\db\Query;

/**
 * Секции одной страницы: какие они на сейчас или какими станут с этими редакциями и этим порядком. Сама ничего не меняет.
 *
 * Черновик виден только тому, кто передал его сюда явно: без $versions берутся лишь указатели на опубликованное.
 */
final class PageState
{
    /** Вид страницы раздела: CmsTree::$view_file. */
    public const VIEW = 'site-sections';

    private const META = ['id', 'cms_site_section_id', 'version', 'name', 'question', 'is_shown', 'show_from', 'show_until', 'facts', 'size' => 'LENGTH([[html]])', 'has_css' => "([[css]] IS NOT NULL)", 'has_js' => "([[js]] IS NOT NULL)"];

    /** @param array<int, array> $sections номер секции => её код и сведения о редакции, по порядку страницы */
    private function __construct(public readonly int $treeId, public readonly array $sections, private readonly int $orderId) {}

    /**
     * @param array<int, int> $versions секция => редакция вместо опубликованной; 0 — секции на сайте нет
     * @param list<int>|null $order порядок вместо сохранённого
     */
    public static function of(int $treeId, array $versions = [], ?array $order = null): self
    {
        $db = CmsSiteSection::getDb();
        $rows = (new Query)->select(['id', 'code', 'current_version_id'])->from(CmsSiteSection::tableName())->andWhere(['cms_tree_id' => $treeId])
            ->andWhere($versions ? ['or', ['not', ['current_version_id' => null]], ['id' => array_keys($versions)]] : ['not', ['current_version_id' => null]])->orderBy(['id' => SORT_ASC])->all($db);
        $sections = [];
        foreach ($rows as $row) {
            $version = (int) ($versions[(int) $row['id']] ?? $row['current_version_id']);
            $version and $sections[(int) $row['id']] = ['code' => $row['code'], 'version_id' => $version, 'current_id' => (int) $row['current_version_id']];
        }
        $orderId = 0;
        if ($sections) {
            $last = CmsSiteSectionOrder::find()->andWhere(['cms_tree_id' => $treeId])->orderBy(['id' => SORT_DESC])->limit(1)->one();
            $orderId = (int) $last?->id;
            $found = (new Query)->select(self::META)->from(CmsSiteSectionVersion::tableName())->andWhere(['id' => array_column($sections, 'version_id')])->indexBy('cms_site_section_id')->all($db);
            foreach ($sections as $id => $section) {
                if (isset($found[$id])) {
                    $sections[$id] += ['version' => (int) $found[$id]['version'], 'is_shown' => (bool) $found[$id]['is_shown'], 'size' => (int) $found[$id]['size'], 'has_css' => (bool) $found[$id]['has_css'], 'has_js' => (bool) $found[$id]['has_js'],
                        'facts' => (json_decode((string) $found[$id]['facts'], true) ?: []) + ['ids' => [], 'parts' => [], 'h1' => 0, 'root_id' => null, 'root' => null, 'hash' => '', 'blank' => false, 'print' => '', 'scripts' => false]] + $found[$id];
                } else {
                    unset($sections[$id]); // редакция чужой секции: такой черновик не показывается
                }
            }
            $sections = self::sorted($sections, $order ?? $last?->ids() ?? []);
        }

        return new self($treeId, $sections, $orderId);
    }

    /** Сначала — как в списке, затем те, о которых порядок ещё не знает. */
    private static function sorted(array $sections, array $order): array
    {
        $result = [];
        foreach ([...$order, ...array_keys($sections)] as $id) {
            isset($sections[$id]) and $result[$id] = $sections[$id];
        }

        return $result;
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_keys($this->sections);
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_column($this->sections, 'code');
    }

    /** Порядок целиком, каким его видят: и сам список, и последняя перестановка. */
    public function orderState(): string
    {
        return $this->orderId.'-'.self::orderPrint($this->ids());
    }

    /** @param list<int> $ids */
    public static function orderPrint(array $ids): string
    {
        return substr(hash('sha256', implode(',', $ids)), 0, 16);
    }

    /** @return array<int, array> секции, которые видны в эту минуту сайта */
    public function shown(string $now): array
    {
        return array_filter($this->sections, fn ($section) => $section['is_shown'] && Period::includes($section['show_from'], $section['show_until'], $now));
    }

    /** shown, hidden, waiting, expired */
    public static function status(array $section, string $now): string
    {
        return match (true) {
            !$section['is_shown'] => 'hidden',
            $section['show_until'] !== null && $section['show_until'] <= $now => 'expired',
            $section['show_from'] !== null && $section['show_from'] > $now => 'waiting',
            default => 'shown',
        };
    }

    /**
     * Станет ли секцию видно меньше: скрыли или сузили срок. Прошлое не считается.
     *
     * @param array|\ArrayAccess $was, $will is_shown, show_from, show_until
     */
    public static function isNarrowed(array|\ArrayAccess $was, array|\ArrayAccess $will, string $now): bool
    {
        $open = static function (array|\ArrayAccess $section) use ($now): ?array {
            $from = max($now, (string) $section['show_from']);
            $until = $section['show_until'] ?? '9999';

            return $section['is_shown'] && $from < $until ? [$from, $until] : null;
        };
        [$was, $will] = [$open($was), $open($will)];

        return $was !== null && ($will === null || $will[0] > $was[0] || $will[1] < $was[1]);
    }

    /** Настоящий якорь секции: свой id внешнего элемента, иначе код. Пусто — такой id уже стоит у другого элемента страницы. */
    public function anchor(int $id): string
    {
        $section = $this->sections[$id];
        if ((string) $section['facts']['root_id'] !== '') {
            return $section['facts']['root_id'];
        }
        foreach ($this->sections as $other) {
            if (in_array($section['code'], $other['facts']['ids'], true)) {
                return '';
            }
        }

        return $section['code'];
    }

    /**
     * Тексты редакций этой страницы.
     *
     * @param list<int> $ids номера секций
     * @return array<int, array{html: string, css: string, js: string}>
     */
    public function texts(array $ids, array $parts = CmsSiteSectionVersion::PARTS): array
    {
        $versions = array_map(fn ($id) => $this->sections[$id]['version_id'], $ids);
        $rows = $versions ? (new Query)->select(['cms_site_section_id', ...$parts])->from(CmsSiteSectionVersion::tableName())->andWhere(['id' => $versions])->indexBy('cms_site_section_id')->all(CmsSiteSectionVersion::getDb()) : [];
        $result = [];
        foreach ($ids as $id) {
            isset($rows[$id]) and $result[$id] = array_map('strval', array_intersect_key($rows[$id], array_flip($parts)));
        }

        return $result;
    }

    /** Собрана ли страница из секций: этот вид выбран у самого раздела. */
    public static function isPage(CmsTree $tree): bool
    {
        return $tree->view_file === self::VIEW;
    }
}
