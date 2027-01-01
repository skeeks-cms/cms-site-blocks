/* Карта Яндекса. До неё не долистали — запросов к службе нет. Не загрузилась — карты нет, а список на месте. */
(function () {
    'use strict';
    if (window.SkeeksPartMap) { return; }
    window.SkeeksPartMap = { add: function (box, points) { if (box.sxMap) { box.sxMap.add(points); } } };
    var WAIT = 15000;
    var service = null;

    function load(src) {
        service = service || new Promise(function (resolve, reject) {
            var ready = function () {
                if (window.ymaps && window.ymaps.ready) { window.ymaps.ready(function () { resolve(window.ymaps); }, reject); } else { reject(); }
            };
            // Без ответа служба тоже не загрузилась: пустое место на странице хуже, чем его отсутствие.
            setTimeout(reject, WAIT);
            if (window.ymaps) { ready(); return; }
            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = ready;
            script.onerror = reject;
            document.head.appendChild(script);
        });
        return service;
    }

    /* Подпись собирается из текста: служба принимает HTML, а название записи — нет. */
    function caption(point) {
        var node = document.createElement(point[4] ? 'a' : 'span');
        node.textContent = point[3];
        if (point[4]) { node.setAttribute('href', point[4]); }
        return node.outerHTML;
    }

    function cards(block) {
        return Array.prototype.filter.call(block.querySelectorAll('[data-sx-item]'), function (card) { return card.parentElement.closest('[data-sx-block]') === block; });
    }
    /* Номер записи. У контактов его нет ни у карточки, ни у точек (null): карточка одна на все адреса, отмечать и прятать нечего. */
    function idOf(card) { return Number(card.getAttribute('data-sx-item').split(':').pop()); }

    function draw(ymaps, box, points) {
        var block = box.closest('[data-sx-block]');
        var mark = function (point) {
            var mark = new ymaps.Placemark([point[1], point[2]], { balloonContent: caption(point) });
            if (point[0] !== null) { mark.events.add('click', function () {
                cards(block).forEach(function (card) { card.toggleAttribute('data-sx-marked', idOf(card) === point[0]); });
            }); }
            map.geoObjects.add(mark);
            return mark;
        };
        var map = new ymaps.Map(box, { center: [points[0][1], points[0][2]], zoom: 14, controls: ['zoomControl'] }, { suppressMapOpenBlock: true });
        // Колесо и один палец листают страницу, а не карту.
        map.behaviors.disable('scrollZoom');
        if (window.matchMedia('(pointer: coarse)').matches) { map.behaviors.disable('drag'); }
        var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var marks = points.map(mark);

        /* Показать эти точки. isBack — карта только что была спрятана: размер места служба сама не перечитает, а двигаться карте неоткуда. */
        return function (shown, isBack) {
            map.balloon.close();
            while (marks.length < points.length) { marks.push(mark(points[marks.length])); } // точки порции
            marks.forEach(function (mark, i) { mark.options.set('visible', shown.indexOf(points[i]) !== -1); });
            if (!shown.length) { return; }
            if (isBack) { map.container.fitToViewport(); }
            var lat = shown.map(function (point) { return point[1]; }), lng = shown.map(function (point) { return point[2]; });
            var from = [Math.min.apply(null, lat), Math.min.apply(null, lng)], to = [Math.max.apply(null, lat), Math.max.apply(null, lng)];
            var move = { duration: calm || isBack ? 0 : 300 };
            if (from[0] === to[0] && from[1] === to[1]) { map.setCenter(from, 14, move); } else { map.setBounds([from, to], { checkZoomRange: true, zoomMargin: 40, duration: move.duration }); }
        };
    }

    function start(src) {
        document.querySelectorAll('[data-sx-part="map"]').forEach(function (box) {
            if (box.sxMap) { return; }
            var points = JSON.parse(box.getAttribute('data-sx-points'));
            var block = box.closest('[data-sx-block]');
            var show = null, isEmpty = false;
            // Выбор слушаем сразу, а не с приходом службы: пока показать нечего, места карта не занимает, и служба ей не нужна.
            var update = function () {
                var hidden = {}, wasEmpty = isEmpty;
                cards(block).forEach(function (card) { if (card.hasAttribute('data-sx-hidden')) { hidden[idOf(card)] = true; card.removeAttribute('data-sx-marked'); } });
                var shown = points.filter(function (point) { return point[0] === null || !hidden[point[0]]; });
                isEmpty = !shown.length;
                if (isEmpty) { box.style.setProperty('display', 'none', 'important'); } else if (wasEmpty) { box.style.removeProperty('display'); }
                if (show) { show(shown, wasEmpty); }
            };
            box.sxMap = { add: function (more) { Array.prototype.push.apply(points, more); } };
            update();
            block.addEventListener('sx:block:update', function (event) { if (event.target === block) { update(); } });
            var go = function () {
                load(src).then(function (ymaps) { show = draw(ymaps, box, points); update(); }).catch(function () { box.remove(); });
            };
            if (!window.IntersectionObserver) { go(); return; }
            var watch = new IntersectionObserver(function (entries) {
                if (entries.some(function (entry) { return entry.isIntersecting; })) { watch.disconnect(); go(); }
            }, { rootMargin: '200px' });
            watch.observe(box);
        });
    }

    var queue = window.sxPartMap || [];
    window.sxPartMap = { push: start };
    queue.forEach(start);
})();
