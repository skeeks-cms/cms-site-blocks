<?php
// Хранилище Composer из установленных пакетов: описание — из installed.json, файлы — из тех же папок.
// Второй параметр — «old»: ядро прежнего выпуска, на которое пакет встать не должен.
[, $root] = $argv;
$old = ($argv[2] ?? '') === 'old';
define('OWN', ['skeeks/cms' => $old ? ['/base/cms', '6.4.9.113'] : ['/wt/cms', '6.4.9.114'], 'skeeks/cms-mcp' => ['/wt/cms-mcp', '1.0.37'], 'skeeks/cms-theme-unify-v2' => ['/wt/cms-theme-unify-v2', '2.2.2.14']]);
$installed = json_decode(file_get_contents('/ro/vendor/composer/installed.json'), true)['packages'];
$packages = [];
foreach ($installed as $package) {
    $dir = realpath('/ro/vendor/composer/'.$package['install-path']) ?: '/ro/shared/'.$package['name'];
    if (isset(OWN[$package['name']])) {
        [$dir, $package['version']] = OWN[$package['name']];
        $package['version_normalized'] = $package['version'].(substr_count($package['version'], '.') < 3 ? '.0' : '');
    }
    if (!is_dir($dir)) {
        continue;
    }
    unset($package['source'], $package['install-path'], $package['installation-source']);
    $package['dist'] = ['type' => 'path', 'url' => $dir, 'reference' => 'local'];
    $package['transport-options'] = ['symlink' => false, 'relative' => false];
    // Файлы на стенде новее описания: загрузка классов и настройки — по composer.json в самой папке.
    if (str_starts_with($package['name'], 'skeeks/') && is_file("$dir/composer.json")) {
        $own = json_decode(file_get_contents("$dir/composer.json"), true);
        foreach (['require', 'autoload', 'extra', 'conflict'] as $key) {
            $package[$key] = $own[$key] ?? [];
        }
        // Том стенда старее кода пакетов, поэтому между собой и с библиотеками соседи не сверяются. Настоящими остаются
        // требования самого пакета и конфликт темы с ядром.
        foreach ($package['require'] as $name => $constraint) {
            $package['require'][$name] = preg_match('~^(php|ext-.*)$~', $name) ? $constraint : '*';
        }
        $package['conflict'] = $package['name'] === 'skeeks/cms-theme-unify-v2' ? $package['conflict'] : [];
    }
    $packages[$package['name']][$package['version']] = $package;
}
foreach (['keepsuit/liquid' => '0.14.1', 'brick/math' => null] as $name => $version) {
    $lock = json_decode(file_get_contents('/wt/cms-site-blocks/tests/composer.lock'), true)['packages'];
    foreach ($lock as $package) {
        if ($package['name'] === $name && !isset($packages[$name])) {
            unset($package['source']);
            $package['dist'] = ['type' => 'path', 'url' => "/wt/cms-site-blocks/tests/vendor/$name", 'reference' => 'local'];
            $package['transport-options'] = ['symlink' => false, 'relative' => false];
            $packages[$name][$package['version']] = $package;
        }
    }
}
@mkdir("$root/repo");
file_put_contents("$root/repo/packages.json", json_encode(['packages' => array_map(fn ($list) => (object) $list, $packages)], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
$site = json_decode(file_get_contents('/ro/app/composer-fast.json'), true);
$path = fn (string $dir, string $name, string $version) => ['type' => 'path', 'url' => $dir, 'options' => ['symlink' => false, 'versions' => [$name => $version]]];
$site['repositories'] = [
    $path('/wt/cms-site-blocks', 'skeeks/cms-site-blocks', '1.0.0'),
    ['type' => 'composer', 'url' => "file://$root/repo"], ['packagist.org' => false],
];
foreach ($site['require'] as $name => $constraint) {
    $site['require'][$name] = str_starts_with($name, 'skeeks/') ? '*@dev' : $constraint;
}
$site['require'] = ['skeeks/cms-site-blocks' => '^1.0', 'skeeks/cms' => $old ? '*' : '^6.4.9.114', 'skeeks/cms-theme-unify-v2' => '^2.2.2.12'] + $site['require'];
unset($site['scripts'], $site['require-dev'], $site['config']['platform']);
file_put_contents("$root/composer.json", json_encode($site, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo 'пакетов в хранилище: '.count($packages)."\n";
