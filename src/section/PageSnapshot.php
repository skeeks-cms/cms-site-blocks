<?php
namespace skeeks\siteblocks\section;

use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\Period;
use skeeks\siteblocks\PcreError;
use skeeks\siteblocks\security\Executable;

/**
 * Страница раздела, какой её видит посетитель: вид, прежний текст и секции. По двум снимкам — до и после — видно, появится ли на
 * странице код, которого на ней нет.
 *
 * Правило одно для страницы целиком, поэтому перенос стоящего скрипта из текста в секцию и обратно права не требует. Сейчас виденным
 * считается только то, что показано в эту минуту; тем, что увидят после, — и то, чему срок ещё придёт.
 */
final class PageSnapshot
{
    public function __construct(public readonly string $view, public readonly string $text, public readonly PageState $state) {}

    public static function now(CmsTree $tree): self
    {
        return new self((string) $tree->view_file, (string) $tree->description_full, PageState::of((int) $tree->id));
    }

    /** Показываются ли секции. Пока ни одна не опубликована, вид секций выводит прежний текст. */
    public function isSectioned(): bool
    {
        return $this->view === PageState::VIEW && $this->state->sections !== [];
    }

    /** @return list<string> код, которого на странице не было; пусто — права на скрипты не нужно */
    public static function added(self $before, self $after, ?int $at = null): array
    {
        try {
            return self::compare($before, $after, Period::now($at));
        } catch (PcreError) {
            return ['HTML страницы не удалось проверить'];
        }
    }

    private static function compare(self $before, self $after, string $now): array
    {
        $same = $before->isSectioned() && $after->isSectioned();
        $changed = array_keys(array_filter($after->state->sections, fn ($section, $id) => ($before->state->sections[$id]['version_id'] ?? 0) !== $section['version_id'], ARRAY_FILTER_USE_BOTH));
        $gone = array_values(array_diff($before->state->ids(), $after->state->ids()));
        // Секции, которых правка не касается, стоят как стояли: им самим код не прибавляется, и другим они его не одалживают.
        $touched = $same ? [...$changed, ...$gone] : $before->state->ids();
        $visible = $before->state->shown($now);
        $was = $before->state->texts(array_values(array_intersect($before->state->ids(), array_unique([...$touched, ...$changed]))), ['html', 'js']);
        $known = $needed = $scripts = [];
        if ($before->isSectioned()) {
            foreach ($touched as $id) {
                isset($visible[$id]) and array_push($known, ...Executable::find($was[$id]['html']));
            }
        } elseif ($after->isSectioned() || $before->text !== $after->text) {
            $known = Executable::find($before->text);
        }
        if (!$after->isSectioned() && ($before->isSectioned() || $before->text !== $after->text)) {
            $needed = Executable::find($after->text);
        }
        $will = $after->texts($same || !$after->isSectioned() ? $changed : $after->state->ids());
        foreach ($will as $id => $texts) {
            $section = $after->state->sections[$id];
            $shown = $after->isSectioned() && $section['is_shown'] && ($section['show_until'] === null || $section['show_until'] > $now);
            $pieces = Executable::find($texts['html']);
            // Скрытая хранит код, который уже хранила. Новому в ней не место: показать её может и тот, кто его не заметит.
            array_push($needed, ...($shown ? $pieces : self::without($pieces, Executable::find($was[$id]['html'] ?? ''))));
            if (trim($texts['js']) !== '' && ($texts['js'] !== ($was[$id]['js'] ?? '') || $shown && !($before->isSectioned() && isset($visible[$id])))) {
                $scripts[] = $texts['js'];
            }
        }

        return [...array_map(fn ($piece) => ltrim(strstr($piece, "\0") ?: $piece, "\0"), self::without($needed, $known)), ...$scripts];
    }

    /** @return array<int, array{html: string, js: string}> */
    private function texts(array $ids): array
    {
        return $this->state->texts($ids, ['html', 'js']);
    }

    /** Разность с числом повторов. @param list<string> $list @param list<string> $known @return list<string> */
    private static function without(array $list, array $known): array
    {
        $known = array_count_values($known);
        $result = [];
        foreach ($list as $piece) {
            if (($known[$piece] ?? 0) > 0) {
                $known[$piece]--;
            } else {
                $result[] = $piece;
            }
        }

        return $result;
    }
}
