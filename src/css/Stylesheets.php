<?php
namespace skeeks\siteblocks\css;

use skeeks\siteblocks\Pcre;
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
    /** Порядок в странице: общие, фрагменты, шаблоны, секции — каждый следующий может уточнить прежнее. */
    public const SHARED = -1;
    public const FRAGMENT = 0;
    public const VIEW = 1;
    public const SECTION = 2;

    private const NOTHING = [self::SHARED => [], self::FRAGMENT => [], self::VIEW => [], self::SECTION => []];

    /** @var array<int, array<string, true>> */
    private array $files = self::NOTHING;

    /** @var array<int, array<string, string>> */
    private array $texts = self::NOTHING;

    /** @param bool $inline предпросмотр: стили черновика не пишутся в файл, который может открыть любой, а кладутся в саму страницу */
    public function __construct(private readonly string $path, private readonly string $url, private readonly bool $inline = false) {}

    public function takeText(): string
    {
        $text = implode("\n", $this->texts[self::SHARED] + $this->texts[self::FRAGMENT] + $this->texts[self::VIEW] + $this->texts[self::SECTION]);
        $this->texts = self::NOTHING;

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
        if (isset($this->files[$order][$name]) || !Pcre::match('~^[a-z0-9][a-z0-9_-]*-\d+-[0-9a-f]{16}\.css$~D', $name)) {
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
        $files = array_keys($this->files[self::SHARED] + $this->files[self::FRAGMENT] + $this->files[self::VIEW] + $this->files[self::SECTION]);
        $this->files = self::NOTHING;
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
        if (self::put($file, $css)) {
            return true;
        }
        \Yii::error("Стили $name не записаны в ".dirname($file), SiteBlocks::LOG);

        return false;
    }

    /** Файл появляется целиком или не появляется: рядом его может читать другой процесс. */
    public static function put(string $file, string $text): bool
    {
        try {
            FileHelper::createDirectory(dirname($file));
            $temporary = $file.'.'.bin2hex(random_bytes(6));
            if (file_put_contents($temporary, $text) === strlen($text) && rename($temporary, $file)) {
                return true;
            }
            @unlink($temporary);
        } catch (\Throwable $e) {
            \Yii::error("Файл $file не записан: ".$e->getMessage(), SiteBlocks::LOG);
        }

        return false;
    }
}
