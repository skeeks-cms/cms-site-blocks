<?php
// Вызов инструментов через cms-mcp, как это делает REST: права ключа, проверка change_set_id, история с именем программы.
use skeeks\cms\models\{CmsContentElement, CmsTheme, CmsTree, CmsUser};
use skeeks\siteblocks\models\{CmsSiteChangeSet, CmsSiteChangeSetItem, CmsSiteView, CmsSiteViewVersion};

/** Ключ OAuth с этими правами. */
final class TestKey
{
    public int $client_id = 7;
    public object $client;
    public function __construct(private readonly array $scopes, string $name = 'Помощник') { $this->client = (object) ['name' => $name]; }
    public function getClient(): object { return $this->client; }
    public function hasScope($scope): bool { return in_array($scope, $this->scopes, true); }
}
const SCOPES = ['cms.view.read', 'cms.view.write', 'cms.tree.read', 'cms.tree.write', 'cms.content.read', 'cms.content.write', 'cms.theme.read', 'cms.theme.write'];

function keyOf(array $without = [], string $name = 'Помощник'): TestKey
{
    return new TestKey(array_values(array_diff(SCOPES, $without)), $name);
}
/** Новый запрос к API: память процесса о шаблонах сброшена. */
function call(string $tool, array $arguments = [], ?TestKey $key = null): array
{
    Fixture::page();

    return Yii::$app->cmsMcp->executeTool($tool, $arguments, $key ?? keyOf());
}
/** Отказ с этими словами; ошибка PHP или базы отказом не считается. */
function denied(string $says, callable $do): string
{
    try {
        $do();
    } catch (yii\base\UserException|skeeks\siteblocks\BlockError $error) {
        ok(str_contains($error->getMessage(), $says), "ждали «{$says}», отказ другой: ".$error->getMessage());

        return $error->getMessage();
    }
    throw new Exception("не отказано: $says");
}
/** Не хватает права. */
function barred(string $right, callable $do): string
{
    try {
        $do();
    } catch (yii\web\ForbiddenHttpException $error) {
        ok(str_contains($error->getMessage(), $right), $error->getMessage());

        return $error->getMessage();
    }
    throw new Exception("пропустило без $right");
}
/** Ключ со всеми правами и правом на скрипты. */
function scripter(string $name = 'Помощник'): TestKey
{
    return new TestKey([...SCOPES, 'cms.view.script'], $name);
}
/** Сотрудник с полными правами: без него история не знает автора, а инструменты закрыты. */
function person(string $name = 'Анна'): CmsUser
{
    $db = Yii::$app->db;
    $db->createCommand()->insert('{{%cms_user}}', ['auth_key' => bin2hex(random_bytes(16)), 'cms_site_id' => Fixture::$site->id, 'first_name' => $name, 'last_name' => 'Испытаний', 'is_active' => 1])->execute();
    $id = (int) $db->lastInsertID;
    $db->createCommand()->insert('{{%auth_assignment}}', ['item_name' => 'root', 'cms_user_id' => $id])->execute();
    Yii::$app->user->setIdentity($user = CmsUser::findOne($id));

    return $user;
}
/** Сотрудник, который правит разделы, но скрипты — только если дать это право. Роль у каждого процесса своя: соседние испытания снимают с неё права. */
function editor(string $name = 'Борис', bool $script = false): CmsUser
{
    $auth = Yii::$app->authManager;
    $role = 'sx-editor-'.getmypid().($script ? '-script' : '');
    $db = Yii::$app->db;
    foreach ([$role => 1, 'cms.admin-access' => 2, 'cms/admin-tree' => 2, 'cms/admin-tree/update' => 2, 'cmsSiteBlocks/script' => 2] as $item => $type) {
        $db->createCommand('INSERT IGNORE INTO {{%auth_item}} (name, type, description, created_at, updated_at) VALUES (:n, :t, :n, 0, 0)', [':n' => $item, ':t' => $type])->execute();
        $type === 2 && ($script || $item !== 'cmsSiteBlocks/script') and $db->createCommand('INSERT IGNORE INTO {{%auth_item_child}} (parent, child) VALUES (:p, :c)', [':p' => $role, ':c' => $item])->execute();
    }
    $user = person($name);
    $db->createCommand()->update('{{%auth_assignment}}', ['item_name' => $role], ['cms_user_id' => $user->id])->execute();
    enter($user);

    return $user;
}
/** Дальше действует этот сотрудник. */
function enter(?CmsUser $user): void
{
    Yii::$app->cache->flush(); // права помнит кеш
    Yii::$app->set('authManager', Yii::$app->getComponents()['authManager']);
    Yii::$app->user->setIdentity($user);
}
function theme(): CmsTheme
{
    $db = Yii::$app->db;
    $db->createCommand()->insert('{{%cms_theme}}', ['cms_site_id' => Fixture::$site->id, 'code' => 'unify', 'is_active' => 1, 'priority' => 1, 'config' => serialize(['header' => 'custom', 'header_custom_html' => '<p>Шапка</p>', 'css_code' => '.a{color:red}'])])->execute();

    return CmsTheme::findOne((int) $db->lastInsertID);
}
/** Текст прямо из базы: как его увидит следующий посетитель. */
function stored(string $type, int $id, string $field): ?string
{
    if ($type === 'cms_theme') {
        $config = unserialize((new yii\db\Query)->select('config')->from('{{%cms_theme}}')->where(['id' => $id])->scalar());

        return $config[$field] ?? null;
    }

    return (new yii\db\Query)->select($field)->from("{{%$type}}")->where(['id' => $id])->scalar();
}
/** Всё, что видит посетитель и что меняет набор, одним отпечатком. */
function siteState(): string
{
    $db = Yii::$app->db;
    $id = (int) Fixture::$site->id;

    return md5(serialize([
        $db->createCommand("SELECT id, description_short, description_full, meta_title, meta_description, name, active FROM {{%cms_tree}} WHERE cms_site_id = $id ORDER BY id")->queryAll(),
        $db->createCommand("SELECT id, description_short, description_full, meta_title, meta_description, name, active FROM {{%cms_content_element}} WHERE cms_site_id = $id ORDER BY id")->queryAll(),
        $db->createCommand("SELECT id, config FROM {{%cms_theme}} WHERE cms_site_id = $id ORDER BY id")->queryAll(),
        $db->createCommand("SELECT id, current_version_id, is_active FROM {{%cms_site_view}} WHERE cms_site_id = $id ORDER BY id")->queryAll(),
        // Место, которого на сайте ещё не было, посетитель не видит.
        $db->createCommand("SELECT id, place, scope_type, scope_id, cms_site_view_id, current_version_id FROM {{%cms_site_view_place}} WHERE cms_site_id = $id AND is_active = 1 ORDER BY id")->queryAll(),
    ]));
}
function newSet(string $name = 'Набор'): int
{
    return call('cms_change_set_save', ['name' => $name.' '.bin2hex(random_bytes(4))])['change_set']['id'];
}
function setState(int $id): int
{
    return (int) CmsSiteChangeSet::findOne($id)->draft_state;
}
function publishSet(int $id): array
{
    return call('cms_change_set_publish', ['change_set_id' => $id, 'change_set_state' => setState($id)]);
}
/** Правка текста так, как её делает сотрудник в админке. */
function byHand(string $type, int $id, string $field, string $text): void
{
    $class = ['cms_tree' => CmsTree::class, 'cms_content_element' => CmsContentElement::class, 'cms_theme' => CmsTheme::class][$type];
    $record = $class::findOne($id);
    if ($type === 'cms_theme') {
        $record->config = [$field => $text] + (array) $record->config;
    } else {
        $record->$field = $text;
    }
    ok($record->save(true, [$type === 'cms_theme' ? 'config' : $field]), implode(' ', $record->getFirstErrors()));
}
