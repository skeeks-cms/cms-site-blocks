<?php
namespace skeeks\siteblocks\services;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewPlace;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\SiteBlocks;
use yii\db\Query;

/**
 * Шаблоны одного сайта: создание, новая редакция, публикация и возврат, места. Прав не проверяет — это дело того, кто вызывает
 * (API, консоль). Чужой шаблон или редакция — отказ: служба работает только с сайтом, для которого создана.
 */
final class ViewStore
{
    /** @var array<string, array|null> шаблоны, прочитанные в этом запросе */
    private array $published = [];
    /** @var array<string, array{id: int, version: int}>|null */
    private ?array $fragments = null;

    public function __construct(private readonly SiteBlocks $blocks, private readonly int $siteId) {}

    public function find(string $code): ?CmsSiteView
    {
        return CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId, 'code' => $code])->one();
    }

    /** @return list<CmsSiteView> */
    public function all(): array
    {
        return CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId])->orderBy(['code' => SORT_ASC])->all();
    }

    /** @param string $source у фрагмента пусто: данные ему передаёт шаблон */
    public function create(string $code, string $name, string $source, string $purpose = 'card'): CmsSiteView
    {
        if ($purpose !== 'fragment') {
            $this->blocks->source($source);
        } elseif ($source !== '') {
            throw new BlockError('view.source', 'У фрагмента нет источника данных');
        }
        $view = new CmsSiteView(['cms_site_id' => $this->siteId, 'code' => $code, 'name' => $name, 'source' => $source, 'purpose' => $purpose]);
        $this->save($view);

        return $view;
    }

    /**
     * Новая редакция. На сайте ничего не меняется, пока её не опубликуют.
     *
     * @param array<string, string|null> $parts wrapper, item, empty, css, js; часть, которой нет, берётся из текущей редакции. Текст фрагмента — item
     * @param array<string, string>|null $params параметры фрагмента, имя => вид (SiteFragments::types()); null — как в текущей редакции
     */
    public function addVersion(CmsSiteView $view, array $parts, string $note = '', ?array $params = null): CmsSiteViewVersion
    {
        $this->own($view);
        if ($unknown = array_diff_key($parts, CmsSiteViewVersion::PARTS)) {
            throw new BlockError('view.part', 'Нет такой части шаблона: '.implode(', ', array_keys($unknown)).'. Есть: '.implode(', ', array_keys(CmsSiteViewVersion::PARTS)));
        }

        $fragment = $view->purpose === 'fragment';
        if ($fragment ? array_filter([$parts['wrapper'] ?? null, $parts['empty'] ?? null]) : $params) {
            throw new BlockError('view.part', $fragment ? 'У фрагмента один текст — item, обёртки и пустого списка нет' : 'Параметры бывают только у фрагмента');
        }

        return CmsSiteView::getDb()->transaction(function () use ($view, $parts, $note, $params, $fragment) {
            // Две записи подряд не получат один номер: редакции одного шаблона добавляются по очереди.
            $row = CmsSiteView::getDb()->createCommand('SELECT [[current_version_id]] FROM '.CmsSiteView::tableName().' WHERE [[id]] = :id FOR UPDATE', [':id' => $view->id])->queryOne();
            $current = $row['current_version_id'] ? CmsSiteViewVersion::findOne($row['current_version_id']) : null;
            $base = $current ? $current->parts() : [];
            $version = new CmsSiteViewVersion([
                'cms_site_view_id' => $view->id, 'note' => $note,
                'version' => 1 + (int) CmsSiteViewVersion::find()->andWhere(['cms_site_view_id' => $view->id])->max('version'),
            ]);
            foreach (CmsSiteViewVersion::PARTS as $part => $field) {
                $text = str_replace("\r\n", "\n", (string) (array_key_exists($part, $parts) ? $parts[$part] : ($base[$part] ?? '')));
                if (strlen($text) > $this->blocks->limits->templateBytes) {
                    throw new BlockError('limit.template', "Часть $part больше {$this->blocks->limits->templateBytes} байт");
                }
                $version->$field = $text === '' ? null : $text;
            }
            if ($fragment) {
                $version->params = json_encode((object) ($params ?? ($current ? $current->fragmentParams() : [])), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
            $this->save($version);

            return $version;
        });
    }

    /**
     * Проверка редакции: синтаксис, поля, места вывода.
     *
     * @param array<string, string> $params параметры блока, например ['content' => 'dealers']: поля сверяются с этим видом содержимого
     * @return list<\skeeks\siteblocks\template\Issue>
     */
    public function check(CmsSiteView $view, CmsSiteViewVersion $version, array $params = []): array
    {
        $this->own($view, $version);

        if ($view->purpose === 'fragment') {
            return $this->blocks->checkFragment($view->code, $version->parts(), $version->fragmentParams());
        }

        return $this->blocks->checkParts($view->source, $version->parts(), $params);
    }

    /** Редакция становится текущей. Так же делается возврат: прежние редакции никуда не деваются. */
    public function publish(CmsSiteView $view, CmsSiteViewVersion $version, array $params = []): void
    {
        $issues = $this->check($view, $version, $params);
        if ($issues) {
            throw new BlockError('view.invalid', "Редакция {$version->version} шаблона «{$view->code}» не опубликована: ".implode('; ', $issues));
        }
        if ($view->purpose === 'fragment' && ($broken = $this->broken($view->code, ['text' => (string) $version->item_html, 'params' => $version->fragmentParams()]))) {
            throw new BlockError('view.used', "Редакция {$version->version} фрагмента «{$view->code}» не опубликована, с ней сломались бы шаблоны: ".implode('; ', $broken));
        }
        $view->current_version_id = $version->id;
        $this->save($view);
        $this->forget();
    }

    public function setActive(CmsSiteView $view, bool $active): void
    {
        $this->own($view);
        if (!$active && $view->purpose === 'fragment' && ($used = $this->usage($view->code))) {
            throw new BlockError('view.used', "Фрагмент «{$view->code}» стоит в шаблонах: ".implode(', ', array_keys($used)));
        }
        $view->is_active = (int) $active;
        $this->save($view);
        $this->forget();
    }

    /**
     * Шаблон блоков источника, у которых view не указан.
     *
     * @param string $scope пусто, tree или content
     */
    public function setPlace(string $source, CmsSiteView $view, string $scope = '', int $scopeId = 0): CmsSiteViewPlace
    {
        $this->own($view);
        if ($view->source !== $source || $view->purpose !== 'card') {
            throw new BlockError('view.source', "Шаблон «{$view->code}» сделан для источника {$view->source}, а не $source");
        }
        if (($scope === '') !== ($scopeId === 0)) {
            throw new BlockError('place.scope', 'Условие места — вид и номер вместе');
        }
        $key = ['cms_site_id' => $this->siteId, 'place' => "block.$source", 'scope_type' => $scope, 'scope_id' => $scopeId];
        $place = CmsSiteViewPlace::find()->andWhere($key)->one() ?? new CmsSiteViewPlace($key);
        $place->cms_site_view_id = $view->id;
        $place->is_active = 1;
        $this->save($place);

        return $place;
    }

    /** Код шаблона для блока без view. @param list<array{0: string, 1: int}> $scopes от узкого к общему */
    public function placed(string $source, array $scopes): ?string
    {
        $scopes[] = ['', 0];
        $rows = (new Query)->select(['p.scope_type', 'p.scope_id', 'v.code'])->from(['p' => CmsSiteViewPlace::tableName()])
            ->innerJoin(['v' => CmsSiteView::tableName()], 'v.id = p.cms_site_view_id AND v.cms_site_id = p.cms_site_id')
            ->andWhere(['p.cms_site_id' => $this->siteId, 'p.place' => "block.$source", 'p.is_active' => 1, 'v.is_active' => 1])
            ->andWhere(['or', ...array_map(fn ($scope) => ['p.scope_type' => $scope[0], 'p.scope_id' => $scope[1]], $scopes)])->all(CmsSiteView::getDb());
        foreach ($scopes as [$type, $id]) {
            foreach ($rows as $row) {
                if ($row['scope_type'] === $type && (int) $row['scope_id'] === $id) {
                    return $row['code'];
                }
            }
        }

        return null;
    }

    /** Одним запросом читает шаблоны всех блоков текста, вместе с ними — указатели на фрагменты сайта. */
    public function preload(array $codes): void
    {
        $codes = array_values(array_diff(array_unique(array_filter($codes, fn ($code) => preg_match('~^[a-z0-9][a-z0-9_-]{0,63}$~D', $code))), array_keys($this->published)));
        if (!$codes) {
            return;
        }
        $this->published += array_fill_keys($codes, null);
        $where = ['code' => $codes];
        if ($this->fragments === null) {
            $this->fragments = [];
            $where = ['or', $where, ['purpose' => 'fragment']];
        }
        $rows = (new Query)->select(['id', 'code', 'source', 'purpose', 'current_version_id', 'is_active'])->from(CmsSiteView::tableName())
            ->andWhere(['cms_site_id' => $this->siteId])->andWhere($where)->all(CmsSiteView::getDb());
        foreach ($rows as $row) {
            if ($row['purpose'] === 'fragment' && $row['is_active'] && $row['current_version_id']) {
                $this->fragments[$row['code']] = ['id' => (int) $row['id'], 'version' => (int) $row['current_version_id']];
            }
            if (!in_array($row['code'], $codes, true)) {
                continue;
            }
            $this->published[$row['code']] = ['id' => (int) $row['id'], 'code' => $row['code'], 'source' => $row['source'], 'purpose' => $row['purpose'],
                'version' => (int) $row['current_version_id'], 'active' => (bool) $row['is_active']];
        }
    }

    /** @return array<string, array{id: int, version: int}> опубликованные фрагменты: код => редакция */
    public function fragments(): array
    {
        if ($this->fragments === null) {
            $this->fragments = [];
            foreach (CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId, 'purpose' => 'fragment', 'is_active' => 1])->andWhere(['not', ['current_version_id' => null]])->all() as $view) {
                $this->fragments[$view->code] = ['id' => (int) $view->id, 'version' => (int) $view->current_version_id];
            }
        }
        ksort($this->fragments);

        return $this->fragments;
    }

    /** @return array{id: int, code: string, source: string, purpose: string, version: int, active: bool} что видит посетитель; текст редакции — отдельно */
    public function published(string $code, string $source): array
    {
        $this->preload([$code]);
        $view = $this->published[$code] ?? null;
        if (!$view) {
            throw new BlockError('view.unknown', 'На сайте нет шаблона «'.mb_substr($code, 0, 64).'»');
        }
        if (!$view['active']) {
            throw new BlockError('view.off', "Шаблон «{$code}» выключен");
        }
        if (!$view['version']) {
            throw new BlockError('view.draft', "Шаблон «{$code}» ещё не опубликован");
        }
        if ($view['source'] !== $source || $view['purpose'] !== 'card') {
            throw new BlockError('view.source', "Шаблон «{$code}» сделан для источника {$view['source']} ({$view['purpose']}), блок — $source");
        }

        return $view;
    }

    /** @return array<string, string> */
    public function parts(int $viewId, int $versionId): array
    {
        $version = CmsSiteViewVersion::find()->andWhere(['id' => $versionId, 'cms_site_view_id' => $viewId])->one();

        return $version ? $version->parts() : throw new BlockError('view.version', 'Редакции шаблона нет');
    }

    /**
     * Опубликованные шаблоны и фрагменты, до которых доходит этот фрагмент, в том числе через другие фрагменты.
     *
     * @return array<string, CmsSiteView>
     */
    public function usage(string $code): array
    {
        $views = CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId, 'is_active' => 1])->andWhere(['not', ['current_version_id' => null]])->with('currentVersion')->all();
        $names = [];
        foreach ($views as $view) {
            $names[$view->code] = $this->blocks->fragmentsOf($view->purpose === 'fragment' ? null : $view->source, $view->currentVersion->parts(), $view->currentVersion->fragmentParams());
        }
        $fragments = array_flip(array_column(array_filter($views, fn ($view) => $view->purpose === 'fragment'), 'code'));
        $found = [];
        $queue = [$code];
        while ($queue) { // дальше тянется только через фрагменты: шаблон блока в другой шаблон не вставляют
            $name = array_shift($queue);
            foreach ($names as $user => $used) {
                if (in_array($name, $used, true) && !isset($found[$user]) && $user !== $code) {
                    $found[$user] = true;
                    isset($fragments[$user]) and $queue[] = $user;
                }
            }
        }

        return array_intersect_key(array_column(array_map(fn ($view) => [$view->code, $view], $views), 1, 0), $found);
    }

    /**
     * Что сломает новая редакция фрагмента. Ошибки, которые были у шаблона и без неё, публикации не мешают.
     *
     * @param array{text: string, params: array<string, string>} $draft
     * @return list<string>
     */
    private function broken(string $code, array $draft): array
    {
        $result = [];
        foreach ($this->usage($code) as $view) {
            $check = fn (array $drafts) => array_map('strval', $view->purpose === 'fragment'
                ? $this->blocks->checkFragment($view->code, $view->currentVersion->parts(), $view->currentVersion->fragmentParams(), $drafts)
                : $this->blocks->checkParts($view->source, $view->currentVersion->parts(), [], $drafts));
            foreach (array_diff($check([$code => $draft]), $check([])) as $issue) {
                $result[] = "«{$view->code}» — $issue";
            }
        }

        return $result;
    }

    private function forget(): void
    {
        $this->published = [];
        $this->fragments = null;
        $this->blocks->forgetTemplates();
    }

    private function own(CmsSiteView $view, ?CmsSiteViewVersion $version = null): void
    {
        if ((int) $view->cms_site_id !== $this->siteId || $view->isNewRecord) {
            throw new BlockError('view.unknown', 'Шаблон принадлежит другому сайту');
        }
        if ($version && (int) $version->cms_site_view_id !== (int) $view->id) {
            throw new BlockError('view.version', 'Редакция принадлежит другому шаблону');
        }
    }

    private function save(\yii\db\ActiveRecord $record): void
    {
        if (!$record->save()) {
            throw new BlockError('view.save', implode(' ', $record->getFirstErrors()));
        }
    }
}
