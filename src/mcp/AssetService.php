<?php
namespace skeeks\siteblocks\mcp;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\theme\Palette;
use skeeks\siteblocks\theme\SharedAssets;
use yii\base\UserException;

/** Общие CSS и JS сайта: cms_site_asset_get и cms_site_asset_save. Хранятся редакциями, как шаблоны. */
final class AssetService extends Service
{
    public function get(array $arguments): array
    {
        $this->only($arguments, ['kind', 'version', 'text_offset', 'cms_site_id']);
        $this->site($arguments);
        if (!array_key_exists('kind', $arguments) && !isset($arguments['version']) && !isset($arguments['text_offset'])) {
            return ['css' => $this->get($arguments + ['kind' => 'css']), 'js' => $this->get($arguments + ['kind' => 'js'])];
        }
        [$kind, $code] = $this->kind($arguments);
        $view = $this->blocks()->views()->find($code);
        $number = $this->number($arguments, 'version');
        $data = ['kind' => $kind] + ($kind === 'css' ? ['variables' => array_keys(Palette::VARIABLES)] : []);
        if (!$view) {
            return $data + ['version' => 0, 'published_version' => 0, 'latest_version' => 0, 'text' => self::slice('', 0), 'versions' => [], 'message' => 'Ещё не заданы: сохраните через cms_site_asset_save без version'];
        }
        $version = $number ? $this->blocks()->views()->version($view, $number) : ($view->currentVersion ?? $view->getVersions()->limit(1)->one());
        $last = $view->getVersions()->limit(10)->all();

        return $data + ['version' => (int) $version?->version, 'published_version' => (int) $view->currentVersion?->version, 'latest_version' => (int) ($last[0]->version ?? 0), 'text' => self::slice((string) $version?->$kind, $this->number($arguments, 'text_offset') ?? 0),
            'versions' => array_map(fn ($item) => ['version' => (int) $item->version, 'created_at' => (int) $item->created_at, 'created_by' => self::person($item->created_by), 'note' => (string) $item->note, 'size' => strlen((string) $item->$kind)], $last)];
    }

    public function save(array $arguments): array
    {
        $this->only($arguments, ['kind', 'text', 'version', 'latest_version', 'publish_version', 'note', 'change_set_id', 'cms_site_id']);
        $this->assertUser();
        $this->site($arguments);
        [$kind, $code] = $this->kind($arguments);
        $publish = $this->number($arguments, 'publish_version');
        $text = $arguments['text'] ?? null;
        if (($publish === null) === ($text === null) || ($text !== null && !is_string($text))) {
            throw new UserException('Нужно одно из двух: text — весь текст строкой, или publish_version — номер готовой редакции');
        }
        $store = $this->blocks()->views();
        $read = $this->number($arguments, 'version') ?: null;
        $repeated = false;
        $make = function () use ($store, $code, $kind, $text, $publish, $read, $arguments, &$repeated): array {
            // Первым — общий замок шаблонов: публикация возьмёт его же.
            $store->lock();
            $view = $store->find($code);
            if ($publish !== null) {
                return [$view ?? throw new BlockError('view.version', 'Общих '.strtoupper($kind).' ещё нет'), $store->version($view, $publish)];
            }
            $view ??= $store->create($code, 'Общие '.strtoupper($kind).' сайта', '', 'shared');
            [$version, $repeated] = $store->draft($view, [$kind => $text], mb_substr((string) $this->text($arguments, 'note'), 0, 500), null, $read, $this->number($arguments, 'latest_version'), $this->scriptGuard());

            return [$view, $version];
        };
        $setId = $this->number($arguments, 'change_set_id');
        $view = $version = null;
        if ($setId !== null) {
            $set = $this->sets()->putView($setId, function () use ($make, &$view, &$version) { return [$view, $version] = $make(); })['set'];
            $issues = $store->check($view, $version);

            return ['state' => 'draft', 'kind' => $kind, 'version' => (int) $version->version, 'published_version' => (int) $view->currentVersion?->version, 'already_saved' => $repeated, 'valid' => !$issues, 'issues' => self::issues($issues),
                'change_set' => ChangeSetService::brief($set), 'message' => 'Черновик в наборе, сайт прежний.'];
        }
        $changed = false;
        CmsSiteView::getDb()->transaction(function () use ($make, $store, $read, &$view, &$version, &$changed) {
            [$view, $version] = $make();
            $changed = $store->publish($view, $version, [], (int) $read, $this->scriptGuard());
        });

        return ['state' => 'published', 'changed' => $changed, 'kind' => $kind, 'version' => (int) $version->version, 'message' => $changed ? 'На сайте видно сразу, на всех страницах.'.($read ? " Вернуть прежнее — publish_version=$read и version={$version->version}." : '') : 'Это уже на сайте, ничего не изменилось.'];
    }

    /** @return array{0: string, 1: string} */
    private function kind(array $arguments): array
    {
        $kind = $this->text($arguments, 'kind', true);

        return [$kind, SharedAssets::CODES[$kind] ?? throw new UserException('kind: css или js')];
    }
}
