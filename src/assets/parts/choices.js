/* Кнопки выбора: прячут карточки своего блока и сообщают об этом событием sx:block:update. Нажатия ловит документ, поэтому подгруженный кусок работает сам. */
(function () {
    'use strict';
    if (window.SkeeksPartChoices) { return; }

    /* Прячет сам элемент: важнее его собственного стиля правила в CSS автора быть не может. Прежний стиль возвращается как был. */
    var styles = new WeakMap();
    function hide(card, isHidden) {
        if (card.hasAttribute('data-sx-hidden') === isHidden) { return; }
        card.toggleAttribute('data-sx-hidden', isHidden);
        if (isHidden) {
            var was = { text: card.getAttribute('style'), value: card.style.getPropertyValue('display'), priority: card.style.getPropertyPriority('display') };
            card.style.setProperty('display', 'none', 'important');
            was.hidden = card.getAttribute('style');
            styles.set(card, was);
            return;
        }
        var style = styles.get(card) || {};
        if (card.getAttribute('style') !== style.hidden) { // пока карточка была спрятана, её стиль менял скрипт автора
            card.style.removeProperty('display');
            if (style.value) { card.style.setProperty('display', style.value, style.priority); }
        } else if (style.text === null) { card.removeAttribute('style'); } else { card.setAttribute('style', style.text); }
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('[data-sx-choice]');
        var part = button && button.closest('[data-sx-part="choices"]');
        var block = part && part.closest('[data-sx-block]');
        if (!block || button.getAttribute('aria-pressed') === 'true') { return; }
        part.querySelectorAll('[data-sx-choice]').forEach(function (other) { other.setAttribute('aria-pressed', String(other === button)); });
        block.dispatchEvent(new CustomEvent('sx:block:update', { bubbles: true, detail: { shown: apply(block, button) } }));
    });

    /* Показывает карточки этой кнопки, остальные прячет. Отвечает номерами видимых. */
    function apply(block, button) {
        var ids = button.getAttribute('data-sx-choice');
        var wanted = ids === '*' ? null : ids.split(',');
        var shown = {};
        block.querySelectorAll('[data-sx-item]').forEach(function (card) {
            // Карточки блока, вложенного в этот, — не его.
            if (card.parentElement.closest('[data-sx-block]') !== block) { return; }
            var id = card.getAttribute('data-sx-item').split(':').pop();
            var isShown = !wanted || wanted.indexOf(id) !== -1;
            hide(card, !isShown);
            if (isShown) { shown[id] = true; }
        });
        return Object.keys(shown).map(Number);
    }

    /* Кнопка «Показать ещё» принесла карточки: groups — [ключ, подпись, порядок, номера]. Известное значение получает номера, новое — свою кнопку на своём месте. */
    function add(block, groups) {
        var part = own(block);
        if (!part) { return; }
        groups.forEach(function (group) {
            var buttons = Array.prototype.slice.call(part.querySelectorAll('[data-sx-choice-key]'));
            var button = buttons.filter(function (one) { return one.getAttribute('data-sx-choice-key') === group[0]; })[0];
            if (button) {
                var ids = button.getAttribute('data-sx-choice').split(',');
                button.setAttribute('data-sx-choice', ids.concat(group[3].map(String).filter(function (id) { return ids.indexOf(id) === -1; })).join(','));
                return;
            }
            button = part.querySelector('[data-sx-choice]').cloneNode(false);
            button.setAttribute('data-sx-choice', group[3].join(','));
            button.setAttribute('data-sx-choice-key', group[0]);
            button.setAttribute('aria-pressed', 'false');
            if (group[2] !== null) { button.setAttribute('data-sx-choice-order', group[2]); }
            button.textContent = group[1];
            var next = buttons.filter(function (one) {
                var order = one.getAttribute('data-sx-choice-order');
                return group[2] !== null && order !== null ? Number(order) > group[2] : one.textContent.localeCompare(group[1], document.documentElement.lang || undefined) > 0;
            })[0];
            part.insertBefore(button, next || (buttons.length ? buttons[buttons.length - 1].nextSibling : part.querySelector('[data-sx-choice]').nextSibling));
        });
        if (part.querySelectorAll('[data-sx-choice-key]').length > 1) { part.hidden = false; }
    }
    function own(block) {
        return Array.prototype.filter.call(block.querySelectorAll('[data-sx-part="choices"]'), function (part) { return part.closest('[data-sx-block]') === block; })[0];
    }

    window.SkeeksPartChoices = {
        add: add,
        /* Применить нынешний выбор к новым карточкам; null — выбора у блока нет. */
        apply: function (block) { var part = own(block); return part ? apply(block, part.querySelector('[aria-pressed="true"]')) : null; }
    };
})();
