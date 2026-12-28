/* Кнопки выбора: прячут карточки своего блока и сообщают об этом событием sx:block:update. Нажатия ловит документ, поэтому подгруженный кусок работает сам. */
(function () {
    'use strict';
    if (window.SkeeksPartChoices) { return; }
    window.SkeeksPartChoices = true;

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
            card.toggleAttribute('data-sx-hidden', !isShown);
            if (isShown) { shown[id] = true; }
        });
        block.dispatchEvent(new CustomEvent('sx:block:update', { bubbles: true, detail: { shown: Object.keys(shown).map(Number) } }));
    });
})();
