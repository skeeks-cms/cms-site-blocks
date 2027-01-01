<?php
namespace skeeks\siteblocks\section;

use skeeks\cms\models\CmsTree;
use skeeks\cms\revision\RevisionException;
use skeeks\cms\revision\Revisions;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\changes\ChangeError;
use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\css\CssCheck;
use skeeks\siteblocks\html\AuthorHtml;
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\html\VisibleText;
use skeeks\siteblocks\js\JsCheck;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionOrder;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\Period;
use skeeks\siteblocks\security\Executable;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\SiteBlocks;
use yii\caching\TagDependency;

/**
 * Секции страниц одного сайта: проверка, новая редакция, публикация, порядок. Чужой сайт или раздел — отказ.
 *
 * Секции одной страницы меняют по очереди: замок — строка её раздела, тот же, что у текстов и у набора изменений (Revisions::together()).
 */
final class SectionStore
{
    public function __construct(private readonly SiteBlocks $blocks, private readonly int $siteId, private readonly string $client = '', private readonly ?Access $access = null) {}

    /** Коды и названия чужих секций — уже содержание страницы: без права читать её их нет ни в отказе, ни в замечаниях. */
    private function canRead(): bool
    {
        return $this->access?->has('cms.tree.read') ?? true;
    }

    /** На быстрых сайтах секции включают отдельным решением: их помощник ещё работает с текстом страницы. */
    public static function isEnabled(): bool
    {
        return (bool) (\Yii::$app->params['siteBlocks']['sections'] ?? !defined('QUICK_SITE'));
    }

    public static function assertEnabled(): void
    {
        self::isEnabled() || throw new ChangeError('sections_off', 'Страницы из секций на этом сайте не включены. Ничего не изменено');
    }

    public function tree(int $id): CmsTree
    {
        $tree = CmsTree::findOne($id);

        return $tree && (int) $tree->cms_site_id === $this->siteId ? $tree : throw new ChangeError('gone', "раздел #$id: на этом сайте такого номера нет");
    }

    public function find(int $id): CmsSiteSection
    {
        return CmsSiteSection::find()->andWhere(['id' => $id, 'cms_site_id' => $this->siteId])->one() ?? throw new ChangeError('gone', "секция #$id: на этом сайте такого номера нет");
    }

    public function byCode(int $treeId, string $code): ?CmsSiteSection
    {
        // Кода с другими знаками в базе быть не может, а сравнить их она отказалась бы ошибкой.
        return Pcre::match(CmsSiteSection::CODE, $code) ? CmsSiteSection::find()->andWhere(['cms_site_id' => $this->siteId, 'cms_tree_id' => $treeId, 'code' => $code])->one() : null;
    }

    public function version(CmsSiteSection $section, int $id): CmsSiteSectionVersion
    {
        return CmsSiteSectionVersion::find()->andWhere(['id' => $id, 'cms_site_section_id' => $section->id])->one() ?? throw new ChangeError('gone', "Редакции секции «{$section->code}» уже нет");
    }

    /** Состояние секции на сайте: передаётся обратно с правкой. Пусто — на сайте её нет. */
    public static function revision(?CmsSiteSectionVersion $version): string
    {
        return $version ? $version->version.'-'.CmsSiteSectionVersion::print($version->content()) : '';
    }

    public static function draftRevision(CmsSiteSectionVersion $version): string
    {
        return 'draft-'.CmsSiteSectionVersion::print($version->content());
    }

    // ---------- новая редакция ----------

    /**
     * Строка секции под замком: редакции одной секции нумеруются по очереди. Секцию, которой на сайте ещё не было, продолжает тот, кто
     * занял её код снова: иначе код, оставшийся от закрытого набора, пропал бы навсегда.
     */
    public function claim(int $treeId, string $code): CmsSiteSection
    {
        $section = $this->byCode($treeId, $code);
        if (!$section) {
            $section = new CmsSiteSection(['cms_site_id' => $this->siteId, 'cms_tree_id' => $treeId, 'code' => $code]);
            $this->save($section);
        }

        return $this->locked($section);
    }

    public function locked(CmsSiteSection $section): CmsSiteSection
    {
        return CmsSiteSection::findBySql('SELECT * FROM '.CmsSiteSection::tableName().' WHERE [[id]] = :id FOR UPDATE', [':id' => $section->id])->one() ?? throw new ChangeError('gone', 'Секции уже нет');
    }

    /** Свободный код: часть, понятная человеку, выбирает автор, а здесь — только чтобы не повторялся. @param list<string> $taken */
    public function freeCode(int $treeId, string $base, array $taken = []): string
    {
        $base = substr(trim(Pcre::replace('~[^a-z0-9]+~', '-', strtolower($base)), '-'), 0, 24);
        $base = Pcre::match('~^[a-z][a-z0-9-]~', $base) ? rtrim($base, '-') : 'part';
        $used = array_flip([...$taken, ...CmsSiteSection::find()->select('code')->andWhere(['cms_tree_id' => $treeId])->column()]);
        foreach (PageState::of($treeId)->sections as $section) {
            $used += array_flip($section['facts']['parts']);
        }
        for ($i = 1, $code = $base === 'part' ? 'part-1' : $base; isset($used[$code]); ) {
            $code = "$base-".++$i;
        }

        return $code;
    }

    /**
     * Содержание новой редакции: переданное поверх прежнего, проверенное.
     *
     * @param array<string, mixed> $fields name, question, is_shown, show_from, show_until, html, css, js; чего нет — как было
     * @param array<string, mixed>|null $base содержание, которое правят или копируют; null — новая секция
     * @param string|null $copied код секции, с которой снимают копию
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} содержание и найденное в HTML
     */
    public function content(string $code, array $fields, ?array $base = null, ?string $copied = null): array
    {
        $content = $fields + ($base ?? []) + ['question' => null, 'is_shown' => 1, 'show_from' => null, 'show_until' => null, 'html' => '', 'css' => '', 'js' => ''];
        $content['name'] = trim((string) ($content['name'] ?? ''));
        if ($content['name'] === '') {
            throw new ChangeError('name', 'Нужно название секции (name): по нему её узнают в списке');
        }
        $content['is_shown'] = (int) (bool) $content['is_shown'];
        $content['question'] = self::question($content['question']);
        try {
            $content['show_from'] = Period::stored('from', $content['show_from']);
            $content['show_until'] = Period::stored('until', $content['show_until']);
        } catch (BlockError $error) {
            throw new ChangeError('period', $error->getMessage());
        }
        if ($content['show_from'] !== null && $content['show_until'] !== null && $content['show_from'] >= $content['show_until']) {
            throw new ChangeError('period', 'from не раньше until: секция не показалась бы никогда');
        }
        foreach (['html' => $this->blocks->sectionBytes, 'css' => $this->blocks->limits->templateBytes, 'js' => $this->blocks->limits->templateBytes] as $part => $limit) {
            $content[$part] = $part === 'html' ? (string) $content[$part] : str_replace("\r\n", "\n", (string) $content[$part]);
            if (strlen($content[$part]) > $limit) {
                throw new ChangeError('too_long', "$part — ".ceil(strlen($content[$part]) / 1024).' КБ, можно не больше '.intdiv($limit, 1024).' КБ. '.($part === 'html' ? 'Разделите на несколько секций' : 'Вынесите общее в cms_site_asset_save'));
            }
            if (!mb_check_encoding($content[$part], 'UTF-8')) {
                throw new ChangeError('encoding', "$part не в UTF-8");
            }
        }
        if ($error = CssCheck::error($content['css']) ?? JsCheck::error($content['js'])) {
            throw new ChangeError($error[0], (str_starts_with($error[0], 'css') ? 'css' : 'js').", строка {$error[2]}: {$error[1]}");
        }
        $html = new SectionHtml($content['html']);
        if ($html->error) {
            throw new ChangeError($html->error[0], "HTML секции «{$code}», строка {$html->error[2]}: {$html->error[1]}. Каждая секция — законченный HTML, иначе перестановка сломает соседей");
        }
        if ($nested = $this->blocks->textErrors($content['html'], 'html')) {
            throw new ChangeError($nested[0]->code, "HTML секции «{$code}», строка {$nested[0]->line}: {$nested[0]->message}");
        }
        [$content, $html] = $this->marks($code, $content, $html, array_key_exists('question', $fields), array_key_exists('html', $fields), $copied);
        if (trim($content['css']) === '') {
            $content['css'] = '';
        }
        if (trim($content['js']) === '') {
            $content['js'] = '';
        }
        $root = $html->root($code);
        $own = $root && SectionHtml::attribute($root, 'data-part') !== null ? 1 : 0;

        return [$content, [
            'ids' => array_values(array_unique($html->ids)), 'parts' => array_slice($html->parts, $own), 'h1' => $html->h1, 'root_id' => SectionHtml::attribute($root, 'id'),
            // Для показа: куда ставить признаки и каких нет. Верно, пока HTML тот же, — это сверяет отпечаток.
            'hash' => md5($content['html']), 'blank' => SectionHtml::isBlank($content['html']),
            'root' => $root ? ['at' => $root['nameEnd'], 'has' => array_values(array_filter(['data-part', 'data-common', 'id'], fn ($name) => SectionHtml::attribute($root, $name) !== null))] : null,
            'scripts' => $content['js'] !== '' || Executable::find($content['html']) !== [], 'print' => CmsSiteSectionVersion::print($content),
        ]];
    }

    private static function question(mixed $question): ?string
    {
        $question = trim((string) $question);
        if ($question === '') {
            return null;
        }
        $length = mb_strlen($question);
        if ($length < 8 || $length > 200 || Pcre::match('~[\x00-\x1F\x7F]~', $question)) {
            throw new ChangeError('question', "Вопрос посетителя (question) — одна строка от 8 до 200 знаков, а в нём $length");
        }

        return $question;
    }

    /** Признаки внешнего элемента и поля секции говорят одно и то же: правду держат поля. @return array{0: array, 1: SectionHtml} */
    private function marks(string $code, array $content, SectionHtml $html, bool $newQuestion, bool $newHtml, ?string $copied): array
    {
        $root = $html->root($copied ?? $code);
        $part = SectionHtml::attribute($root, 'data-part');
        $values = [];
        if ($part !== null && $part !== $code) {
            if ($copied === null || $part !== $copied) {
                throw new ChangeError('code', "В HTML секции стоит data-part=\"".mb_substr($part, 0, 40)."\", а её код — «{$code}». Уберите признак из HTML или передайте тот же code");
            }
            $values['data-part'] = $code;
        }
        if ($copied !== null && SectionHtml::attribute($root, 'id') === $copied) {
            $values['id'] = $code;
        }
        $common = SectionHtml::attribute($root, 'data-common');
        if ($common !== null) {
            $common = self::question($common);
            if ($newHtml && !$newQuestion) {
                $content['question'] = $common;
            } elseif ($newHtml && $common !== $content['question']) {
                throw new ChangeError('question', 'В HTML секции стоит другой data-common, чем в поле question. Оставьте что-то одно');
            } elseif ($common !== $content['question']) {
                $values['data-common'] = $content['question'];
            }
        }
        if ($values) {
            $content['html'] = SectionHtml::mark($content['html'], $root, $values);
            $html = new SectionHtml($content['html']);
        }

        return [$content, $html];
    }

    /**
     * Новая редакция поверх той, которую читали. Вызывается под замком: набора или страницы.
     *
     * @param array<string, mixed>|callable(array): array<string, mixed> $fields что меняется; функции передаётся нынешнее содержание
     * @param string|null $revision прочитанное состояние; null — секции ещё не было
     * @param callable(CmsSiteSection): ?CmsSiteSectionVersion $current что сейчас правят: черновик набора или то, что на сайте
     * @param callable(CmsSiteSection, CmsSiteSectionVersion): string $revisionOf состояние, которое отдавали читателю
     * @return array{0: CmsSiteSection, 1: CmsSiteSectionVersion, 2: bool} секция, редакция и «ничего нового»
     */
    public function compose(int $treeId, ?string $code, array|callable $fields, ?string $revision, ?string $copyFrom, string $note, callable $current, callable $revisionOf): array
    {
        $base = null;
        if ($copyFrom !== null) {
            if ($revision !== null) {
                throw new ChangeError('copy', 'copy_from — для новой секции, revision — для правки той, что уже есть. Нужно что-то одно');
            }
            $source = $this->byCode($treeId, $copyFrom);
            $base = ($source ? $current($source) : null)?->content() ?? throw $this->unknown($copyFrom);
            $base['name'] = mb_substr($base['name'], 0, 245).' (копия)';
            $code ??= $this->freeCode($treeId, $copyFrom);
        }
        if ($code === null) {
            $html = new SectionHtml(is_array($fields) ? (string) ($fields['html'] ?? '') : '');
            $own = SectionHtml::attribute($html->root(), 'data-part');
            $code = $own !== null && Pcre::match(CmsSiteSection::CODE, $own) ? $own : $this->freeCode($treeId, 'part');
        }
        if (!Pcre::match(CmsSiteSection::CODE, $code)) {
            throw new ChangeError('code', 'Код секции (code): от 2 до 30 знаков, строчная латиница, цифры и дефис, первая — буква');
        }
        $section = $this->byCode($treeId, $code);
        $now = $section ? $current($section) : null;
        if ($revision !== null) {
            if (!$now) {
                throw $this->unknown($code);
            }
            if ($revisionOf($section, $now) !== $revision) {
                throw new ChangeError('stale', "Секция «{$code}» изменилась после того, как вы её прочитали".ViewStore::author($now->created_at, $now->created_by).'. Ничего не изменено: прочитайте её заново через cms_section_get и повторите');
            }
            $base = $now->content();
        }
        $fields = is_callable($fields) ? $fields($base ?? []) : $fields;
        [$content, $facts] = $this->content($code, $fields, $base, $copyFrom);
        if ($now && CmsSiteSectionVersion::print($now->content()) === $facts['print']) {
            return [$section, $now, true];
        }
        if ($now && $revision === null) {
            throw new ChangeError('exists', "Секция «{$code}» на странице уже есть. Ничего не изменено: чтобы править её, передайте revision из cms_section_get, а новой дайте другой code");
        }
        $section = $this->claim($treeId, $code);

        return [$section, $this->insert($section, $content, $facts, $note), false];
    }

    public function unknown(string $code): ChangeError
    {
        return new ChangeError('no_section', 'Секции «'.mb_substr(mb_scrub($code), 0, 40).'» на этой странице нет. Какие есть — cms_section_list');
    }

    /**
     * Секция сразу на сайте.
     *
     * @param callable|null $check получает редакцию до правки и новую; исключение отменяет правку целиком
     * @return array{0: CmsSiteSection, 1: CmsSiteSectionVersion, 2: bool, 3: string} последнее — состояние до правки
     */
    public function publish(int $treeId, ?string $code, array|callable $fields, ?string $revision, ?string $copyFrom, string $note, Access $access, ?callable $check = null): array
    {
        return $this->change($treeId, $access, function (PageState $state) use ($treeId, $code, $fields, $revision, $copyFrom, $note, $check) {
            [$section, $version, $same] = $this->compose($treeId, $code, $fields, $revision, $copyFrom, $note, fn ($section) => $section->currentVersion, fn ($section, $version) => self::revision($version));
            $was = self::revision($section->currentVersion);
            if (!$same) {
                $check and $check($section->currentVersion, $version);
                $this->point($section, (int) $version->id);
                // Копия встаёт рядом с тем, с чего снята.
                if ($copyFrom !== null && ($at = array_search($copyFrom, $state->codes(), true)) !== false && $at < count($state->sections) - 1) {
                    $ids = array_values(array_diff($state->ids(), [(int) $section->id]));
                    array_splice($ids, $at + 1, 0, [(int) $section->id]);
                    CmsSiteSectionOrder::find()->andWhere(['cms_tree_id' => $treeId])->exists() || $this->order($treeId, $state->ids());
                    $this->order($treeId, $ids);
                }
            }

            return [$section, $version, $same, $was];
        });
    }

    /** Прежняя редакция снова на сайте; $check — как в publish(). @return array{0: CmsSiteSection, 1: bool} */
    public function restore(int $sectionId, int $version, ?string $revision, bool $confirm, Access $access, ?array &$later = null, ?callable $check = null): array
    {
        $section = $this->find($sectionId);

        return $this->change((int) $section->cms_tree_id, $access, function () use ($section, $version, $revision, $confirm, &$later, $check) {
            $section = $this->locked($section);
            $target = $section->getVersions()->andWhere(['version' => $version])->one() ?? throw new ChangeError('no_revision', "У секции «{$section->code}» нет редакции $version");
            $now = $section->currentVersion;
            if ($now && (int) $now->id === (int) $target->id) {
                return [$section, false];
            }
            $later = $this->later($target, $now);
            if ($later && !($confirm && $revision === self::revision($now))) {
                return [$section, false];
            }
            if ($revision !== null && $revision !== self::revision($now)) {
                throw new ChangeError('stale', "Секция «{$section->code}» изменилась после того, как вы её прочитали. Ничего не изменено: прочитайте историю заново");
            }
            $later = [];
            $check and $check($now, $target);
            $this->point($section, (int) $target->id);

            return [$section, true];
        });
    }

    /** Чужие редакции после той, которую возвращают. @return list<CmsSiteSectionVersion> */
    private function later(CmsSiteSectionVersion $target, ?CmsSiteSectionVersion $now): array
    {
        $user = \Yii::$app->has('user') && !\Yii::$app->user->isGuest ? (int) \Yii::$app->user->id : 0;
        $list = CmsSiteSectionVersion::find()->select(['id', 'version', 'created_at', 'created_by', 'client', 'note'])->andWhere(['cms_site_section_id' => $target->cms_site_section_id])->andWhere(['>', 'version', $target->version])
            ->andWhere(['<=', 'version', (int) $now?->version])->orderBy(['version' => SORT_DESC])->all();

        return array_values(array_filter($list, fn ($version) => (int) $version->created_by !== $user || $version->client !== $this->client));
    }

    /**
     * @param list<string> $codes весь список
     * @return bool false — такой порядок уже на сайте
     */
    public function reorder(int $treeId, array $codes, string $revision, Access $access): bool
    {
        return $this->change($treeId, $access, function (PageState $state) use ($treeId, $codes, $revision) {
            $ids = $this->listed($state, $codes);
            if ($ids === $state->ids()) {
                return false;
            }
            if ($revision !== $state->orderState()) {
                $last = CmsSiteSectionOrder::find()->andWhere(['cms_tree_id' => $treeId])->orderBy(['id' => SORT_DESC])->limit(1)->one();
                throw new ChangeError('stale', 'Порядок или состав секций изменился после того, как вы его прочитали'.($last ? ViewStore::author($last->created_at, $last->created_by) : '').'. Ничего не изменено: прочитайте cms_section_list заново');
            }
            CmsSiteSectionOrder::find()->andWhere(['cms_tree_id' => $treeId])->exists() || $this->order($treeId, $state->ids());
            $this->order($treeId, $ids);

            return true;
        });
    }

    /** Коды всех секций страницы в новом порядке. @param list<string> $codes @return list<int> */
    public function listed(PageState $state, array $codes): array
    {
        $known = array_flip($state->codes());
        if ($unknown = array_diff($codes, array_keys($known))) {
            throw $this->unknown((string) reset($unknown));
        }
        if (count($codes) !== count(array_unique($codes)) || count($codes) !== count($known)) {
            $lost = array_diff(array_keys($known), $codes);
            throw new ChangeError('order', $lost ? 'В codes нет секций: '.($this->canRead() ? implode(', ', $lost) : count($lost)).'. Передайте весь список' : 'В codes код повторяется. Передайте весь список, каждую секцию один раз');
        }
        $ids = array_combine($state->codes(), $state->ids());

        return array_map(fn ($code) => $ids[$code], $codes);
    }

    public function assertSplittable(CmsTree $tree): void
    {
        if (PageState::isPage($tree)) {
            throw new ChangeError('split', 'Страница уже собрана из секций');
        }
        if (PageState::of((int) $tree->id)->sections) {
            throw new ChangeError('split', 'На странице уже есть опубликованные секции, хотя вид у неё другой. Посмотрите их через cms_section_list и включите вид site-sections');
        }
    }

    /** @param array<string, mixed> $content @param array<string, mixed> $facts */
    public function insert(CmsSiteSection $section, array $content, array $facts, string $note = ''): CmsSiteSectionVersion
    {
        $version = new CmsSiteSectionVersion(['cms_site_section_id' => $section->id, 'version' => 1 + (int) CmsSiteSectionVersion::find()->andWhere(['cms_site_section_id' => $section->id])->max('version')]);
        foreach ($content as $name => $value) {
            in_array($name, CmsSiteSectionVersion::CONTENT, true) and $version->$name = $value === '' ? null : $value;
        }
        $version->facts = json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $version->search_text = VisibleText::of(implode(' ', array_filter(AuthorHtml::split($content['html']), 'is_string')));
        $version->client = $this->client;
        $version->note = $note;
        $this->save($version);

        return $version;
    }

    // ---------- на сайт ----------

    /** Указатель на редакцию без проверок: их для всей страницы сразу делает тот, кто вызывает. @param int $versionId 0 — убрать с сайта */
    public function point(CmsSiteSection $section, int $versionId): void
    {
        $section->current_version_id = $versionId ?: null;
        $this->save($section);
        $this->touch((int) $section->cms_tree_id);
    }

    /** @param list<int> $ids */
    public function order(int $treeId, array $ids): CmsSiteSectionOrder
    {
        $order = new CmsSiteSectionOrder(['cms_tree_id' => $treeId, 'sections' => implode(',', $ids), 'client' => $this->client]);
        $this->save($order);
        $this->touch($treeId);

        return $order;
    }

    /** Дата страницы для карты сайта. Кеш раздела сбрасывает Revisions::together(). */
    private function touch(int $treeId): void
    {
        $user = \Yii::$app->has('user') && !\Yii::$app->user->isGuest ? (int) \Yii::$app->user->id : null;
        CmsTree::updateAll(['updated_at' => time()] + ($user ? ['updated_by' => $user] : []), ['id' => $treeId]);
    }

    /**
     * Правка сразу на сайте: замок страницы, правка, проверка всей страницы, право на скрипт — и только потом конец транзакции.
     *
     * @template T
     * @param callable(PageState, CmsTree): T $change
     * @return T
     */
    public function change(int $treeId, Access $access, callable $change): mixed
    {
        self::assertEnabled();
        $revisions = Revisions::instance() ?? throw new ChangeError('no_history', 'История текстов на этом сайте выключена, секции без неё не меняются');
        $tree = $this->tree($treeId);
        try {
            $result = $revisions->together([$tree], function (array $models) use ($treeId, $access, $change) {
                $tree = $models[Revisions::TREE.':'.$treeId] ?? throw new ChangeError('gone', "раздел #$treeId: на этом сайте такого номера нет");
                $before = PageSnapshot::now($tree);
                $result = $change($before->state, $tree);
                $after = new PageSnapshot($before->view, $before->text, PageState::of($treeId));
                if ($errors = $this->errors($after->state)) {
                    throw new ChangeError('page', 'Ничего не изменено', $errors);
                }
                if ($added = PageSnapshot::added($before, $after)) {
                    $access->assert(ChangeSets::SCRIPT, 'на странице появляется или меняется то, что выполняет код'.($access->has('cms.tree.read') ? ': '.mb_substr(mb_scrub($added[0]), 0, 120) : ''));
                }

                return $result;
            });
        } catch (RevisionException $error) {
            throw new ChangeError($error->reason, $error->getMessage());
        }
        \Yii::$app->skeeks->site && TagDependency::invalidate(\Yii::$app->cache, \Yii::$app->skeeks->site->cacheTag);

        return $result;
    }

    // ---------- проверка страницы целиком ----------

    /** @return list<string> с чем страницу опубликовать нельзя */
    public function errors(PageState $state): array
    {
        $errors = [];
        if (count($state->sections) > $this->blocks->maxSections) {
            $errors[] = 'На странице '.count($state->sections)." секций, можно не больше {$this->blocks->maxSections}";
        }
        $size = array_sum(array_column($state->sections, 'size'));
        if ($size > $this->blocks->pageBytes) {
            $errors[] = 'Все секции страницы вместе — '.ceil($size / 1024).' КБ HTML, можно не больше '.intdiv($this->blocks->pageBytes, 1024).' КБ';
        }
        $places = [];
        foreach ($state->sections as $section) {
            foreach ([$section['code'], ...$section['facts']['parts']] as $code) {
                $places[$code][] = "«{$section['code']}»";
            }
        }
        foreach ($places as $code => $sections) {
            count($sections) > 1 && !$this->canRead() and $errors[] = 'Код секции или data-part внутри неё на странице не один раз (какой — видно с правом cms.tree.read)';
            count($sections) > 1 && $this->canRead() and $errors[] = 'Код «'.mb_substr((string) $code, 0, 40).'» на странице не один раз: секции '.implode(', ', array_unique($sections));
        }

        return array_values(array_unique($errors));
    }

    /** @return list<string> что автору стоит поправить: сохранить это не мешает */
    public function warnings(PageState $state, ?SiteBlocks $blocks = null, ?array $only = null): array
    {
        $warnings = [];
        if (!$this->canRead()) {
            return $warnings;
        }
        $sections = $state->sections;
        if ($sections && !$state->shown(Period::now())) {
            $warnings[] = 'Все секции скрыты или вне срока: у страницы с этим видом посетитель увидит пустое место, прежний текст раздела не появится';
        }
        $h1 = array_filter($sections, fn ($section) => $section['facts']['h1'] > 0);
        if (array_sum(array_map(fn ($section) => $section['facts']['h1'], $h1)) > 1) {
            $warnings[] = 'На странице больше одного <h1>: секции «'.implode('», «', array_column($h1, 'code')).'»';
        }
        $ids = [];
        foreach ($sections as $id => $section) {
            foreach ($section['facts']['ids'] as $name) {
                $ids[$name][] = $section['code'];
            }
            if ($section['facts']['parts']) {
                $warnings[] = "Секция «{$section['code']}»: внутри стоят свои data-part (".implode(', ', array_map(fn ($part) => mb_substr($part, 0, 40), $section['facts']['parts'])).'). Лучше сделать из них отдельные секции';
            }
            if ((string) $section['facts']['root_id'] === '' && $state->anchor($id) === '') {
                $warnings[] = "Секция «{$section['code']}»: id=\"{$section['code']}\" уже стоит у другого элемента, ссылка #{$section['code']} ведёт к нему";
            }
        }
        foreach ($ids as $name => $codes) {
            count($codes) > 1 and $warnings[] = 'id="'.mb_substr((string) $name, 0, 40).'" повторяется в секциях «'.implode('», «', $codes).'»';
        }
        $blocks ??= $this->blocks;
        foreach ($state->texts($only === null ? $state->ids() : array_values(array_intersect($state->ids(), $only)), ['html']) as $id => ['html' => $text]) {
            $html = new SectionHtml($text);
            $title = "Секция «{$sections[$id]['code']}»";
            $html->hasStyle and $warnings[] = "$title: стили лучше держать в поле css, а не в <style> внутри HTML";
            $html->hasScript and $warnings[] = "$title: скрипт лучше держать в поле js, а не в <script> внутри HTML";
            if (stripos($text, '<'.AuthorHtml::TAG) !== false) {
                foreach ([...$blocks->checkText($text, $sections[$id]['code']), ...$blocks->textErrors($text, $sections[$id]['code'])] as $issue) {
                    $warnings[] = "$title — $issue";
                }
                // Кроме заголовка и ссылок рядом ничего нет: без блока от секции останется пустое место с названием.
                $around = implode(' ', array_filter(AuthorHtml::split($text), 'is_string'));
                if (Pcre::match('~<h[1-6][\s>]~i', $around) && !Pcre::match('~<(img|picture|video|svg|iframe|form)\b~i', $around) && VisibleText::of(Pcre::replace('~<(h[1-6]|a)\b[^>]*>.*?</\1\s*>~is', ' ', $around)) === '') {
                    $warnings[] = "$title: если блоку нечего показать, заголовок рядом с ним останется. Перенесите заголовок в обёртку шаблона блока";
                }
            }
        }

        return $warnings;
    }

    /**
     * Где прежний текст страницы из секций посетитель всё же увидит: эти виды родительской страницы выводят тексты подразделов сами.
     *
     * @return list<string>
     */
    public function leaks(CmsTree $tree): array
    {
        $parent = trim((string) $tree->description_full.$tree->description_short) === '' ? null : $tree->parent;
        if (!$parent || !$this->canRead()) {
            return [];
        }
        $view = $parent->view_file ?: ($parent->treeType ? ($parent->treeType->view_file ?: $parent->treeType->code) : '');
        $home = $view === 'home' && (string) (\Yii::$app->view->theme->home_view_file ?? '') === 'default';

        return $view === 'content-landing' || $home
            ? ["Страница «{$parent->name}» выводит тексты своих подразделов: там останется прежний текст этого раздела, а не секции. Уберите его или смените вид той страницы"] : [];
    }

    private function save(\yii\db\ActiveRecord $record): void
    {
        if (!$record->save()) {
            throw new ChangeError('not_valid', implode(' ', $record->getFirstErrors()));
        }
    }
}
