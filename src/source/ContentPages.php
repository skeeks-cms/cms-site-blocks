<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\controllers\ContentElementController;
use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsSite;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\page\ContentPage;
use skeeks\siteblocks\page\OpenedPage;
use skeeks\siteblocks\template\CheckResult;
use skeeks\siteblocks\template\Issue;
use skeeks\siteblocks\template\liquid\element\PartTag;
use skeeks\siteblocks\template\Type;
use yii\base\Theme;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/** Страницы записей содержимого: новости, статьи, дилеры. Точка входа — ContentElementController::actionView() ядра. */
final class ContentPages implements PageSource
{
    public function partTag(): string
    {
        return PartTag::class;
    }

    public function kindOf(ActiveRecord $record): ?int
    {
        return (int) $record->content_id;
    }

    /** Те же поля, что у блока content, и вопросы записи; $kind = null — поля всех видов. */
    public function pageType(?int $kind, SourceContext $context): Type
    {
        return Type::object('content', fn () => ContentRecords::fields($context, $kind) + ContentRecords::ownFields());
    }

    public function pageItem(ActiveRecord $record, SourceContext $context, bool $isShown): array
    {
        return ContentRecords::rows([$record], (int) $record->content_id, $context, '')[(int) $record->id] + ['faq' => $context->uses('faq') ? ContentRecords::faq($record, $context) : []];
    }

    public function pageText(ActiveRecord $record): string
    {
        return (string) $record->description_full;
    }

    public function pageTags(ActiveRecord $record, CmsSite $site): array
    {
        return [DataTags::content((int) $site->id, (int) $record->content_id)];
    }

    public function openPage(ActiveRecord $record): OpenedPage
    {
        return new ContentPage($record);
    }

    public function pageProblems(CheckResult $check, ?Theme $theme): array
    {
        return [];
    }

    public function pageAdvice(CheckResult $check): array
    {
        return $check->parsed && !in_array('schema', $check->parts, true)
            ? [new Issue('page.schema', 'Микроразметки статьи на странице не будет: штатная страница её выводит. Для статей и новостей поставьте {% part "schema", type: "article" %} или "news"; дилеру или компании она не нужна', 'item')] : [];
    }

    public function pageWarnings(?int $kind, ?ActiveRecord $record, ?Theme $theme, SourceContext $context): array
    {
        $type = CmsContent::findOne($kind);
        $result = $type->is_have_page ? [] : ["У вида содержимого «{$type->name}» отключены собственные страницы: ссылок на них на сайте нет"];
        try {
            $module = \Yii::$app->getModule('cms');
            $class = $module?->controllerMap['content-element'] ?? ContentElementController::class;
            $class = is_array($class) ? $class['class'] ?? $class['__class'] ?? '' : $class;
            $owner = (new \ReflectionMethod($class, 'actionView'))->getDeclaringClass()->getName();
            if ($owner !== ContentElementController::class) {
                $result[] = "Страницы записей на этом сайте выводит свой код проекта ($owner): назначенный шаблон может не действовать";
            }
        } catch (\Throwable) {
            $result[] = 'Не удалось узнать, чем сайт выводит страницы записей: назначенный шаблон может не действовать';
        }

        return $result;
    }

    public function pageQuery(?int $kind, SourceContext $context): ActiveQuery
    {
        return ContentRecords::visible(CmsContentElement::find(), $context, $kind);
    }

    public function imageColumn(): string
    {
        return 'image_id';
    }

    public function findRecord(string $ref): ActiveRecord
    {
        throw new BlockError('place.record', 'Одной записи содержимого отдельный шаблон не назначают: место — весь вид (content) или раздел (section)');
    }

    public function recordById(int $id): ?ActiveRecord
    {
        return null;
    }

    /** Открытую запись содержимого CurrentPage узнаёт сам: ради неё пакет страниц не нужен. */
    public function openedRecord(): ?ActiveRecord
    {
        return null;
    }

    public function currentId(string $source, ActiveRecord $record): ?int
    {
        return null;
    }

    public function pageExample(): string
    {
        return '{% part "breadcrumbs", class: "crumbs" %}<h1>{{ item.name }}</h1><div>{% part "text" %}</div>{% part "schema", type: "article" %}';
    }
}
