/* Меню для телефона раскрывает сам HTML (<details>). Скрипт добавляет остальное: Esc, щелчок мимо, фокус внутри панели, неподвижная страница под ней. */
(function () {
    'use strict';
    if (window.SkeeksPartMenu) { return; }
    window.SkeeksPartMenu = true;
    var root = document.documentElement;

    function button(menu) { return menu.querySelector('.sx-part-menu__button'); }
    function opened() { return document.querySelector('.sx-part-menu[open]'); }
    function isVisible(element) { return element.getClientRects().length > 0; }
    function sync() { root.classList.toggle('sx-part-menu-lock', !!opened()); }
    function close(menu, focus) {
        menu.open = false;
        sync();
        if (focus) { button(menu).focus(); }
    }

    // toggle не всплывает, поэтому слушаем по пути вниз
    document.addEventListener('toggle', function (event) {
        var menu = event.target;
        if (!menu.classList || !menu.classList.contains('sx-part-menu')) { return; }
        if (menu.open) { // меню может стоять и в шапке, и в подвале: открыто одно
            document.querySelectorAll('.sx-part-menu[open]').forEach(function (other) { if (other !== menu) { other.open = false; } });
        }
        sync();
    }, true);

    document.addEventListener('click', function (event) {
        var menu = opened();
        if (!menu) { return; }
        var target = event.target;
        if (button(menu).contains(target)) { return; }
        var panel = menu.querySelector('.sx-part-menu__panel');
        // Ссылка внутри может вести на место этой же страницы.
        if (!panel.contains(target) || target.closest('a[href]')) { close(menu, false); }
    });

    document.addEventListener('keydown', function (event) {
        var menu = opened();
        if (!menu || event.isComposing) { return; }
        if (event.key === 'Escape') {
            event.preventDefault();
            close(menu, true);
        } else if (event.key === 'Tab') {
            var items = Array.prototype.filter.call(menu.querySelectorAll('summary, a[href]'), isVisible);
            var at = items.indexOf(document.activeElement);
            var next = event.shiftKey ? (at <= 0 ? items.length - 1 : -1) : (at === -1 || at === items.length - 1 ? 0 : -1);
            if (next !== -1) {
                event.preventDefault();
                items[next].focus();
            }
        }
    });

    // Экран стал шире, и стили сайта спрятали меню открытым: страница не должна остаться неподвижной.
    window.addEventListener('resize', function () {
        var menu = opened();
        if (menu && !isVisible(button(menu))) { close(menu, false); }
    });
    sync();
})();
