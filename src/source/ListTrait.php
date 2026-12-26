<?php
namespace skeeks\siteblocks\source;

use yii\db\ActiveQuery;

/** Отбор и порядок, одинаковые у всех списков. */
trait ListTrait
{
    /** @param list<string> $sorts */
    private function listParams(array $sorts, int $limit = 12): array
    {
        return [
            'ids' => Param::ids('Выбранные вручную: номера через запятую, порядок — как перечислены', 60),
            'has' => Param::enum('Только элементы с картинкой', ['image']),
            'sort' => Param::enum('Порядок: own — свой, date и popular — сначала новые и популярные', $sorts),
            'limit' => Param::int('Сколько вывести', $limit, 60),
            'filter-*' => Param::values('Значение дополнительного поля, несколько — через «|»'),
        ];
    }

    private function filterList(ActiveQuery $query, array $params, string $table, Properties $properties): void
    {
        if (isset($params['ids'])) {
            $query->andWhere(["$table.id" => $params['ids']]);
        }
        if (isset($params['has'])) {
            $query->andWhere(['>', "$table.image_id", 0]);
        }
        foreach ($params as $name => $values) {
            if (str_starts_with($name, 'filter-')) {
                $properties->filter($query, "$table.id", substr($name, 7), $values);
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
