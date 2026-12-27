<?php
// Кладётся в корень копии сайта (example.php). /?stand-login=<ключ>&go=/~sx/… — вход сотрудником стенда; без ключа ничего не делает.
return static function ($app): void {
    if (!$app instanceof yii\web\Application) {
        return;
    }
    // Пункт меню без имени в настройках проекта: на стенде замечания PHP — ошибки, и меню админки из-за него не строилось бы.
    $app->on(yii\base\Application::EVENT_BEFORE_ACTION, static function () {
        $menu = skeeks\cms\backend\BackendComponent::getCurrent()?->menu;
        $menu and $menu->data = array_filter((array) $menu->data, 'is_string', ARRAY_FILTER_USE_KEY);
    });
    $people = json_decode((string) @file_get_contents(ROOT_DIR.'/login.json'), true) ?: [];
    $app->on(yii\base\Application::EVENT_BEFORE_REQUEST, static function () use ($app, $people) {
        if (is_string($_GET['stand-js'] ?? null)) { // сломанный или целый sections.js — browser-window.php
            $package = ROOT_DIR.'/vendor/skeeks/cms-site-blocks';
            $code = file_get_contents('/wt/cms-site-blocks/src/assets/admin/sections.js'); // папка файлов на сайте может быть ссылкой на пакет
            if ($change = (require "$package/tests/stand/browser-window.php")[$_GET['stand-js']] ?? null) {
                substr_count($code, $change[0]) === 1 or throw new RuntimeException('НЕТ МЕСТА: '.$_GET['stand-js']);
                $code = str_replace($change[0], $change[1], $code);
            }
            foreach (glob(ROOT_DIR.'/frontend/web/assets/*/sections.js') as $file) {
                file_put_contents($file, $code);
            }
            is_file("$package/tests/stand/browser-window.js") and copy("$package/tests/stand/browser-window.js", ROOT_DIR.'/frontend/web/assets/browser-window.js');
        }
        $id = is_string($_GET['stand-login'] ?? null) ? $people[$_GET['stand-login']] ?? 0 : 0;
        if ($id) {
            skeeks\cms\models\CmsUser::updateAll(['last_activity_at' => time(), 'last_admin_activity_at' => time()], ['id' => $id]); // иначе админка попросит пароль
            $app->user->login(skeeks\cms\models\CmsUser::findOne($id));
            $go = (string) ($_GET['go'] ?? '/');
            $app->response->redirect(str_starts_with($go, '/') && !str_starts_with($go, '//') ? $go : '/')->send();
            exit;
        }
    });
};
