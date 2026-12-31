<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsSite;
use skeeks\siteblocks\page\OpenedPage;
use skeeks\siteblocks\template\CheckResult;
use skeeks\siteblocks\template\Issue;
use skeeks\siteblocks\template\liquid\element\PartTag;
use skeeks\siteblocks\template\Type;
use yii\base\Theme;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * Чьи страницы можно вывести своим шаблоном (место page, SiteBlocks::ownPage()): записи содержимого, бренды, коллекции. Класс принадлежит пакету-владельцу записей и
 * подключается настройкой под кодом источника блоков:
 *
 *   'params' => ['siteBlocks' => ['pageSources' => ['brand' => \skeeks\cms\shop\blocks\BrandPages::class]]]
 *
 * Открыта ли страница посетителю, её адрес, счётчик и описание для поисковиков решил контроллер, до вызова.
 *
 * $kind — вид содержимого: у записей поля у каждого вида свои. У остальных источников он всегда null.
 */
interface PageSource
{
    /** Готовые части, которые понимает шаблон такой страницы. @return class-string<PartTag> */
    public function partTag(): string;

    /** Вид записи: у записей содержимого — номер вида, у остальных null. */
    public function kindOf(ActiveRecord $record): ?int;

    /** Поля item. Они же есть у карточки этого источника, поэтому фрагменты общие. */
    public function pageType(?int $kind, SourceContext $context): Type;

    /**
     * Значения этих полей; тяжёлое — только названное в шаблоне ($context->uses()). Готовая страница не хранится, поэтому поле вправе зависеть от посетителя.
     *
     * @param bool $isShown false — просмотр через API: ничего не создавать и не сохранять
     */
    public function pageItem(ActiveRecord $record, SourceContext $context, bool $isShown): array;

    /** Полный текст записи, как его написал автор: часть text. */
    public function pageText(ActiveRecord $record): string;

    /** Метки, от которых зависит, выйдет ли страница: с ними помнится ошибка. @return list<string> */
    public function pageTags(ActiveRecord $record, CmsSite $site): array;

    /** Одна открытая страница: крошки, разметка и остальные готовые части. */
    public function openPage(ActiveRecord $record): OpenedPage;

    /**
     * С чем шаблон не опубликуется: части, которой на этом сайте не бывает.
     *
     * @param Theme|null $theme тема, с которой посетитель видит страницы сайта: в админке и в API текущая тема другая
     * @return list<Issue>
     */
    public function pageProblems(CheckResult $check, ?Theme $theme): array;

    /** Что стоит поправить, хотя работать шаблон будет и так. @return list<Issue> */
    public function pageAdvice(CheckResult $check): array;

    /**
     * Почему назначенная страница может не показаться или заменит вид проекта.
     *
     * @param ActiveRecord|null $record шаблон назначен только этой записи
     * @return list<string>
     */
    public function pageWarnings(?int $kind, ?ActiveRecord $record, ?Theme $theme, SourceContext $context): array;

    /** Страницы, открытые посетителю этого сайта: по ним считается, у скольких сменится вид. */
    public function pageQuery(?int $kind, SourceContext $context): ActiveQuery;

    /** Столбец с картинкой записи: среди примеров для просмотра есть страница без неё. */
    public function imageColumn(): string;

    /** Запись, которой назначают отдельный шаблон: код или номер. Нет такой — BlockError с объяснением. */
    public function findRecord(string $ref): ActiveRecord;

    /** Та же запись по номеру из места; null — её удалили. */
    public function recordById(int $id): ?ActiveRecord;

    /** Запись, чья страница сейчас открыта; null — открыта другая. Спрашивают на каждой странице, где есть блоки: без запросов. */
    public function openedRecord(): ?ActiveRecord;

    /**
     * Какую запись источника $source значит current на странице этой записи: CurrentPage::idOf(). Только показанную посетителю: выключенный бренд — 0.
     *
     * @return int|null 0 — связь бывает, но у этой записи её нет; null — такой связи нет вовсе
     */
    public function currentId(string $source, ActiveRecord $record): ?int;

    /** Образец страницы для автора шаблона: всё, что есть на штатной. */
    public function pageExample(): string;
}
