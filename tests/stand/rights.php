<?php
// Скидки по ролям: расчёт, который не читает права ради роли по умолчанию, обязан совпасть с прежним — спросить checkAccess() о каждой роли.
use skeeks\cms\models\CmsUser;
use skeeks\cms\rbac\CmsManager;
use skeeks\cms\shop\helpers\ProductPriceHelper;
use skeeks\cms\shop\models\ShopDiscount;
use yii\rbac\{Role, Rule};

class RightsAllow extends Rule
{
    public function execute($user, $item, $params)
    {
        return true;
    }
}
class RightsDeny extends Rule
{
    public function execute($user, $item, $params)
    {
        return false;
    }
}
/** Считает вопросы о правах. */
class RightsManager extends CmsManager
{
    public int $asked = 0;

    public function checkAccess($userId, $permissionName, $params = [])
    {
        $this->asked++;

        return parent::checkAccess($userId, $permissionName, $params);
    }
}
$db = Yii::$app->db;
$site = (int) Fixture::$site->id;
$key = 'sx-right-'.Fixture::$key;
$add = function (string $table, array $row) use ($db): int {
    $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute();

    return (int) $db->lastInsertID;
};
foreach (['можно' => new RightsAllow, 'нельзя' => new RightsDeny] as $name => $rule) {
    $rule->name = "$key-$name";
    $add('auth_rule', ['name' => $rule->name, 'data' => serialize($rule), 'created_at' => 0, 'updated_at' => 0]);
}
$roles = ['общая' => null, 'можно' => "$key-можно", 'нельзя' => "$key-нельзя", 'старшая' => null, 'младшая' => null, 'чужая' => null];
foreach ($roles as $name => $rule) {
    $add('auth_item', ['name' => "$key-$name", 'type' => 1, 'description' => $name, 'rule_name' => $rule, 'created_at' => 0, 'updated_at' => 0]);
}
$add('auth_item_child', ['parent' => "$key-старшая", 'child' => "$key-младшая"]);
// Скидки: название => роли. Последняя — чужого сайта.
$discounts = [];
foreach (['без ролей' => [], 'гость' => ['guest'], 'покупатель' => ['user'], 'сотрудник' => ['worker'], 'полные права' => ['root'], 'старшая' => ["$key-старшая"], 'потомок' => ["$key-младшая"], 'чужая' => ["$key-чужая"],
    'общая' => ["$key-общая"], 'можно' => ["$key-можно"], 'нельзя' => ["$key-нельзя"], 'гость и чужая' => ["$key-чужая", 'guest'], 'нельзя и можно' => ["$key-нельзя", "$key-можно"], 'покупатель и потомок' => ['user', "$key-младшая"]] as $name => $own) {
    $discounts[$name] = $add('shop_discount', ['cms_site_id' => $site, 'name' => $name, 'is_active' => 1, 'value' => 1, 'value_type' => 'P', 'currency_code' => 'RUB', 'assignment_type' => 'product', 'priority' => count($discounts)]);
    foreach ($own as $role) {
        $add('shop_discount2auth_item', ['shop_discount_id' => $discounts[$name], 'auth_item_name' => $role]);
    }
}
$people = ['гость' => null];
foreach (['покупатель' => ['user'], 'без роли' => [], 'сотрудник' => ['worker', 'user'], 'полные права' => ['root'], 'старшая' => ["$key-старшая"], 'по правилам' => ["$key-можно", "$key-нельзя"]] as $name => $own) {
    $people[$name] = $add('cms_user', ['auth_key' => bin2hex(random_bytes(16)), 'cms_site_id' => $site, 'first_name' => $name, 'is_active' => 1]);
    foreach ($own as $role) {
        $add('auth_assignment', ['item_name' => $role, 'cms_user_id' => $people[$name]]);
    }
}
$wasAuth = Yii::$app->components['authManager'];
$list = new ReflectionProperty(ProductPriceHelper::class, '_shopDiscounts');
/** Открыл страницу один покупатель, заказ другого; список скидок — как его отбирает магазин или весь. Ответ: [новый расчёт, прежний, сколько раз спросили о правах]. */
$ask = function (array $default, string $visitor, string $buyer, bool $isWhole) use ($people, $wasAuth, $list, $discounts, $site): array {
    Yii::$app->set('authManager', ['class' => RightsManager::class, 'defaultRoles' => $default] + $wasAuth);
    Yii::$app->user->setIdentity($people[$visitor] ? CmsUser::findOne($people[$visitor]) : null);
    $list->setValue(null, $isWhole ? ShopDiscount::find()->andWhere(['cms_site_id' => $site])->orderBy('id')->all() : false);
    $auth = Yii::$app->authManager;
    $new = array_keys(ProductPriceHelper::getUserShopDiscounts($people[$buyer]));
    $asked = $auth->asked;
    $old = [];
    foreach (ProductPriceHelper::getShopDiscounts() as $discount) {
        foreach ($discount->cmsUserRoles as $role) {
            if ($auth->checkAccess($people[$buyer], $role->name)) {
                $old[] = $discount->id;
                break;
            }
        }
    }
    $names = array_flip($discounts);
    $name = fn (array $ids) => array_map(fn ($id) => $names[$id], $ids);

    return [$name($new), $name($old), $asked];
};
$defaults = ['как в ядре' => ['guest'], 'пусто' => [], 'гость и покупатель' => ['guest', 'user'], 'роль с правилом «можно»' => ['guest', "$key-можно"], 'роль с правилом «нельзя»' => ["$key-нельзя", 'guest'], 'обе с правилом и общая' => ["$key-нельзя", "$key-можно", "$key-общая"],
    'младшая' => ["$key-младшая"], 'старшая' => ["$key-старшая"], 'роли нет в базе' => ["$key-нет", 'guest']];
test('rights.same', function () use ($ask, $defaults, $people) {
    $count = 0;
    foreach ($defaults as $how => $default) {
        foreach (array_keys($people) as $visitor) {
            foreach (array_keys($people) as $buyer) {
                foreach ([false, true] as $isWhole) {
                    [$new, $old] = $ask($default, $visitor, $buyer, $isWhole);
                    same($old, $new, "роли по умолчанию: $how; открыл: $visitor; покупатель: $buyer; ".($isWhole ? 'все скидки' : 'скидки посетителя'));
                    $count++;
                }
            }
        }
    }
    echo "  сверок $count\n";
});
test('rights.known', function () use ($ask, $key) {
    // Ответы, названные заранее: сверка двух расчётов не заметила бы общей ошибки.
    $of = fn (array $default, string $who, bool $isWhole = true) => $ask($default, $who, $who, $isWhole)[0];
    same(['гость', 'гость и чужая'], $of(['guest'], 'гость', false), 'гость');
    same(['гость', 'гость и чужая'], $of(['guest'], 'без роли'), 'вошедший без роли');
    same(['гость', 'покупатель', 'гость и чужая', 'покупатель и потомок'], $of(['guest'], 'покупатель'), 'покупатель');
    same(['гость', 'старшая', 'потомок', 'гость и чужая', 'покупатель и потомок'], $of(['guest'], 'старшая'), 'роль, в которую входит другая');
    same(['гость', 'можно', 'гость и чужая', 'нельзя и можно'], $of(['guest'], 'по правилам'), 'роли с правилами');
    same([], $of([], 'гость'), 'ролей по умолчанию нет');
    same(['гость', 'гость и чужая'], $of(["$key-нельзя", 'guest'], 'гость'), 'правило роли по умолчанию запрещает');
    same(['гость', 'можно', 'гость и чужая', 'нельзя и можно'], $of(["$key-можно", 'guest'], 'гость'), 'правило роли по умолчанию разрешает');
});
test('rights.asked', function () use ($ask) {
    same(0, $ask(['guest'], 'гость', 'гость', false)[2], 'ради скидок гостя права не читаются');
    ok($ask(['guest'], 'покупатель', 'покупатель', false)[2] > 0, 'о роли покупателя спрашивают ядро');
});
Yii::$app->set('authManager', $wasAuth);
Yii::$app->user->setIdentity(null);
$list->setValue(null, false);
$db->createCommand()->delete('{{%shop_discount}}', ['id' => $discounts])->execute();
foreach (['auth_item', 'auth_rule'] as $table) {
    $db->createCommand()->delete('{{%'.$table.'}}', ['like', 'name', "$key-%", false])->execute();
}
