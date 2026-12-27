<?php
namespace skeeks\siteblocks\js;

/**
 * Скрипт одной страницы: общий, выведенных фрагментов и шаблонов — одним файлом, каждый кусок один раз.
 *
 * Кусок живёт в своей функции: имена не сталкиваются, а сбой одного не останавливает остальные. Общее для всех ставится на window.
 */
final class PageScript
{
    public const SHARED = -1;
    public const FRAGMENT = 0;
    public const VIEW = 1;

    /** @var array<int, array<string, array{0: int, 1: int}>> порядок => код => шаблон и редакция */
    private array $pieces = [];

    public function add(int $order, string $code, int $viewId, int $versionId): void
    {
        $this->pieces[$order][$code] = [$viewId, $versionId];
    }

    /** @return list<array{0: string, 1: int, 2: int}> */
    public function pieces(): array
    {
        ksort($this->pieces);
        $list = [];
        foreach ($this->pieces as $pieces) {
            foreach ($pieces as $code => [$view, $version]) {
                $list[] = [(string) $code, $view, $version];
            }
        }

        return $list;
    }

    /** @param array<string, string> $texts код => текст */
    public static function compose(array $texts): string
    {
        $result = '';
        foreach ($texts as $code => $text) {
            if (trim($text) !== '') {
                $result .= "/* $code */\ntry{(function(){\n$text\n})()}catch(e){setTimeout(function(){throw e})}\n";
            }
        }

        return $result;
    }

    public static function fingerprint(string $text): string
    {
        return 'sha384-'.base64_encode(hash('sha384', $text, true));
    }
}
