<?php
namespace skeeks\siteblocks\page;

use skeeks\cms\models\CmsContentElement;
use skeeks\siteblocks\SiteTime;
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\html\VisibleText;
use skeeks\siteblocks\template\liquid\OutputNode;
use yii\helpers\Url;

/** Готовая часть страницы записи. HTML собирает платформа из данных записи и сайта, поэтому всё экранируется здесь. */
final class PagePart
{
    private const TYPES = ['article' => 'Article', 'news' => 'NewsArticle'];
    /** Описание для поисковиков: столько же берёт штатная страница. */
    private const DESCRIPTION = 250;

    /** @param array<string, string|bool> $args */
    public function __construct(public readonly string $name, public readonly array $args) {}

    /** Крошки и микроразметка. Полный текст (text) готовит сам показ: его ещё нужно проверить на незакрытые теги. */
    public function html(CmsContentElement $model): string
    {
        return $this->name === 'schema' ? self::schema($model, $this->args['type']) : self::breadcrumbs($this->args['class'] ?? '');
    }

    /** Путь, который контроллер собрал для этой страницы. Одна «Главная» — не путь, её не выводит и штатная страница. */
    private static function breadcrumbs(string $class): string
    {
        $items = \Yii::$app->breadcrumbs->parts;
        if (count($items) < 2) {
            return '';
        }
        $html = '';
        $last = array_key_last($items);
        $position = 0;
        foreach ($items as $i => $item) {
            $position++;
            $url = (string) ($item['url'] ?? '');
            $name = '<span itemprop="name">'.self::encode((string) ($item['name'] ?? '')).'</span>';
            $name = $i === $last || $url === '' || !OutputNode::isSafeUrl($url) ? "<span aria-current=\"page\">$name</span>" : '<a itemprop="item" href="'.self::encode($url)."\">$name</a>";
            $html .= "<li itemprop=\"itemListElement\" itemscope itemtype=\"https://schema.org/ListItem\">$name<meta itemprop=\"position\" content=\"$position\"></li>";
        }

        return '<nav aria-label="Навигация"'.($class === '' ? '' : SectionHtml::attributeText(['class' => $class])).'><ol itemscope itemtype="https://schema.org/BreadcrumbList">'.$html.'</ol></nav>';
    }

    /** То же, что сообщает поисковикам штатная страница статьи. */
    private static function schema(CmsContentElement $model, string $type): string
    {
        $site = \Yii::$app->skeeks->site;
        $logo = (string) (\Yii::$app->view->theme->logo ?? '');
        // Имя сотрудника, а не то, чем его заменяет displayName: там бывают почта и телефон.
        $author = $model->created_by ? $model->createdBy : null;
        $author = $author ? trim((string) $author->name) : '';
        $image = $model->image_id ? $model->image : ($model->image_full_id ? $model->fullImage : null);
        // Начала текста хватает: разбирать ради описания мегабайт незачем.
        $about = VisibleText::of((string) $model->description_short) ?: VisibleText::of(mb_strcut((string) $model->description_full, 0, 20000, 'UTF-8'));
        $date = fn ($time) => $time ? SiteTime::format((int) $time, 'c') : null;

        $data = ['@context' => 'https://schema.org', '@type' => self::TYPES[$type],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $model->getUrl(true)],
            'headline' => (string) $model->seoName,
            'description' => mb_strlen($about) > self::DESCRIPTION ? rtrim(mb_substr($about, 0, self::DESCRIPTION)).'…' : $about,
            'image' => $image && $image->src ? self::filled(['@type' => 'ImageObject', 'url' => $image->absoluteSrc, 'width' => (int) $image->image_width, 'height' => (int) $image->image_height]) : null,
            'datePublished' => $date($model->published_at ?: $model->created_at),
            'dateModified' => $date($model->updated_at ?: $model->created_at),
            'author' => $author === '' ? null : ['@type' => 'Person', 'name' => $author],
            'publisher' => self::filled(['@type' => 'Organization', 'name' => (string) \Yii::$app->cms->appName, 'url' => Url::home(true),
                'logo' => $logo === '' ? null : ['@type' => 'ImageObject', 'url' => Url::to($logo, true)],
                'address' => (string) $site->cmsSiteAddress?->value, 'telephone' => (string) $site->cmsSitePhone?->value]),
        ];

        return '<script type="application/ld+json">'.json_encode(self::filled($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR).'</script>';
    }

    private static function filled(array $data): array
    {
        return array_filter($data, fn ($value) => $value !== null && $value !== '' && $value !== 0);
    }

    private static function encode(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
