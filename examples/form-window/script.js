/* Окно с формой. Без скрипта его открывает сама ссылка; скрипт добавляет Esc, щелчок мимо, фокус внутри окна и возврат на кнопку, а в заявку пишет, откуда окно открыли.
   Чтобы это увидел менеджер, у формы должно быть поле с кодом source (вид «Скрытое поле»). Нет его — окно работает так же, страница в заявке видна и без него.
   Тему можно назвать у самой кнопки: <a href="#zayavka" data-topic="Пластиковые окна">Узнать цену</a>. Второе окно — копия шаблона с другим id вместо zayavka во всех местах обёртки. */
document.querySelectorAll('[data-form-window]').forEach(function (dialog) {
    if (dialog.hasAttribute('data-ready')) { return; } // скрипт на странице не один или выполнен ещё раз
    dialog.setAttribute('data-ready', '');
    var hash = '#' + dialog.id, opener = null, from = '';
    var field = dialog.querySelector('[name$="[source]"]');
    if (field) {
        var row = field.closest('.form-group');
        field.type = 'hidden';
        if (row) { row.hidden = true; }
        // Форма после отправки возвращает полям исходные значения, поэтому ответ ставится перед каждой отправкой.
        field.form.addEventListener('submit', function () { field.value = from; }, true);
    }
    function isSeen(element) { return element.getClientRects().length > 0; }
    function stops() { return Array.prototype.filter.call(dialog.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex="0"]'), isSeen); }
    function open(link) {
        opener = link;
        var about = link ? (link.getAttribute('data-topic') || link.textContent).replace(/\s+/g, ' ').trim() : '';
        from = ((about ? '«' + about.slice(0, 100) + '», ' : '') + 'страница «' + document.title.slice(0, 120) + '», ' + location.pathname).slice(0, 250);
        if (field) { field.value = from; }
        dialog.classList.add('is-open');
        // На телефоне поле сразу открыло бы клавиатуру и закрыло половину окна.
        var first = window.matchMedia('(pointer: fine)').matches ? dialog.querySelector('input:not([type="hidden"]):not([type="checkbox"]), textarea') : null;
        (first && isSeen(first) ? first : dialog).focus();
    }
    function close() {
        dialog.classList.remove('is-open');
        if (opener && document.contains(opener)) { opener.focus(); }
        opener = null;
    }
    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[href]');
        if (link && link.hash === hash && link.pathname === location.pathname && link.host === location.host) {
            event.preventDefault();
            open(link);
        }
    });
    dialog.querySelector('.form-window__close').addEventListener('click', function (event) {
        event.preventDefault();
        close();
    });
    // Мимо — это когда и нажали, и отпустили вне окна: выделение текста мышью его не закрывает.
    var isOutside = false;
    dialog.addEventListener('mousedown', function (event) { isOutside = event.target === dialog; });
    dialog.addEventListener('click', function (event) { if (isOutside && event.target === dialog) { close(); } });
    document.addEventListener('keydown', function (event) {
        if (event.isComposing || !dialog.classList.contains('is-open')) { return; }
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'Tab' && dialog.contains(document.activeElement)) {
            var list = stops(), at = list.indexOf(document.activeElement);
            var next = event.shiftKey ? (at <= 0 ? list.length - 1 : -1) : (at === list.length - 1 ? 0 : -1);
            if (next >= 0 && list[next]) {
                event.preventDefault();
                list[next].focus();
            }
        }
    });
    // Пришли по ссылке с #zayavka: адрес очищается, чтобы обновлённая страница не открыла окно снова.
    if (location.hash === hash) {
        history.replaceState(history.state, '', location.pathname + location.search);
        open(null);
    }
});
