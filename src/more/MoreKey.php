<?php
namespace skeeks\siteblocks\more;

use skeeks\siteblocks\Pcre;
use yii\web\Request;

/**
 * Подписанный ключ кнопки «Показать ещё»: какой блок стоит на странице и что на ней открыто. Параметры блока приходят обратно только в нём, поэтому посетитель не
 * попросит то, чего автор на страницу не ставил.
 *
 * Ключ — не право: видимость, наличие и цену порция проверяет заново для того, кто пришёл. О посетителе в нём ничего нет, а меняется он раз в сутки.
 */
final class MoreKey
{
    private const VERSION = 1;
    /** Ключ действует от одного до двух таких сроков: срок в нём круглый, иначе он менялся бы с каждым показом. */
    private const SECONDS = 86400;
    public const MAX_BYTES = 8192;

    /**
     * @param array<string, string> $attributes признаки тега блока, как их написал автор
     * @param array{0: string, 1: int, 2: int}|null $page что открыто (CurrentPage::reference()); null — блок от страницы не зависит
     * @param string $mark редакция шаблона и его фрагментов
     */
    public function __construct(public readonly array $attributes, public readonly ?array $page, public readonly string $mark) {}

    /** @return string|null null — у сайта нет секрета, или параметры слишком длинные: кнопки тогда нет */
    public function sign(int $siteId, ?int $now = null): ?string
    {
        $secret = self::secret();
        if ($secret === null) {
            return null;
        }
        $until = (intdiv($now ?? time(), self::SECONDS) + 2) * self::SECONDS;
        $data = self::encode(json_encode([self::VERSION, $until, $this->attributes, $this->page, $this->mark], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $key = $data.'.'.self::signature($data, $siteId, $secret);

        return strlen($key) <= self::MAX_BYTES ? $key : null;
    }

    /** @return self|null null — подпись не та, сайт другой или срок вышел: какая из причин, снаружи не видно */
    public static function verify(string $key, int $siteId, ?int $now = null): ?self
    {
        $secret = self::secret();
        if ($secret === null || strlen($key) > self::MAX_BYTES || !Pcre::match('~^([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]{43})$~D', $key, $m)
            || !hash_equals(self::signature($m[1], $siteId, $secret), $m[2])) {
            return null;
        }
        // Дальше — свои данные: их писал sign().
        [$version, $until, $attributes, $page, $mark] = json_decode((string) base64_decode(strtr($m[1], '-_', '+/')), true, 8, JSON_THROW_ON_ERROR) + [0, 0, [], null, ''];

        return $version === self::VERSION && $until > ($now ?? time()) ? new self($attributes, $page, $mark) : null;
    }

    private static function signature(string $data, int $siteId, string $secret): string
    {
        return self::encode(hash_hmac('sha256', "$siteId.$data", $secret, true));
    }

    /**
     * Секрет этой установки, отдельный от остальных назначений. Вместе с ключом приложения — доступ к базе: у сайтов на общем коде ключ приложения и номер сайта бывают
     * одинаковыми, а база у каждого своя.
     */
    private static function secret(): ?string
    {
        $request = \Yii::$app->get('request', false);
        $key = $request instanceof Request && $request->enableCookieValidation ? (string) $request->cookieValidationKey : '';
        $db = \Yii::$app->db;

        return $key === '' ? null : hash_hmac('sha256', json_encode(['site-blocks-more', $db->dsn, (string) $db->username, (string) $db->password], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), $key, true);
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
