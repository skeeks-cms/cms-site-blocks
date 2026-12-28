<?php
// Сайт стенда №6 через HTTP: ключ помощника, запросы к /cms/rest-api и страницы. Общее для rest.php и srest.php.
require __DIR__.'/boot.php';
require __DIR__.'/key.php';
use skeeks\cms\models\CmsSite;

$db = Yii::$app->db;
$site = CmsSite::findOne(6);
Fixture::$site = $site;
Fixture::enter($site);
$user = person('Анна');
$db->createCommand()->insert('{{%cms_oauth_client}}', ['client_id' => 'stand-'.bin2hex(random_bytes(4)), 'secret_hash' => 'x', 'name' => 'Помощник', 'is_active' => 1])->execute();
$token = bin2hex(random_bytes(24));
$db->createCommand()->insert('{{%cms_oauth_access_token}}', ['client_id' => $db->lastInsertID, 'cms_user_id' => $user->id, 'token_hash' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($token), 'scopes' => json_encode([...SCOPES, 'cms.view.script', 'cms.site_contact.read', 'cms.site_contact.write']), 'expires_at' => time() + 3600])->execute();

$other = bin2hex(random_bytes(24)); // тот же помощник без права на скрипты
$db->createCommand("INSERT INTO {{%cms_oauth_access_token}} (client_id, cms_user_id, token_hash, scopes, expires_at) SELECT client_id, cms_user_id, :hash, :scopes, expires_at FROM {{%cms_oauth_access_token}} WHERE token_hash=:old", [':hash' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($other), ':scopes' => json_encode(SCOPES), ':old' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($token)])->execute();

/** @return array{0: int, 1: string, 2: string} код, тело, заголовки */
function http(string $path, array $options = []): array
{
    $curl = curl_init('http://127.0.0.1:8094'.$path);
    curl_setopt_array($curl, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140', CURLOPT_TIMEOUT => 30]);
    $answer = (string) curl_exec($curl);
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);

    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), substr($answer, $size), substr($answer, 0, $size)];
}
$rest = function (string $tool, array $arguments = [], int $status = 200, ?string $key = null) use ($token): array {
    $token = $key ?? $token;
    [$code, $body] = http("/cms/rest-api/tools/$tool", [CURLOPT_POSTFIELDS => json_encode($arguments, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ['Host: stand.test', 'Content-Type: application/json', "Authorization: Bearer $token"]]);
    same($status, $code, "$tool: $body");
    $answer = json_decode($body, true, 64, JSON_THROW_ON_ERROR);

    return $status === 200 ? $answer['data'] : $answer;
};
/** Путь страницы из ссылки предпросмотра: адрес у сайта стенда другой. */
$local = fn (string $url) => (string) preg_replace('~^https?://[^/]+~', '', $url) ?: '/';
$hook = function (?string $code): void {
    $code === null ? @unlink(ROOT_DIR.'/hook.php') : file_put_contents(ROOT_DIR.'/hook.php', "<?php\nreturn function (\$app) {\n$code\n};\n");
};
