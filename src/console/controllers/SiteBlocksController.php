<?php
namespace skeeks\siteblocks\console\controllers;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\SiteBlocks;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * Шаблоны блоков сайта: описание данных, сохранение из файлов, публикация и возврат.
 */
class SiteBlocksController extends Controller
{
    /** @var int|null номер сайта; не указан — основной сайт */
    public $site;
    /** @var string примечание к редакции */
    public $note = '';
    /** @var string название нового шаблона */
    public $name = '';
    /** @var string параметры блока для проверки полей: content=dealers */
    public $with = '';
    /** @var bool сразу опубликовать */
    public $publish = false;

    public function options($actionID)
    {
        return array_merge(parent::options($actionID), ['site'], match ($actionID) {
            'save' => ['note', 'name', 'with', 'publish'],
            'fragment' => ['note', 'name', 'publish'],
            'publish', 'source' => ['with'],
            default => [],
        });
    }

    public function beforeAction($action)
    {
        if ($this->site) {
            $class = \Yii::$app->skeeks->siteClass;
            \Yii::$app->skeeks->site = $class::findOne((int) $this->site) ?? throw new \yii\console\Exception("Сайта {$this->site} нет");
        }

        return parent::beforeAction($action);
    }

    public function runAction($id, $params = [])
    {
        try {
            return parent::runAction($id, $params);
        } catch (BlockError $error) {
            $this->stderr("[{$error->issueCode}] {$error->getMessage()}\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
    }

    /** Источники данных, а с кодом — параметры и поля одного из них: site-blocks/source content --with=content=news */
    public function actionSource(?string $code = null): int
    {
        if ($code === null) {
            foreach ($this->blocks()->sourceCodes() as $item) {
                $this->stdout(str_pad($item, 12).$this->blocks()->anySource($item)->title()."\n");
            }

            return ExitCode::OK;
        }
        $source = $this->blocks()->describe($code, $this->attributes());
        $this->stdout($source['title']."\n\nПараметры блока:\n");
        foreach ($source['params'] as $name => $param) {
            $this->stdout('  '.str_pad($name, 14).$param['title'].($param['values'] ? ' ('.implode(', ', $param['values']).')' : '').($param['required'] ? ', обязателен' : '')."\n");
        }
        if (!$source['fields']) {
            $this->stdout("\nГотовый HTML: шаблона и полей нет, блок ставится без view\n");

            return ExitCode::OK;
        }
        $this->stdout("\nПоля элемента:\n");
        foreach ($source['fields'] as $path => $title) {
            $this->stdout('  '.str_pad($path, 34).$title."\n");
        }

        return ExitCode::OK;
    }

    /** Шаблоны сайта. */
    public function actionList(): int
    {
        foreach ($this->views()->all() as $view) {
            $current = $view->currentVersion;
            $this->stdout(str_pad($view->code, 24).str_pad(['fragment' => 'фрагмент', 'page' => 'страница', 'header' => 'шапка', 'footer' => 'подвал'][$view->purpose] ?? $view->source, 12).($current ? "редакция {$current->version}" : 'не опубликован').($view->is_active ? '' : ', выключен')."  {$view->name}\n");
        }

        return ExitCode::OK;
    }

    /**
     * Сохраняет редакцию из папки: wrapper.liquid, item.liquid, empty.liquid, style.css, script.js. Нет файла — нет части.
     * Шаблона ещё нет — создаёт его.
     */
    public function actionSave(string $source, string $code, string $dir): int
    {
        $files = ['wrapper' => 'wrapper.liquid', 'item' => 'item.liquid', 'empty' => 'empty.liquid', 'css' => 'style.css', 'js' => 'script.js'];
        $parts = [];
        foreach ($files as $part => $file) {
            $parts[$part] = is_file("$dir/$file") ? (string) file_get_contents("$dir/$file") : '';
        }
        if (!array_filter($parts)) {
            throw new BlockError('view.empty', "В папке $dir нет файлов шаблона: ".implode(', ', $files));
        }
        $issues = $this->blocks()->checkParts($source, $parts, $this->attributes());
        foreach ($issues as $issue) {
            $this->stderr("$issue\n", Console::FG_RED);
        }
        if ($issues) {
            return ExitCode::DATAERR;
        }
        $view = $this->views()->find($code) ?? $this->views()->create($code, $this->name ?: $code, $source);
        if ($view->source !== $source) {
            throw new BlockError('view.source', "Шаблон «{$code}» уже есть, его источник — {$view->source}");
        }
        $version = $this->views()->addVersion($view, $parts, $this->note);
        $this->stdout("Шаблон {$view->code}: редакция {$version->version}\n");
        if ($this->publish) {
            $this->views()->publish($view, $version, $this->attributes());
            $this->stdout("Опубликована\n");
        }

        return ExitCode::OK;
    }

    /**
     * Сохраняет фрагмент из папки: item.liquid, params.json ({"text": "string", "url": "url?"}), style.css.
     */
    public function actionFragment(string $code, string $dir): int
    {
        $read = fn (string $file) => is_file("$dir/$file") ? (string) file_get_contents("$dir/$file") : '';
        $params = $read('params.json') === '' ? [] : json_decode($read('params.json'), true);
        if (!is_array($params)) {
            throw new BlockError('fragment.params', "$dir/params.json — не JSON вида {\"имя\": \"вид\"}");
        }
        $parts = ['item' => $read('item.liquid'), 'css' => $read('style.css'), 'js' => $read('script.js')];
        $issues = $this->blocks()->checkFragment($code, $parts, $params);
        foreach ($issues as $issue) {
            $this->stderr("$issue\n", Console::FG_RED);
        }
        if ($issues) {
            return ExitCode::DATAERR;
        }
        $view = $this->views()->find($code) ?? $this->views()->create($code, $this->name ?: $code, '', 'fragment');
        if ($view->purpose !== 'fragment') {
            throw new BlockError('view.source', "«{$code}» — шаблон блока, а не фрагмент");
        }
        $version = $this->views()->addVersion($view, $parts, $this->note, $params);
        $this->stdout("Фрагмент {$view->code}: редакция {$version->version}\n");
        if ($this->publish) {
            $this->views()->publish($view, $version);
            $this->stdout("Опубликована\n");
        }

        return ExitCode::OK;
    }

    /** Где стоит фрагмент: шаблоны и другие фрагменты. */
    public function actionUsage(string $code): int
    {
        $this->view($code);
        foreach ($this->views()->usage($code) as $view) {
            $this->stdout("{$view->code}  {$view->name}\n");
        }

        return ExitCode::OK;
    }

    /** Публикует редакцию по номеру. Так же возвращают прежнюю. */
    public function actionPublish(string $code, int $version): int
    {
        $view = $this->view($code);
        $row = CmsSiteViewVersion::find()->andWhere(['cms_site_view_id' => $view->id, 'version' => $version])->one()
            ?? throw new BlockError('view.version', "У шаблона «{$code}» нет редакции $version");
        $this->views()->publish($view, $row, $this->attributes());
        $this->stdout("Шаблон {$view->code}: на сайте редакция $version\n");

        return ExitCode::OK;
    }

    /** Включает и выключает шаблон: site-blocks/active post-card 0 */
    public function actionActive(string $code, int $active): int
    {
        $this->views()->setActive($this->view($code), (bool) $active);

        return ExitCode::OK;
    }

    /** Шаблон для блоков источника, у которых view не указан. */
    public function actionPlace(string $source, string $code): int
    {
        $this->views()->setPlace($source, $this->view($code));

        return ExitCode::OK;
    }

    /** Показывает HTML с блоками: site-blocks/render '<sx-block type="contacts" view="phones"></sx-block>' */
    public function actionRender(string $html): int
    {
        $this->stdout($this->blocks()->prepare($html)."\n");
        $failed = false;
        foreach ($this->blocks()->results() as $result) {
            $failed = $failed || $result->status === 'error';
            $this->stderr("{$result->status} {$result->code} {$result->message}".implode('; ', array_column($result->notices, 1))."\n");
        }

        return $failed ? ExitCode::DATAERR : ExitCode::OK;
    }

    private function blocks(): SiteBlocks
    {
        return \Yii::$app->get('siteBlocks');
    }

    private function views(): ViewStore
    {
        return $this->blocks()->views();
    }

    private function view(string $code): CmsSiteView
    {
        return $this->views()->find($code) ?? throw new BlockError('view.unknown', "На сайте нет шаблона «{$code}»");
    }

    private function attributes(): array
    {
        parse_str($this->with, $attributes);

        return array_map('strval', array_filter($attributes, 'is_scalar'));
    }
}
