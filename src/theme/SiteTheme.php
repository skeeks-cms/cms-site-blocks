<?php
namespace skeeks\siteblocks\theme;

use skeeks\cms\models\CmsTheme;
use skeeks\cms\web\View;

/**
 * Настройки темы, с которой посетитель видит сайт. Читаются из её записи и описания в приложении, а не у текущей темы: в админке, API и консоли она
 * другая или не поднята вовсе.
 */
final class SiteTheme
{
    /** @param class-string|null $class null — темы в приложении не описаны (консоль) */
    private function __construct(public readonly ?CmsTheme $record, private readonly ?string $class, private readonly array $definition) {}

    public static function of(int $siteId): self
    {
        $view = \Yii::$app->get('view', false);
        $themes = $view instanceof View ? (array) $view->availableThemes : [];
        $force = $themes ? (string) $view->forceThemeId : '';
        $record = $force === '' ? CmsTheme::findActiveForSite($siteId) : CmsTheme::find()->andWhere(['cms_site_id' => $siteId, 'code' => $force])->limit(1)->one();
        $definition = $themes[$record->code ?? ($force !== '' ? $force : (string) ($themes ? $view->defaultThemeId : ''))] ?? [];
        $definition = is_array($definition) ? $definition : ['class' => $definition];
        $class = $definition['class'] ?? $definition['__class'] ?? null;

        return new self($record, is_string($class) ? $class : null, $definition);
    }

    /** Значение настройки, каким его получит тема; null — такой настройки у темы нет или она пуста. */
    public function value(string $name): ?string
    {
        $config = is_array($this->record?->config) ? $this->record->config : [];
        $value = match (true) {
            $this->class !== null && !property_exists($this->class, $name) => null,
            array_key_exists($name, $config) => $config[$name],
            array_key_exists($name, $this->definition) => $this->definition[$name],
            default => $this->class === null ? null : (new \ReflectionClass($this->class))->getDefaultProperties()[$name] ?? null,
        };

        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
