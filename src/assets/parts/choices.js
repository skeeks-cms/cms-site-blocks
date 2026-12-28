/* Кнопки выбора: прячут карточки своего блока и сообщают об этом событием sx:block:update. Нажатия ловит документ, поэтому подгруженный кусок работает сам. */
(function () {
    'use strict';
    if (window.SkeeksPartChoices) { return; }
    window.SkeeksPartChoices = true;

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
        var ids = button.getAttribute('data-sx-choice');
        var wanted = ids === '*' ? null : ids.split(',');
        var shown = {};
        part.querySelectorAll('[data-sx-choice]').forEach(function (other) { other.setAttribute('aria-pressed', String(other === button)); });
        block.querySelectorAll('[data-sx-item]').forEach(function (card) {
            // Карточки блока, вложенного в этот, — не его.
            if (card.parentElement.closest('[data-sx-block]') !== block) { return; }
            var id = card.getAttribute('data-sx-item').split(':').pop();
            var isShown = !wanted || wanted.indexOf(id) !== -1;
            hide(card, !isShown);
            if (isShown) { shown[id] = true; }
        });
        block.dispatchEvent(new CustomEvent('sx:block:update', { bubbles: true, detail: { shown: Object.keys(shown).map(Number) } }));
    });
})();
