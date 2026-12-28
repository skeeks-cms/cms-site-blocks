<?php
namespace skeeks\siteblocks\theme;

use skeeks\cms\components\storage\ClusterLocal;
use skeeks\cms\models\StorageFile;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\source\Files;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\template\liquid\OutputNode;

/** Логотипы сайта: site.logo, site.footer_logo, site.mobile_logo. Настройки темы с теми же именами, не заданы — site.logo, а у него — картинка сайта. */
final class SiteLogos
{
    public const NAMES = ['logo', 'footer_logo', 'mobile_logo'];
    /** Значение UnifyTheme::$logo по умолчанию, нынешнее и прежние: форма настроек сохраняет его в базу. Это «не задан», а не логотип сайта. */
    private const STANDARD = '~^(?:https?:)?//(?:www\.)?skeeks\.com/(?:img/logo|assets/[^/]+/img/logos)/logo-no-bg-title(?:-\d+)?\.png(?:\?|$)~i';

    /** @return array<string, array{file_id: int, src: string, alt: string, width: ?int, height: ?int}|null> */
    public static function of(SourceContext $context): array
    {
        $site = $context->site;
        /** @var array<string, array{0: int, 1: string}> $found имя => файл хранилища или 0, адрес */
        $found = $context->cache->remember(['site-logos', (int) $site->id, (string) $site->url], [DataTags::theme((int) $site->id), DataTags::files(), DataTags::site(), $site->getCacheTag()], function () use ($site) {
            $result = [];
            foreach (self::settings((int) $site->id) as $name => $address) {
                $result[$name] = $address === '' ? null : [self::fileId($address, (int) $site->id), $address];
            }
            $result['logo'] ??= $site->image_id ? [(int) $site->image_id, ''] : null;

            return array_map(fn ($logo) => $logo ?? $result['logo'], $result);
        });
        $files = Files::load(array_map(fn ($logo) => $logo[0] ?? 0, $found));

        return array_map(function (?array $logo) use ($files, $context, $site) {
            $file = $logo ? $files[$logo[0]] ?? null : null;

            return match (true) {
                $logo === null => null,
                $file !== null => $context->image($file, (string) $site->name, isLogo: true),
                $logo[1] !== '' => $context->address($logo[1], (string) $site->name),
                default => null,
            };
        }, $found);
    }

    /** @return array<string, string> что задано в теме сайта; пусто — ничего */
    public static function settings(int $siteId): array
    {
        $theme = SiteTheme::of($siteId);
        $result = [];
        foreach (self::NAMES as $name) {
            $value = trim((string) $theme->value($name));
            $result[$name] = $value === '' || Pcre::match(self::STANDARD, $value) || !OutputNode::isSafeUrl($value) ? '' : $value;
        }

        return $result;
    }

    /** Настройка хранит адрес. Файл хранилища этого сайта по нему; 0 — чужой адрес или файл темы. */
    private static function fileId(string $address, int $siteId): int
    {
        try {
            $path = explode('#', explode('?', $address, 2)[0], 2)[0];
            foreach (\Yii::$app->storage->getClusters() as $cluster) {
                if (!$cluster instanceof ClusterLocal) {
                    continue;
                }
                $base = rtrim((string) $cluster->publicBaseUrl, '/').'/';
                // Полный адрес своего же сайта — тот же файл.
                $own = !str_starts_with($base, '/') || str_starts_with($path, $base) ? $path : Pcre::replace('~^(?:https?:)?//'.preg_quote(self::host(), '~').'(?=/)~i', '', $path);
                if (!str_starts_with($own, $base)) {
                    continue;
                }
                $file = StorageFile::find()->andWhere(['cluster_id' => $cluster->id, 'cluster_file' => substr($own, strlen($base)), 'cms_site_id' => $siteId])->limit(1)->one();
                if ($file) {
                    return (int) $file->id;
                }
            }
        } catch (\Throwable $error) {
            \Yii::warning('Файл логотипа не найден: '.$error->getMessage(), \skeeks\siteblocks\SiteBlocks::LOG);
        }

        return 0;
    }

    private static function host(): string
    {
        return (string) Pcre::replace('~^https?://~i', '', (string) \Yii::$app->skeeks->site->url);
    }
}
