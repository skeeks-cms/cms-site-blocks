/* Кнопки «назад» и «вперёд». Листается слайдер и без них: пальцем, колесом и стрелками. */
/* Скрипт берёт только слайдеры с признаком data-slider="cards-slider" из своей обёртки. Копия под другим кодом с этими же файлами работает как есть.
   Меняете в копии скрипт или вид — замените слово cards-slider на своё во всех её файлах: в обёртке, CSS и здесь. */
document.querySelectorAll('[data-slider="cards-slider"]').forEach(function (slider) {
    if (slider.querySelector('.cards-slider__buttons')) { return; } // кнопки уже есть: скрипт на странице не один или выполнен ещё раз
    var track = slider.querySelector('.cards-slider__track');
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    var panel = document.createElement('div');
    panel.className = 'cards-slider__buttons';
    var buttons = [['Назад', '←', -1], ['Вперёд', '→', 1]].map(function (one) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'cards-slider__button';
        button.setAttribute('aria-label', one[0]);
        button.textContent = one[1];
        button.addEventListener('click', function () {
            track.scrollBy({ left: one[2] * track.clientWidth, behavior: calm.matches ? 'auto' : 'smooth' });
        });
        panel.appendChild(button);
        return button;
    });
    function update() {
        var room = track.scrollWidth - track.clientWidth;
        panel.hidden = room <= 1; // всё поместилось
        buttons[0].disabled = track.scrollLeft <= 1;
        buttons[1].disabled = track.scrollLeft >= room - 1;
    }
    slider.insertBefore(panel, track);
    track.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    // Кнопки выбора спрятали часть карточек: листать снова с начала.
    var block = slider.closest('[data-sx-block]');
    block.addEventListener('sx:block:update', function (event) { if (event.target === block) { track.scrollLeft = 0; update(); } });
    if (window.ResizeObserver) { new ResizeObserver(update).observe(track); }
    update();
});
