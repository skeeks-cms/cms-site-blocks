<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use yii\db\ActiveQuery;

/** Отбор и порядок, одинаковые у всех списков. */
trait ListTrait
{
    /** Записей у шаблона с картой или выбором: посетитель отбирает из них сам, без запроса. */
    private const WIDE = 200;
    /** Дальше — уже не «кроме первых», а страницы списка. */
    private const SKIP = 1000;

    /** Сколько записей подходит под параметры блока, без пределов limit и skip. */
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
            'skip' => Param::int('Пропустить первые N: они уже выведены другим блоком с тем же отбором и порядком', null, self::SKIP, min: 0),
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

    /** Записи других пакетов, названные в отборе, есть. @return array{} замечаний нет, ошибка — BlockError */
    private function checkFilters(array $params, Properties $properties, SourceContext $context): array
    {
        foreach ($params as $name => $values) {
            if (str_starts_with($name, 'filter-')) {
                $properties->assertFilter(substr($name, 7), (array) $values, $context);
            }
        }

        return [];
    }

    private function markFilters(array $params, Properties $properties, SourceContext $context): void
    {
        foreach ($params as $name => $values) {
            if (str_starts_with($name, 'filter-')) {
                $properties->markFilter(substr($name, 7), (array) $values, $context);
            }
        }
    }

    /** Основной раздел записи или дополнительный. */
    private function inSection(ActiveQuery $query, string $table, CmsTree $section, bool $deep): void
    {
        $ids = [(int) $section->id, ...($deep ? array_keys(Sections::below($section)) : [])];
        $query->andWhere(['or', ["$table.tree_id" => $ids],
            ["$table.id" => (new \yii\db\Query)->select('element_id')->from('{{%cms_content_element_tree}}')->andWhere(['tree_id' => $ids])]]);
    }

    /** Какую часть списка вывести. Порядок однозначен, поэтому «первая крупно, остальные сеткой» запись не повторяют и не теряют. */
    private function cut(ActiveQuery $query, array $params): ActiveQuery
    {
        return $query->limit($params['limit'])->offset(($params['skip'] ?? 0) ?: null);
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
