/* «Сейчас открыто, до 18:00» по времени сайта. Без скрипта остаются часы работы. Праздников в режиме работы нет: в такой день напишите об этом рядом. */
document.querySelectorAll('[data-open-now]').forEach(function (block) {
    if (block.hasAttribute('data-ready')) { return; } // скрипт на странице не один или выполнен ещё раз
    block.setAttribute('data-ready', '');
    var DAY = 1440, NAMES = ['пн', 'вт', 'ср', 'чт', 'пт', 'сб', 'вс'], ON = ['в понедельник', 'во вторник', 'в среду', 'в четверг', 'в пятницу', 'в субботу', 'в воскресенье'];
    var state = block.querySelector('.open-now__state'), clock;
    function minutes(text) { var p = /^(\d\d):(\d\d)$/.exec(text || ''); return p ? p[1] * 60 + +p[2] : null; }
    function text(minute) { minute %= DAY; return Math.floor(minute / 60) + ':' + ('0' + minute % 60).slice(-2); }
    /* «Пн–Пт, Вс» => [0, 1, 2, 3, 4, 6] */
    function days(line) {
        var list = [];
        line.toLowerCase().split(',').forEach(function (part) {
            var ends = part.split('–').map(function (name) { return NAMES.indexOf(name.trim()); });
            for (var day = ends[0]; day >= 0 && day <= ends[ends.length - 1]; day++) { list.push(day); }
        });
        return list;
    }
    // Часы недели отрезками в минутах от понедельника; смена через полночь заканчивается на следующий день.
    var spans = [], isKnown = true;
    block.querySelectorAll('[data-days]').forEach(function (row) {
        var from = minutes(row.getAttribute('data-from')), to = minutes(row.getAttribute('data-to')), list = days(row.getAttribute('data-days'));
        if (from === null || to === null || !list.length) { isKnown = false; return; }
        if (to === DAY - 1) { to = DAY; } // «до 23:59» — это до полуночи
        list.forEach(function (day) { spans.push([day * DAY + from, day * DAY + (to > from ? to : to + DAY)]); });
    });
    try { clock = new Intl.DateTimeFormat('en-GB', { timeZone: block.getAttribute('data-zone'), weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }); } catch (e) { return; }
    // Часы, которых скрипт не понял, — лучше промолчать, чем назвать открытый магазин закрытым.
    if (!isKnown || !spans.length) { return; }
    spans.sort(function (a, b) { return a[0] - b[0]; });
    var WEEK = 7 * DAY;
    function show() {
        var now = {}, end = null, next = null;
        clock.formatToParts(new Date()).forEach(function (part) { now[part.type] = part.value; });
        var day = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(now.weekday), at = day * DAY + now.hour * 60 + +now.minute;
        // Соседние отрезки без перерыва — одна смена: «Пн 0:00–24:00, Вт 0:00–24:00».
        for (var turn = 0; turn < 3; turn++) {
            [-WEEK, 0, WEEK].forEach(function (shift) {
                spans.forEach(function (span) {
                    var point = end === null ? at : end;
                    if (span[0] + shift <= point && point < span[1] + shift) { end = span[1] + shift; }
                });
            });
        }
        if (end === null) {
            [0, WEEK].forEach(function (shift) { spans.forEach(function (span) { if (next === null && span[0] + shift > at) { next = span[0] + shift; } }); });
        }
        var on = next === null ? 0 : Math.floor(next / DAY) - day;
        state.textContent = end !== null ? 'Сейчас открыто' + (end - at < DAY ? ', до ' + text(end) : '') : 'Сейчас закрыто, откроемся ' + (on === 0 ? '' : on === 1 ? 'завтра ' : ON[(day + on) % 7] + ' ') + 'в ' + text(next);
        state.classList.toggle('is-open', end !== null);
        state.hidden = false;
    }
    show();
    setInterval(show, 30000);
});
