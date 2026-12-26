<?php
namespace skeeks\siteblocks\template;

/**
 * Единственное, что видят пакеты и страницы. За ним можно заменить движок:
 * договор — синтаксис SkeekS, классы библиотеки наружу не выходят.
 */
interface TemplateEngine
{
    /** Проверка до публикации: все ветки, поля, функции, теги, места вывода. */
    public function check(Template $template): CheckResult;

    /**
     * Показ. Никогда не бросает исключений: ошибка лежит в результате,
     * страница вместо блока показывает запасной текст.
     *
     * @param array<string, mixed> $data данные по описанию $template->params
     */
    public function render(Template $template, array $data, RenderHost $host, ?Budget $budget = null): RenderResult;
}
