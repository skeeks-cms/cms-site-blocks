/* «Показать ещё»: просит у сайта следующие карточки своего блока и ставит их за последней. Нажатия ловит документ, поэтому подгруженный кусок работает сам. */
(function () {
    'use strict';
    if (window.SkeeksPartMore) { return; }
    window.SkeeksPartMore = true;
    var WAIT = 20000;

    function own(block, selector) {
        return Array.prototype.filter.call(block.querySelectorAll(selector), function (node) { return node.parentElement.closest('[data-sx-block]') === block; });
    }
    function idOf(card) { return Number(card.getAttribute('data-sx-item').split(':').pop()); }

    /* Память кнопки: что уже показано. Карточку мог убрать скрипт автора, а просить её второй раз незачем. */
    function state(box) {
        var block = box.closest('[data-sx-block]');
        box.sxMore = box.sxMore || { block: block, shown: own(block, '[data-sx-item]').map(idOf), loaded: 0, busy: false };
        return box.sxMore;
    }
    function button(box) { return box.querySelector('.sx-part-more__button'); }
    function say(box, text, isProblem) {
        var status = box.querySelector('.sx-part-more__status');
        status.textContent = text;
        status.toggleAttribute('data-sx-problem', !!isProblem);
    }
    function words(box) { return JSON.parse(box.getAttribute('data-sx-words')); }

    function ask(box, portions) {
        var abort = window.AbortController ? new AbortController() : null;
        var timer = abort && setTimeout(function () { abort.abort(); }, WAIT);
        var body = new URLSearchParams({ key: box.getAttribute('data-sx-more'), shown: state(box).shown.join(','), portions: String(portions) });
        return fetch(box.getAttribute('data-sx-more-url'), { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: abort ? abort.signal : undefined }).then(function (response) {
            if (response.status === 410) { return null; }
            if (!response.ok) { throw new Error(String(response.status)); }
            return response.json();
        }).finally(function () { clearTimeout(timer); });
    }

    function load(box, portions) {
        var now = state(box), word = words(box), press = button(box);
        if (now.busy || now.isOld || press.hidden) { return Promise.resolve(false); }
        now.busy = true;
        press.setAttribute('aria-disabled', 'true');
        box.setAttribute('data-sx-loading', '');
        say(box, word.loading);
        return ask(box, portions).then(function (answer) {
            if (!answer) { // страница старее шаблона: новые карточки рядом со старыми не сошлись бы
                now.isOld = true;
                press.textContent = word.reload;
                say(box, '');
                return false;
            }
            var added = place(now, answer);
            now.loaded += portions;
            press.hidden = !answer.more;
            box.toggleAttribute('data-sx-done', !answer.more);
            var shown = refresh(now, answer, added);
            var fit = added.filter(function (id) { return shown.indexOf(id) !== -1; }).length;
            say(box, (added.length ? (fit === added.length ? word.added : word.fit) : word.end).replace('{n}', added.length).replace('{m}', fit));
            return added;
        }, function () {
            say(box, word.failed, true);
            return false;
        }).finally(function () {
            now.busy = false;
            press.removeAttribute('aria-disabled');
            box.removeAttribute('data-sx-loading');
        });
    }

    /* Строки таблицы и пункты списка разбирает только <template>. */
    function place(now, answer) {
        var box = document.createElement('template');
        box.innerHTML = answer.html;
        var added = [];
        Array.prototype.slice.call(box.content.querySelectorAll('[data-sx-item]')).forEach(function (card) {
            var id = idOf(card);
            if (now.shown.indexOf(id) !== -1) { card.remove(); return; }
            now.shown.push(id);
            added.push(id);
        });
        var cards = own(now.block, '[data-sx-item]');
        var last = cards[cards.length - 1];
        if (last) { last.parentNode.insertBefore(box.content, last.nextSibling); } else {
            var list = now.block.hasAttribute('data-sx-list') ? now.block : now.block.querySelector('[data-sx-list]');
            list.insertBefore(box.content, list.firstChild);
        }
        return added;
    }

    /* Выбор и карта узнают о новых раньше события: его слушают и скрипты автора. */
    function refresh(now, answer, added) {
        var choices = window.SkeeksPartChoices, map = window.SkeeksPartMap;
        if (choices && answer.choices) { choices.add(now.block, answer.choices); }
        if (map && answer.map) { own(now.block, '[data-sx-part="map"]').forEach(function (box) { map.add(box, answer.map); }); }
        var shown = (choices && choices.apply(now.block)) || own(now.block, '[data-sx-item]').filter(function (card) { return !card.hasAttribute('data-sx-hidden'); }).map(idOf);
        now.block.dispatchEvent(new CustomEvent('sx:block:update', { bubbles: true, detail: { shown: shown, added: added } }));
        return shown;
    }

    // ---------- «Назад» ----------

    function boxes() { return Array.prototype.slice.call(document.querySelectorAll('[data-sx-more]')); }
    /* Который это блок на странице: ключ для этого не годится, он меняется. */
    function nameOf(box) {
        var block = box.closest('[data-sx-block]').getAttribute('data-sx-block');
        return block + '#' + boxes().filter(function (other) { return other.closest('[data-sx-block]').getAttribute('data-sx-block') === block; }).indexOf(box);
    }
    /* В истории — только число порций и место на странице. Чужие записи истории остаются как были. */
    function remember() {
        var loaded = {};
        boxes().forEach(function (box) { if (box.sxMore && box.sxMore.loaded) { loaded[nameOf(box)] = box.sxMore.loaded; } });
        if (!Object.keys(loaded).length) { return; }
        var was = history.state;
        if (was !== null && (typeof was !== 'object' || Array.isArray(was))) { return; }
        history.replaceState(Object.assign({}, was, { sxMore: { loaded: loaded, top: Math.round(window.pageYOffset) } }), '');
    }
    function restore() {
        var was = history.state && history.state.sxMore;
        if (!was || !was.loaded) { return; }
        var isMoved = false;
        var moved = function () { isMoved = true; };
        ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach(function (name) { window.addEventListener(name, moved, { once: true, passive: true }); });
        Promise.all(boxes().map(function (box) {
            var portions = Math.min(Number(was.loaded[nameOf(box)]) || 0, 600);
            return portions > 0 ? load(box, portions) : false;
        })).then(function () {
            // Браузер уже пробовал вернуться на прежнее место, но страница была короче.
            if (!isMoved && was.top) { window.scrollTo({ top: was.top, behavior: 'instant' }); }
            remember();
            guard();
        });
    }

    document.addEventListener('click', function (event) {
        var press = event.target.closest && event.target.closest('.sx-part-more__button');
        var box = press && press.closest('[data-sx-more]');
        if (!box) { return; }
        if (state(box).isOld) { location.reload(); return; }
        load(box, 1).then(function (added) {
            if (!added) { return; }
            remember();
            guard();
            // Кнопки больше нет, а с клавиатуры стояли на ней: дальше — с первой новой карточки.
            if (press.hidden && added.length) {
                var card = own(state(box).block, '[data-sx-item]').filter(function (one) { return idOf(one) === added[0]; })[0];
                var target = card && (card.matches('a[href], button') ? card : card.querySelector('a[href], button'));
                if (target) { target.focus({ preventScroll: true }); }
            }
        });
    });
    // Место на странице запоминается, когда с неё уходят. Обработчика unload нет: с ним браузер не хранил бы страницу целиком.
    window.addEventListener('pagehide', remember);
    var later = 0;
    window.addEventListener('scroll', function () { clearTimeout(later); later = setTimeout(remember, 300); }, { passive: true });
    // Запись истории этой же страницы меняют и другие: каталог, догрузив фильтры, ставит свою, без наших чисел. События об этом нет.
    var watch = 0;
    function guard() {
        watch = watch || setInterval(function () { if (!history.state || !history.state.sxMore) { remember(); } }, 1000);
    }
    document.addEventListener('click', function (event) { if (event.target.closest && event.target.closest('a[href]')) { remember(); } }, true);

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', restore); } else { restore(); }
})();
