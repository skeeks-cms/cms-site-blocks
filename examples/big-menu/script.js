/* Меню раскрывается и без скрипта: нажатием, пальцем, клавишами Enter и «пробел». Скрипт добавляет наведение мыши, Esc с возвратом на кнопку, стрелку вниз,
   закрытие щелчком мимо и уходом фокуса, место панели у правого края экрана. */
document.querySelectorAll('[data-big-menu]').forEach(function (menu) {
    if (menu.hasAttribute('data-ready')) { return; } // скрипт на странице не один или выполнен ещё раз
    menu.setAttribute('data-ready', '');
    var button = menu.querySelector('summary'), panel = menu.querySelector('.big-menu__panel');
    var wide = window.matchMedia('(min-width: 768px)'), timer = 0, hoveredAt = 0;
    function place() {
        menu.style.removeProperty('--big-menu-shift');
        menu.style.removeProperty('--big-menu-height');
        if (!menu.open || !wide.matches) { return; }
        var box = panel.getBoundingClientRect(), over = box.right - (document.documentElement.clientWidth - 16);
        if (over > 0) { menu.style.setProperty('--big-menu-shift', -Math.min(over, box.left - 16) + 'px'); }
        menu.style.setProperty('--big-menu-height', Math.max(240, window.innerHeight - box.top - 16) + 'px');
    }
    function close(isBack) {
        clearTimeout(timer);
        menu.open = false;
        if (isBack) { button.focus(); }
    }
    function later(isOpen, wait) {
        clearTimeout(timer);
        timer = setTimeout(function () {
            if (isOpen && !menu.open) { hoveredAt = Date.now(); }
            menu.open = isOpen;
        }, wait);
    }
    menu.addEventListener('toggle', place);
    window.addEventListener('resize', place);
    // Только мышь: у пальца наведения нет, он раскрывает меню нажатием.
    menu.addEventListener('pointerenter', function (event) { if (event.pointerType === 'mouse' && wide.matches) { later(true, 120); } });
    menu.addEventListener('pointerleave', function (event) { if (event.pointerType === 'mouse' && wide.matches) { later(false, 300); } });
    button.addEventListener('click', function (event) {
        clearTimeout(timer);
        // Навели и тут же нажали: меню уже открыто, и нажатие его не закрывает.
        if (menu.open && Date.now() - hoveredAt < 500) { event.preventDefault(); }
    });
    menu.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && menu.open) {
            event.preventDefault();
            close(true);
        } else if (event.key === 'ArrowDown' && document.activeElement === button) {
            event.preventDefault();
            menu.open = true;
            var first = panel.querySelector('a[href]');
            if (first) { first.focus(); }
        }
    });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && menu.open && !menu.contains(document.activeElement)) { close(false); } });
    menu.addEventListener('focusout', function (event) { if (menu.open && event.relatedTarget && !menu.contains(event.relatedTarget)) { close(false); } });
    document.addEventListener('click', function (event) { if (menu.open && !menu.contains(event.target)) { close(false); } });
});
