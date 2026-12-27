<?php
namespace skeeks\siteblocks\css;

use skeeks\siteblocks\SiteBlocks;
use yii\helpers\FileHelper;
use yii\web\View;

/**
 * Стили выведенных шаблонов: файл с номером редакции, подключённый штатно, один раз на страницу и после стилей темы.
 *
 * Файл лежит в /uploads сайта: папка /assets на общей установке одна на все сайты, а строгие заголовки быстрых сайтов
 * разрешают стили только из этих двух мест. Имя зависит от текста, поэтому файл не меняется и браузер хранит его сколько угодно.
 */
final class Stylesheets
{
    /** Порядок в странице: фрагменты раньше шаблонов, шаблон может их уточнить. */
    public const FRAGMENT = 0;
    public const VIEW = 1;

    /** @var array<int, array<string, true>> */
    private array $files = [self::FRAGMENT => [], self::VIEW => []];

    /** @var array<int, array<string, string>> */
    private array $texts = [self::FRAGMENT => [], self::VIEW => []];

    /** @param bool $inline предпросмотр: стили черновика не пишутся в файл, который может открыть любой, а кладутся в саму страницу */
    public function __construct(private readonly string $path, private readonly string $url, private readonly bool $inline = false) {}

    public function takeText(): string
    {
        $text = implode("\n", $this->texts[self::FRAGMENT] + $this->texts[self::VIEW]);
        $this->texts = [self::FRAGMENT => [], self::VIEW => []];

        return $text;
    }

    public static function fileName(string $code, int $version, string $css): string
    {
        return "$code-$version-".substr(hash('sha256', $css), 0, 16).'.css';
    }

    /**
     * Просит подключить файл на этой странице.
     *
     * @param callable(): string $css текст, если файла ещё нет: блок мог прийти из кеша, а папку почистили
     */
    public function add(int $order, string $name, callable $css): void
    {
        if (isset($this->files[$order][$name]) || !preg_match('~^[a-z0-9][a-z0-9_-]*-\d+-[0-9a-f]{16}\.css$~D', $name)) {
            return;
        }
        if ($this->inline) {
            $text = $css();
            CssCheck::error($text) or $this->texts[$order][$name] = $text;

            return;
        }
        $file = \Yii::getAlias($this->path).'/'.$name;
        if (!is_file($file) && !$this->write($file, $css(), $name)) {
            return;
        }
        $this->files[$order][$name] = true;
    }

    /** Перед концом страницы: все блоки уже выведены, а стили темы известны. */
    public function register(View $view): void
    {
        if ($this->inline) {
            $text = $this->takeText();
            $text === '' or $view->registerCss($text, [], 'site-blocks');

            return;
        }
        $files = array_keys($this->files[self::FRAGMENT] + $this->files[self::VIEW]);
        $this->files = [self::FRAGMENT => [], self::VIEW => []];
        $after = array_keys(array_filter($view->assetBundles));
        foreach ($files as $name) {
            $key = 'site-blocks/'.$name;
            $view->registerCssFile(\Yii::getAlias($this->url).'/'.$name, ['depends' => $after, 'appendTimestamp' => false], $key);
            // Зависимость держит порядок: без неё файлы встали бы как придётся, раньше темы.
            $after = isset($view->assetBundles[$key]) ? [$key] : $after;
        }
    }

    private function write(string $file, string $css, string $name): bool
    {
        // Проверка та же, что при публикации: стиль мог попасть в базу мимо неё.
        $error = CssCheck::error($css);
        if ($css === '' || $error || !str_contains($name, substr(hash('sha256', $css), 0, 16))) {
            \Yii::error("Стили $name не подключены: ".($error[1] ?? 'текст редакции другой'), SiteBlocks::LOG);

            return false;
        }
        try {
            FileHelper::createDirectory(dirname($file));
            $temporary = $file.'.'.bin2hex(random_bytes(6));
            if (file_put_contents($temporary, $css) === strlen($css) && rename($temporary, $file)) {
                return true;
            }
            @unlink($temporary);
        } catch (\Throwable $e) {
            \Yii::error("Стили $name не записаны: ".$e->getMessage(), SiteBlocks::LOG);

            return false;
        }
        \Yii::error("Стили $name не записаны в ".dirname($file), SiteBlocks::LOG);

        return false;
    }
}
