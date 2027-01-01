<?php
namespace skeeks\siteblocks\theme;

use skeeks\siteblocks\Pcre;

/**
 * Цвета, шрифты и размеры темы переменными CSS с постоянными именами: на них опираются шаблоны, и смена темы их не ломает.
 * Имена — договор, они не меняются.
 */
final class Palette
{
    /** переменная => [настройка темы, вид, значение, когда она пуста] */
    public const VARIABLES = [
        '--site-color-primary' => ['main_theme_color1', 'color', '#0185c8'],
        '--site-color-secondary' => ['main_theme_color2', 'color', '#e1082c'],
        '--site-color-text' => ['text_color', 'color', '#555'],
        '--site-color-bg' => ['bg_color', 'color', '#ffffff'],
        '--site-color-bg-alt' => ['second_bg_color', 'color', '#fafafa'],
        '--site-font-heading' => ['font_headers', 'font', 'Open Sans'],
        '--site-font-text' => ['font_texts', 'font', 'Open Sans'],
        '--site-radius' => ['base_radius', 'size', '1rem'],
        '--site-space' => ['base_padding', 'size', '2rem'],
        // 0 у темы — «не задано»: ширину тогда задаёт Bootstrap.
        '--site-width' => ['sx_container_width', 'width', '1140px'],
    ];
    public const MARK = '--site-';
    /** Вторая пара цветов магазина: выбранный способ доставки и оплаты, отмеченные фильтры. Своей переменной нет, а без них набор меняет вид не весь. */
    private const MORE = ['second_theme_bg_color' => 'color', 'second_theme_text_color' => 'color'];

    private const RULES = [
        'color' => ['~^(#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(rgb|hsl)a?\(\s*[0-9.]+(deg)?%?(\s*[,/ ]\s*[0-9.]+%?){2,3}\s*\))$~Di', 'цвет: #0185c8, #0185c8cc или rgb(1, 133, 200)'],
        'size' => ['~^(0|\d{1,4}(\.\d{1,3})?(px|rem|em|%))$~D', 'размер: 0, 12px, 1rem'],
        'width' => ['~^(0|\d{1,4}(\.\d{1,3})?(px|rem|em|%|vw))$~D', 'ширина вместе с единицей: 1200px или 100%; 0 — как у темы'],
        'font' => ['~^[\p{L}\d][\p{L}\d _-]{0,60}$~Du', 'название одного шрифта: Open Sans'],
    ];

    /** @return array<string, string> настройка => вид */
    public static function settings(): array
    {
        return array_column(array_map(fn ($variable) => [$variable[0], $variable[1]], self::VARIABLES), 1, 0) + self::MORE;
    }

    /** Почему значение не годится для черновика: тема вставляет его в CSS как есть. null — годится. */
    public static function error(string $setting, ?string $value): ?string
    {
        $kind = self::settings()[$setting] ?? null;
        if ($kind === null || $value === null || $value === '') {
            return null;
        }

        return Pcre::match(self::RULES[$kind][0], $value) ? null : "$setting — ".self::RULES[$kind][1];
    }

    /** @param object|null $theme тема, как её показывает сайт */
    public static function css(?object $theme): string
    {
        $lines = [];
        foreach (self::VARIABLES as $name => [$setting, $kind, $default]) {
            $value = $theme && isset($theme->$setting) && is_scalar($theme->$setting) ? trim((string) $theme->$setting) : '';
            if ($value === '' || ($kind === 'width' && $value === '0') || self::error($setting, $value) !== null) {
                $value = $default;
            }
            $lines[] = "$name:".($kind === 'font' ? "\"$value\", Helvetica, Arial, sans-serif" : $value);
        }

        return ':root{'.implode(';', $lines).'}';
    }

    /** Шрифт, которого тема не подключает: у посетителя он не появится. */
    public static function isFontLoaded(string $font, object $theme): bool
    {
        if (in_array(mb_strtolower($font), ['', 'arial', 'helvetica', 'georgia', 'verdana', 'tahoma', 'times new roman', 'courier new', 'trebuchet ms', 'sans-serif', 'serif', 'monospace'], true)) {
            return true;
        }
        $address = str_replace('+', ' ', rawurldecode((string) ($theme->font_css ?? '')));
        $own = implode(' ', array_map('strval', array_keys(array_intersect_key((array) ($theme->available_font_assets ?? []), array_flip(array_filter((array) ($theme->include_font_assets ?? []), 'is_scalar'))))));
        $plain = fn (string $text) => Pcre::replace('~[^\p{L}\d]+~u', '', mb_strtolower($text));

        return Pcre::match('~(family=|\|)'.preg_quote($font, '~').'(?=[:|&;]|$)~iu', $address) || str_contains($plain($own), $plain($font));
    }
}
