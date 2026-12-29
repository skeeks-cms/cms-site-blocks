<?php
namespace skeeks\siteblocks;

/** Чем кончился показ блока. Для посетителя пустой блок и блок с ошибкой неотличимы, поэтому причина — здесь. */
final class BlockResult
{
    /** @param list<array{0: string, 1: string}> $notices */
    public function __construct(
        public readonly string $html,
        /** ok, empty, off (вне срока from — until), error */
        public readonly string $status,
        public readonly string $code = '',
        public readonly string $message = '',
        public readonly array $notices = [],
        public readonly bool $cached = false,
        /** Почему блок собран без хранения; пусто — хранится. */
        public readonly string $live = '',
    ) {}
}
