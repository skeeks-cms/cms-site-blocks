<?php
namespace skeeks\siteblocks\preview;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\models\CmsSiteChangeSet;

/**
 * Подпись ссылки просмотра: один набор, одна страница, 30 минут. Секрет свой у каждого набора и лежит в базе, поэтому ссылка не
 * подходит ни к другому сайту, ни к другому набору, а после публикации или закрытия набора не действует.
 */
final class PreviewLink
{
    public const PARAM = 'sx-preview';
    public const SECONDS = 1800;

    private function __construct(public readonly int $setId, public readonly ?int $at) {}

    /** @param string $url адрес страницы сайта, полный или от корня @param int|null $at на какой момент смотреть сроки блоков */
    public static function sign(CmsSiteChangeSet $set, string $url, ?int $at = null, ?int $now = null): string
    {
        $until = ($now ?? time()) + self::SECONDS;
        [$address, $anchor] = explode('#', $url, 2) + [1 => null];
        $token = "$set->id.$until.".(int) $at.'.'.self::signature($set, $until, (int) $at, self::path($address));

        return $address.(str_contains($address, '?') ? '&' : '?').self::PARAM.'='.$token.($anchor === null ? '' : "#$anchor");
    }

    /** Набор и момент по ссылке; null — подпись не та, срок вышел, страница или сайт другие, набор уже не готовится. */
    public static function verify(string $token, string $path, int $siteId, ?int $now = null): ?self
    {
        if (!Pcre::match('~^([1-9]\d{0,9})\.([1-9]\d{9})\.(0|[1-9]\d{0,10})\.([A-Za-z0-9_-]{43})$~D', $token, $m)) {
            return null;
        }
        $now ??= time();
        if ((int) $m[2] < $now || (int) $m[2] > $now + self::SECONDS) {
            return null;
        }
        $set = CmsSiteChangeSet::find()->andWhere(['id' => (int) $m[1], 'cms_site_id' => $siteId, 'status' => CmsSiteChangeSet::OPEN])->one();
        if (!$set || strlen((string) $set->preview_key) !== 64 || !hash_equals(self::signature($set, (int) $m[2], (int) $m[3], self::path($path)), $m[4])) {
            return null;
        }

        return new self((int) $set->id, (int) $m[3] ?: null);
    }

    private static function signature(CmsSiteChangeSet $set, int $until, int $at, string $path): string
    {
        $data = json_encode(['site-blocks-preview', (int) $set->cms_site_id, (int) $set->id, $until, $at, $path], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        return rtrim(strtr(base64_encode(hash_hmac('sha256', $data, (string) $set->preview_key, true)), '+/', '-_'), '=');
    }

    private static function path(string $url): string
    {
        return '/'.trim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
    }
}
