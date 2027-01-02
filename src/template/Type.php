<?php
namespace skeeks\siteblocks\template;

/** Вид значения. Источник описывает им поля, проверка — читает. */
final class Type
{
    public const SCALARS = ['string', 'int', 'float', 'bool', 'date', 'url'];

    /** @var array<string, Type>|\Closure|null */
    private $fields;

    private function __construct(
        public readonly string $kind,
        public readonly ?string $name = null,
        array|\Closure|null $fields = null,
        public readonly ?Type $item = null,
        /** переход к другой записи, считается в глубину связей */
        public readonly bool $link = false,
        public readonly bool $optional = false,
        /** подпись и пример для описания источника; на показ не влияют */
        public readonly string $title = '',
        public readonly string $example = '',
        /** @var array<string, string> чего здесь нет => что взять вместо; '' — что сказать, если значение пробуют пересчитать */
        public readonly array $hints = [],
        /** какие из полей называть в ответах; null — все */
        private readonly ?\Closure $listed = null,
    ) {
        $this->fields = $fields;
    }

    public static function string(): self { return new self('string'); }
    public static function int(): self { return new self('int'); }
    public static function float(): self { return new self('float'); }
    public static function bool(): self { return new self('bool'); }
    public static function date(): self { return new self('date'); }
    public static function url(): self { return new self('url'); }
    /** Поле с готовым HTML: только его пропускает функция raw. */
    public static function html(): self { return new self('html'); }

    /** HTML, который собрала сама платформа (элементы списка в обёртке): выводится без raw и только между тегами. */
    public static function markup(): self { return new self('markup'); }

    public static function image(): self
    {
        return new self('image', 'image', ['src' => self::url(), 'alt' => self::string(), 'width' => self::int(), 'height' => self::int()]);
    }

    /** @param array<string, Type>|\Closure $fields */
    public static function object(string $name, array|\Closure $fields): self
    {
        return new self('object', $name, $fields);
    }

    /** @param array<string, Type>|\Closure $fields */
    public static function link(string $name, array|\Closure $fields): self
    {
        return new self('object', $name, $fields, null, true);
    }

    public static function list(Type $item): self { return new self('list', null, null, $item); }

    public function optional(): self
    {
        return new self($this->kind, $this->name, $this->fields, $this->item, $this->link, true, $this->title, $this->example, $this->hints, $this->listed);
    }

    public function about(string $title, string $example = ''): self
    {
        return new self($this->kind, $this->name, $this->fields, $this->item, $this->link, $this->optional, $title, $example, $this->hints, $this->listed);
    }

    /** Подсказки к ошибкам шаблона: автор ищет поле под другим именем или считает готовое. @param array<string, string> $hints */
    public function hints(array $hints): self
    {
        return new self($this->kind, $this->name, $this->fields, $this->item, $this->link, $this->optional, $this->title, $this->example, $hints, $this->listed);
    }

    /**
     * Поля, которые называют в описании и в ошибках. Проверка шаблонов видит все: поле, которое здесь не названо, в прежнем шаблоне работает по-прежнему.
     *
     * @param \Closure(): array<string, string> $listed имя => подпись
     */
    public function listed(\Closure $listed): self
    {
        return new self($this->kind, $this->name, $this->fields, $this->item, $this->link, $this->optional, $this->title, $this->example, $this->hints, $listed);
    }

    /** @return array<string, string> имена полей, которые можно назвать в ответе, и их подписи */
    public function names(): array
    {
        return $this->listed ? array_intersect_key(($this->listed)(), $this->fields()) : array_map(fn (Type $field) => $field->title, $this->fields());
    }

    /** @return array<string, Type> */
    public function fields(): array
    {
        if ($this->fields instanceof \Closure) {
            $this->fields = ($this->fields)();
        }

        return $this->fields ?? [];
    }

    public function isScalar(): bool { return in_array($this->kind, self::SCALARS, true); }
    public function isNumber(): bool { return $this->kind === 'int' || $this->kind === 'float'; }
    public function isRecord(): bool { return $this->kind === 'object' || $this->kind === 'image'; }

    public function same(Type $other): bool
    {
        return $this->kind === $other->kind && $this->name === $other->name
            && ($this->item === null || $other->item === null || $this->item->same($other->item));
    }

    public function label(): string
    {
        return match ($this->kind) {
            'string' => 'строка', 'int', 'float' => 'число', 'bool' => 'да/нет', 'date' => 'дата', 'url' => 'адрес',
            'html', 'markup' => 'HTML', 'image' => 'картинка', 'list' => 'список', default => 'запись «'.$this->name.'»',
        };
    }
}
