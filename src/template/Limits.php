<?php
namespace skeeks\siteblocks\template;

final class Limits
{
    public function __construct(
        /** размер текста одного шаблона */
        public readonly int $templateBytes = 65536,
        /** шагов на показ: узлы шаблона с учётом повторов */
        public readonly int $steps = 50000,
        /** размер готового HTML */
        public readonly int $outputBytes = 1048576,
        /** строка, которую создаёт функция */
        public readonly int $stringBytes = 65536,
        /** поле, которое функция может прочитать (полный текст записи) */
        public readonly int $inputBytes = 2097152,
        /** запас по времени, основной предел — шаги */
        public readonly float $seconds = 1.0,
        /** переходов по связям от записи */
        public readonly int $links = 2,
        public readonly int $fragmentDepth = 5,
        /** тегов друг в друге */
        public readonly int $tagDepth = 20,
        /** разных фрагментов на шаблон */
        public readonly int $fragments = 50,
    ) {}
}
