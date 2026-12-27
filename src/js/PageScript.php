<?php
namespace skeeks\siteblocks\js;

/**
 * Скрипт одной страницы: общий, выведенных фрагментов, шаблонов и секций — одним файлом, каждый кусок один раз.
 *
 * Кусок живёт в своей функции: имена не сталкиваются, а сбой одного не останавливает остальные. Общее для всех ставится на window.
 */
final class PageScript
{
    public const SHARED = -1;
    public const FRAGMENT = 0;
    public const VIEW = 1;
    public const SECTION = 2;

    /** @var array<int, array<string, array{0: int, 1: int, 2?: true}>> порядок => код => шаблон и редакция; true — это секция */
    private array $pieces = [];

    public function add(int $order, string $code, int $viewId, int $versionId): void
    {
        $this->pieces[$order][$code] = [$viewId, $versionId];
    }

    /** Скрипт секции: редакции у секций свои. */
    public function section(string $code, int $sectionId, int $versionId): void
    {
        $this->pieces[self::SECTION]["section:$code"] = [$sectionId, $versionId, true];
    }

    /** @return list<array{0: string, 1: int, 2: int, 3?: true}> */
    public function pieces(): array
    {
        ksort($this->pieces);
        $list = [];
        foreach ($this->pieces as $pieces) {
            foreach ($pieces as $code => $piece) {
                $list[] = [(string) $code, ...$piece];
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
