<?php
namespace skeeks\siteblocks\mcp;

use skeeks\cms\mcp\tools\ChangeSetsInterface;
use yii\base\UserException;

/** Прежние инструменты cms-mcp с change_set_id: меняется черновик набора, а не сайт. Поля, которых в наборе нет, — отказ целиком. */
final class DraftTools extends Service implements ChangeSetsInterface
{
    private const RECORDS = ['cms_tree_update' => 'cms_tree', 'cms_content_element_update' => 'cms_content_element'];
    private const TEXTS = ['description_short', 'description_full'];
    private const THEME = ['header_custom_html', 'footer_custom_html', 'css_code'];

    public function draftTools(): array
    {
        $id = ['change_set_id' => ['type' => 'integer', 'description' => 'Набор изменений из cms_change_set_save: меняется только его черновик, сайт остаётся прежним. В набор входят лишь тексты, другие поля в том же вызове — отказ.']];
        $state = ['change_set_state' => ['type' => 'integer', 'description' => 'Состояние набора из последнего ответа; нужно, когда черновик этого текста в наборе уже есть.']];

        return ['cms_html_patch' => $id, 'cms_tree_update' => $id + $state, 'cms_content_element_update' => $id + $state, 'cms_theme_update' => $id + $state];
    }

    public function execute(string $tool, array $arguments): array
    {
        $this->assertUser();
        $this->site($arguments);
        $setId = $this->number($arguments, 'change_set_id', true);
        if ($tool === 'cms_html_patch') {
            $this->only($arguments, ['object', 'id', 'field', 'edits', 'revision', 'change_set_id', 'cms_site_id']);
            $edits = $arguments['edits'] ?? null;
            $revision = $arguments['revision'] ?? null;
            if (!is_array($edits) || ($revision !== null && !is_string($revision))) {
                throw new UserException('Нужны edits: [{"old": "что заменить", "new": "на что"}]; revision — строка целиком, как в ответе');
            }
            $result = $this->sets()->patch($setId, $this->text($arguments, 'object', true), $this->number($arguments, 'id', true), $this->text($arguments, 'field', true), $edits, $revision === '' ? null : $revision);

            return ['already_applied' => $result['repeated'], 'changed' => !$result['repeated']] + $this->answer($result['set'], [$result['item']]);
        }
        $result = $this->sets()->put($setId, self::RECORDS[$tool] ?? 'cms_theme', $this->number($arguments, 'id', true), $tool === 'cms_theme_update' ? $this->theme($arguments) : $this->texts($arguments), $this->number($arguments, 'change_set_state'));

        return $this->answer($result['set'], $result['items']);
    }

    /** @return array<string, string|null> */
    private function texts(array $arguments): array
    {
        $attributes = $arguments['attributes'] ?? [];
        if (!is_array($attributes)) {
            throw new UserException('attributes — объект');
        }
        $this->only($arguments, ['id', 'change_set_id', 'change_set_state', 'cms_site_id', 'attributes', ...self::TEXTS]);
        $this->only($attributes, self::TEXTS);
        $own = array_intersect_key($arguments, array_flip(self::TEXTS));
        if ($twice = array_intersect_key($own, $attributes)) {
            throw new UserException('Передано дважды, прямо и в attributes: '.implode(', ', array_keys($twice)));
        }

        return $own + $attributes;
    }

    /** @return array<string, string|null> null — убрать своё значение темы */
    private function theme(array $arguments): array
    {
        $this->only($arguments, ['id', 'change_set_id', 'change_set_state', 'cms_site_id', 'config', 'unset']);
        [$config, $unset] = [$arguments['config'] ?? [], $arguments['unset'] ?? []];
        if (!is_array($config) || !is_array($unset) || array_filter($unset, fn ($name) => !is_string($name))) {
            throw new UserException('config — объект, unset — список ключей');
        }
        $this->only($config + array_flip($unset), self::THEME);
        if ($twice = array_intersect(array_keys($config), $unset)) {
            throw new UserException('И в config, и в unset: '.implode(', ', $twice));
        }
        foreach ($config as $name => $value) {
            is_string($value) or throw new UserException("config.$name — строка; убрать значение — через unset");
        }

        return $config + array_fill_keys($unset, null);
    }

    private function answer($set, array $items): array
    {
        return ['state' => 'draft', 'change_set' => ChangeSetService::brief($set),
            'items' => array_map(fn ($item) => ['item' => (int) $item->id, 'object' => $item->object_type, 'id' => (int) $item->object_id, 'field' => $item->field, 'revision' => \skeeks\siteblocks\changes\ChangeSets::draftRevision($item), 'size' => strlen((string) $item->content)], $items),
            'message' => 'Изменён черновик набора, сайт прежний. Посмотреть — cms_change_set_preview, опубликовать — cms_change_set_publish.'];
    }
}
