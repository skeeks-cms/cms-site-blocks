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
    /** На странице есть вставка: её место перерисовывается запросом Pjax, и ответ на него приносит свой файл. Кусок, который уже выполнен, второй раз не выполняется. */
    public bool $isOnce = false;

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

    /** @param array<string, string> $texts код => текст @param array<string, int>|null $once код => редакция: каждый кусок выполняется раз за страницу, сколько бы файлов его ни принесло */
    public static function compose(array $texts, ?array $once = null): string
    {
        $result = '';
        foreach ($texts as $code => $text) {
            if (trim($text) !== '') {
                if ($once !== null) {
                    $key = json_encode("$code-{$once[$code]}", JSON_THROW_ON_ERROR);
                    $result .= "/* $code */\n(function(done){if(done[$key]){return}done[$key]=1;try{(function(){\n$text\n})()}catch(e){setTimeout(function(){throw e})}})(window.sxBlocksDone=window.sxBlocksDone||{});\n";
                    continue;
                }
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
