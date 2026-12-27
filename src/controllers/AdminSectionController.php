<?php
namespace skeeks\siteblocks\controllers;

use skeeks\cms\backend\BackendAction;
use skeeks\cms\backend\BackendController;
use skeeks\cms\models\CmsTree;
use skeeks\cms\rbac\CmsManager;
use skeeks\siteblocks\admin\SectionAccess;
use skeeks\siteblocks\admin\SectionsPage;
use skeeks\siteblocks\changes\ChangeError;
use skeeks\siteblocks\changes\SectionKind;
use skeeks\siteblocks\models\CmsSiteChangeSet;
use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionOrder;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\Period;
use skeeks\siteblocks\PcreError;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\SectionStore;
use yii\filters\VerbFilter;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Окна и действия экрана «Секции»: правка, история, порядок, показ, копия, возврат. Сам список — вкладка раздела (admin\SectionsAction).
 *
 * Правила и замки — SectionStore, те же, что у API. Каждое действие проверяет право править именно этот раздел.
 */
class AdminSectionController extends BackendController
{
    private const WRITE = ['save', 'order', 'toggle', 'copy', 'restore', 'restore-order'];

    private ?CmsTree $tree = null;
    /** @var array{title: string, text: string, ok: string}|null */
    private ?array $question = null;

    public function init()
    {
        $this->name = 'Секции страницы';
        // Право на раздел проверяет каждое действие, здесь — только вход в админку.
        $this->permissionNames = [CmsManager::PERMISSION_ADMIN_ACCESS => 'Доступ к системе администрирования'];
        $this->generateAccessActions = false;
        parent::init();
    }

    public function behaviors()
    {
        return parent::behaviors() + ['verbs' => ['class' => VerbFilter::class, 'actions' => array_fill_keys(self::WRITE, ['POST'])]];
    }

    public function actions()
    {
        $actions = [];
        foreach (['edit' => 'Секция', 'history' => 'История секции', 'orders' => 'История порядка', 'save' => 'Сохранить', 'order' => 'Порядок', 'toggle' => 'Показ', 'copy' => 'Копия', 'restore' => 'Возврат', 'restore-order' => 'Возврат порядка'] as $id => $name) {
            $method = lcfirst(str_replace('-', '', ucwords($id, '-')));
            $actions[$id] = ['class' => BackendAction::class, 'name' => $name, 'isVisible' => false, 'accessCallback' => fn () => $this->canEdit(),
                'callback' => in_array($id, self::WRITE, true) ? fn () => $this->answer(fn () => $this->{$method.'Section'}()) : fn () => $this->{$method.'Window'}()];
        }

        return $actions;
    }

    private function canEdit(): bool
    {
        $id = \Yii::$app->request->get('tree');
        if ($this->tree === null && is_string($id) && ctype_digit($id)) {
            $tree = CmsTree::findOne((int) $id);
            $this->tree = $tree && (int) $tree->cms_site_id === (int) \Yii::$app->skeeks->site->id ? $tree : null;
        }

        return $this->tree !== null && SectionAccess::canEdit($this->tree);
    }

    private function store(): SectionStore
    {
        return SectionsPage::store();
    }

    /** Секция этой страницы, которая есть на сайте: черновики наборов в админке не правят. */
    private function section(): CmsSiteSection
    {
        $id = \Yii::$app->request->get('id');
        $section = is_string($id) && ctype_digit($id) ? CmsSiteSection::findOne(['id' => (int) $id, 'cms_tree_id' => $this->tree->id]) : null;

        return $section?->currentVersion ? $section : throw new NotFoundHttpException('Такой секции на странице нет.');
    }

    private function post(string $name): string
    {
        $value = \Yii::$app->request->post($name, '');

        return is_string($value) ? $value : '';
    }

    // ---------- окна ----------

    private function window(string $view, array $params): string
    {
        return $this->renderContent(SectionsPage::render($view, $params));
    }

    private function editWindow(): string
    {
        $section = \Yii::$app->request->get('id') === null ? null : $this->section();
        $section or SectionStore::assertEnabled();

        return $this->window('edit', ['tree' => $this->tree, 'section' => $section, 'version' => $section?->currentVersion ?? new CmsSiteSectionVersion(['is_shown' => 1]), 'canScript' => SectionAccess::canScript()]);
    }

    private function historyWindow(): string
    {
        $section = $this->section();
        // Черновик, который на сайт не выходил, историей сайта не считается.
        $drafts = CmsSiteChangeSetItem::find()->alias('i')->select('i.draft_id')->innerJoin(['s' => CmsSiteChangeSet::tableName()], 's.id = i.cms_site_change_set_id')->andWhere(['i.kind' => 'section', 'i.object_type' => SectionKind::TYPE, 'i.object_id' => $section->id, 's.status' => [CmsSiteChangeSet::OPEN, CmsSiteChangeSet::CLOSED]]);
        $versions = $section->getVersions()->andWhere(['or', ['id' => $section->current_version_id], ['not in', 'id', $drafts]])->limit(50)->all();

        return $this->window('history', ['tree' => $this->tree, 'section' => $section, 'versions' => $versions]);
    }

    private function ordersWindow(): string
    {
        return $this->window('orders', ['tree' => $this->tree, 'state' => PageState::of((int) $this->tree->id), 'orders' => CmsSiteSectionOrder::find()->andWhere(['cms_tree_id' => $this->tree->id])->orderBy(['id' => SORT_DESC])->limit(50)->all(),
            'names' => CmsSiteSectionVersion::find()->alias('v')->select(['v.name', 's.id'])->innerJoin(['s' => CmsSiteSection::tableName()], 's.current_version_id = v.id')->andWhere(['s.cms_tree_id' => $this->tree->id])->indexBy('id')->column()]);
    }

    // ---------- действия ----------

    private function saveSection(): array
    {
        $section = \Yii::$app->request->get('id') === null ? null : $this->section();
        $fields = ['name' => $this->post('name'), 'question' => $this->post('question'), 'is_shown' => $this->post('is_shown') === '1', 'show_from' => $this->post('from'), 'show_until' => $this->post('until'), 'html' => $this->post('html'), 'css' => $this->post('css')];
        // Поля, которого у сотрудника не было, в запросе нет: скрипт остаётся как стоял. Прислали — решает право, а не форма.
        \Yii::$app->request->post('js') === null or $fields['js'] = $this->post('js');
        $code = trim($this->post('code'));
        [$section, $version, $same] = $this->store()->publish((int) $this->tree->id, $section ? $section->code : ($code === '' ? null : $code), $fields, $section ? $this->post('revision') : null, null, mb_substr($this->post('note'), 0, 500), SectionAccess::access(), $this->noReturn(...));

        return ['message' => $same ? 'Ничего не изменилось' : 'Сохранено, на сайте видно сразу', 'revision' => SectionStore::revision($version), 'warnings' => $this->store()->warnings(PageState::of((int) $this->tree->id), null, [(int) $section->id]),
            'url' => SectionsPage::url('edit', ['tree' => $this->tree->id, 'id' => $section->id], true), 'save' => SectionsPage::url('save', ['tree' => $this->tree->id, 'id' => $section->id])];
    }

    private function orderSection(): array
    {
        $codes = \Yii::$app->request->post('codes');
        $codes = is_array($codes) ? array_values(array_filter($codes, 'is_string')) : [];

        return ['message' => $this->store()->reorder((int) $this->tree->id, $codes, $this->post('revision'), SectionAccess::access()) ? 'Порядок сохранён' : 'Секции уже стоят в этом порядке'];
    }

    private function toggleSection(): array
    {
        $shown = $this->post('shown') === '1';
        $this->store()->publish((int) $this->tree->id, $this->section()->code, ['is_shown' => $shown], $this->post('revision'), null, $shown ? 'Показана' : 'Скрыта', SectionAccess::access(), $this->noReturn(...));

        return ['message' => $shown ? 'Секция показана' : 'Секция скрыта, в HTML страницы её больше нет'];
    }

    private function copySection(): array
    {
        [$section] = $this->store()->publish((int) $this->tree->id, null, [], null, $this->section()->code, 'Копия', SectionAccess::access());

        return ['message' => "Копия создана, её код — {$section->code}"];
    }

    private function restoreSection(): array
    {
        $later = [];
        $version = (int) $this->post('version');
        [, $changed] = $this->store()->restore((int) $this->section()->id, $version, $this->post('revision'), true, SectionAccess::access(), $later, $this->noReturn(...));
        if ($later) { // правки после неё человек видел в этом же окне; эта появилась позже
            throw new ChangeError('stale', '');
        }

        return ['message' => $changed ? "На сайте снова редакция $version" : 'Эта редакция уже на сайте'];
    }

    private function restoreOrderSection(): array
    {
        $order = CmsSiteSectionOrder::findOne(['id' => (int) $this->post('order'), 'cms_tree_id' => $this->tree->id]) ?? throw new ChangeError('gone', 'Такого порядка в истории нет');
        $state = PageState::of((int) $this->tree->id);
        $ids = array_values(array_unique([...array_intersect($order->ids(), $state->ids()), ...$state->ids()]));

        return ['message' => $this->store()->reorder((int) $this->tree->id, array_map(fn ($id) => $state->sections[$id]['code'], $ids), $this->post('revision'), SectionAccess::access()) ? 'Прежний порядок возвращён' : 'Секции уже стоят в этом порядке'];
    }

    /**
     * Сотрудник без права на скрипты убирает с сайта секцию со скриптом: обратно он её не поставит. Права это не меняет, экран только
     * переспросит и повторит запрос с ответом sure.
     */
    private function noReturn(?CmsSiteSectionVersion $was, CmsSiteSectionVersion $will): void
    {
        if (!$was || $this->post('sure') === '1' || SectionAccess::canScript() || !json_decode((string) $will->facts, true, 16, JSON_THROW_ON_ERROR)['scripts'] || !PageState::isNarrowed($was, $will, Period::now())) {
            return;
        }
        $this->question = $will->is_shown
            ? ['title' => "Сузить срок показа секции «{$will->name}»?", 'text' => 'Вне срока скрипт этой секции на сайте не работает. Вернуть секцию на сайт тогда сможет только сотрудник с правом «Скрипты на страницах сайта».', 'ok' => 'Сузить срок']
            : ['title' => "Скрыть секцию «{$will->name}»?", 'text' => 'Скрипт этой секции перестанет работать на сайте. Вернуть её сможет только сотрудник с правом «Скрипты на страницах сайта».', 'ok' => 'Скрыть'];
        throw new ChangeError('question', $this->question['text']);
    }

    /** Ответ экрану. Отказ — словами для сотрудника: без имён инструментов API. */
    private function answer(callable $do): Response
    {
        try {
            $data = ['success' => true] + $do();
        } catch (ForbiddenHttpException) {
            $data = ['success' => false, 'message' => 'Правка добавляет или меняет скрипт на странице, а для этого нужно отдельное право «Скрипты на страницах сайта». Его выдаёт администратор. Ничего не сохранено.'];
        } catch (PcreError) {
            $data = ['success' => false, 'message' => 'Текст слишком большой, проверить его не удалось. Ничего не сохранено: разделите секцию на две.'];
        } catch (ChangeError $error) {
            $data = ['success' => false, 'reason' => $error->reason, 'message' => self::human($error)] + ($error->reason === 'stale' ? $this->conflict() : []) + ($error->reason === 'question' ? ['question' => $this->question] : []);
        } catch (\yii\db\Exception $error) {
            \Yii::error($error, __METHOD__);
            $data = ['success' => false, 'message' => 'Не сохранено: эти же секции сейчас меняет кто-то ещё. Повторите через несколько секунд.'];
        }

        return $this->asJson($data);
    }

    /** Что сейчас на сайте вместо прочитанного: от этой редакции можно сохранить свой вариант, чужой останется в истории. */
    private function conflict(): array
    {
        if (\Yii::$app->request->get('id') === null) {
            return [];
        }
        $version = $this->section()->currentVersion;

        return ['conflict' => ['revision' => SectionStore::revision($version), 'who' => SectionsPage::who($version), 'history' => SectionsPage::url('history', ['tree' => $this->tree->id, 'id' => $version->cms_site_section_id], true)]];
    }

    private static function human(ChangeError $error): string
    {
        $known = ['name' => 'Заполните название: по нему секцию узнают в списке.', 'period' => 'Дата начала показа должна быть раньше даты окончания.', 'exists' => 'Секция с таким кодом на странице уже есть. Возьмите другой код или оставьте поле пустым.',
            'stale' => 'Пока вы работали, это изменил кто-то другой. Ваша правка не сохранена и никуда не делась.', 'busy' => 'Эту страницу сейчас меняет кто-то ещё. Повторите через несколько секунд.', 'no_section' => 'Такой секции на странице уже нет.', 'order' => 'Порядок не сохранён: в списке не все секции страницы. Обновите её и переставьте ещё раз.'];
        if (isset($known[$error->reason])) {
            return $known[$error->reason];
        }
        $text = Pcre::replace('~\s\((name|code|question)\)~', '', $error->getMessage());
        $sentences = array_filter(Pcre::split('~(?<=[.!?])\s+~u', $text), fn ($sentence) => !str_contains($sentence, 'cms_') && !str_contains($sentence, 'revision'));

        return implode(' ', $sentences);
    }
}
