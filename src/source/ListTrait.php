<?php
namespace skeeks\siteblocks\source;

use yii\db\ActiveQuery;

/** Отбор и порядок, одинаковые у всех списков. */
trait ListTrait
{
    /** Записей у шаблона с картой или выбором: посетитель отбирает из них сам, без запроса. */
    private const WIDE = 200;

    /** Сколько записей подходит под параметры блока, без предела limit. */
    public function total(array $params, SourceContext $context): int
    {
        return (int) $this->select($params, $context)->limit(null)->orderBy([])->count();
    }

    /** @param list<string> $sorts */
    private function listParams(array $sorts, int $limit = 12, bool $same = false): array
    {
        return [
            'ids' => Param::ids('Выбранные вручную: номера через запятую, порядок — как перечислены', 60),
            'exclude' => Param::ids('Кроме этих номеров; current — кроме открытой страницы', 60, true),
            'has' => Param::enum('Только элементы с картинкой', ['image']),
            'sort' => Param::enum('Порядок: own — свой, date и popular — сначала новые и популярные', $sorts),
            'limit' => Param::int('Сколько вывести, до 60; если в обёртке шаблона есть часть map или choices — до '.self::WIDE, $limit, 60, self::WIDE),
            'filter-*' => Param::values('Значение дополнительного поля, несколько — через «|»; у поля-ссылки — номер, код или current'.($same ? '. same — то же значение, что у открытой записи' : ''), $same),
        ];
    }

    private function filterList(ActiveQuery $query, array $params, string $table, Properties $properties, SourceContext $context, ?int $currentId): void
    {
        if (isset($params['ids'])) {
            $query->andWhere(["$table.id" => $params['ids']]);
        }
        // На странице, где исключать нечего, список остаётся целым: «кроме открытой» — не отбор.
        $exclude = array_values(array_filter(array_map(fn ($id) => $id === 'current' ? $currentId : $id, $params['exclude'] ?? [])));
        if ($exclude) {
            $query->andWhere(['not in', "$table.id", $exclude]);
        }
        if (isset($params['has'])) {
            $query->andWhere(['>', "$table.image_id", 0]);
        }
        foreach ($params as $name => $values) {
            if (str_starts_with($name, 'filter-')) {
                $properties->filter($query, "$table.id", substr($name, 7), $values, $context);
            }
        }
    }

    /** При равных значениях порядок решает номер записи: иначе элементы повторяются и пропадают. */
    private function sortList(ActiveQuery $query, array $params, string $table, array $orders): void
    {
        if (isset($params['ids']) && !isset($params['sort'])) {
            // Числа, проверенные Param::ids(): предел должен отрезать конец перечня, а не случайные записи.
            $query->orderBy([new \yii\db\Expression("FIELD($table.[[id]], ".implode(',', array_map('intval', $params['ids'])).')')]);

            return;
        }
        $query->orderBy($orders[$params['sort'] ?? 'own']);
    }
}
