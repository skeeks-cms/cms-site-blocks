<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\template\Type;

/**
 * Данные вставки: одна запись открытой страницы или ни одной. Отбора здесь нет: страницу открыл контроллер, и товар, которого в списках сейчас не показывают, на своей
 * странице есть. Поля, подпись и рабочие элементы — источника этих записей.
 */
final class InsertSource implements SourceInterface, SignedSource, ElementSource
{
    /**
     * @param SourceInterface|null $source null — у места записи нет, в шаблоне только page, section и site
     * @param \Closure(list<int>, SourceContext): ?string|null $sign подпись записи, одна на все вставки страницы; null — спросить источник
     */
    public function __construct(private readonly ?SourceInterface $source, private readonly ?\Closure $sign = null) {}

    public function title(): string
    {
        return 'Вставка в штатную страницу';
    }

    public function params(): array
    {
        return [];
    }

    public function type(?array $params, SourceContext $context): Type
    {
        return $this->source?->type($params, $context) ?? Type::object('insert', []);
    }

    /** Назвал ли шаблон хоть одно поле записи. Нет — вставка одна на все страницы, и подписывать нечего. */
    public function isAboutRecord(SourceContext $context): bool
    {
        foreach ($this->source ? $this->type(null, $context)->fields() : [] as $name => $field) {
            if ($context->uses((string) $name)) {
                return true;
            }
        }

        return false;
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        return $params ? $this->source->cache([], $context) : new CacheRule([]);
    }

    public function prepare(array $params, SourceContext $context): void
    {
        $params && $this->source instanceof SignedSource and $this->source->prepare([], $context);
    }

    public function ids(array $params, SourceContext $context): array
    {
        return $params['ids'] ?? [0];
    }

    public function visible(array $ids, array $params, SourceContext $context): array
    {
        return $ids;
    }

    public function signature(array $ids, array $params, SourceContext $context): ?string
    {
        if (!$params) {
            return '-';
        }

        return match (true) {
            !$this->source instanceof SignedSource => $context->live('записи этой страницы подписать нечем'),
            $this->sign !== null => ($this->sign)($ids, $context),
            default => $this->source->signature($ids, [], $context),
        };
    }

    public function loadIds(array $ids, array $params, SourceContext $context): ItemList
    {
        if (!$params) {
            return new ItemList([[]]);
        }
        $list = $this->source->loadIds($ids, [], $context);

        // Без штатного закрытия 18+: страница закрывает себя сама, а фото и свойства закрытого товара источник и так не отдаёт.
        return new ItemList($list->items, $list->origins, $list->until);
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        return $this->loadIds($this->ids($params, $context), $params, $context);
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        return [];
    }

    /** Чужую запись элемент не примет: это проверяет его тег. */
    public static function elements(): array
    {
        return array_values(\Yii::$app->get('siteBlocks')->elements());
    }

    public function fill(array $places, SourceContext $context, ?string $preview): array
    {
        return $this->source instanceof ElementSource ? $this->source->fill($places, $context, $preview) : [];
    }
}
