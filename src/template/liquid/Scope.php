<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Render\RenderContext;
use skeeks\siteblocks\template\Budget;
use skeeks\siteblocks\template\Issue;
use skeeks\siteblocks\template\RenderHost;
use skeeks\siteblocks\template\TemplateError;

/** Всё, что относится к одному показу. Из шаблона недоступно. */
final class Scope
{
    private const REGISTER = 'sx';
    /** Нулевой байт в тексте шаблона запрещён, поэтому назвать это поле в шаблоне нельзя. */
    public const REF = "\0ref";

    /** @var list<array{0: string, 1: array<string, mixed>}> записи, которые источник отдал в этом показе */
    private array $records = [];

    /** @var array<string, Issue> */
    public array $notices = [];

    /** @var array<string, true> выведенные фрагменты */
    public array $fragments = [];

    public function __construct(
        public readonly Budget $budget,
        public readonly RenderHost $host,
        public readonly string $template,
    ) {}

    /** @return array<string, mixed> */
    public function registers(): array
    {
        return [self::REGISTER => $this];
    }

    public static function of(RenderContext $context): self
    {
        return $context->getRegister(self::REGISTER);
    }

    /** @param array<string, mixed> $record */
    public function remember(string $kind, array $record): int
    {
        $this->records[] = [$kind, $record];

        return count($this->records) - 1;
    }

    /** @return array<string, mixed> исходная запись источника, а не то, что собрал шаблон */
    public function record(mixed $value, string $kind): array
    {
        $ref = is_array($value) ? ($value[self::REF] ?? null) : null;
        if (!is_int($ref) || ($this->records[$ref][0] ?? null) !== $kind) {
            throw new TemplateError('record.foreign', 'Элемент принимает только запись из данных блока');
        }

        return $this->records[$ref][1];
    }

    public function notice(string $code, string $message, ?int $line): void
    {
        $this->notices["$code:$line"] ??= new Issue($code, $message, $this->template, $line);
    }
}
