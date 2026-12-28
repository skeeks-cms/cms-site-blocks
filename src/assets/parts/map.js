/* Карта Яндекса. До неё не долистали — запросов к службе нет. Не загрузилась — карты нет, а список на месте. */
(function () {
    'use strict';
    if (window.SkeeksPartMap) { return; }
    window.SkeeksPartMap = true;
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
    function idOf(card) { return Number(card.getAttribute('data-sx-item').split(':').pop()); }

    function draw(ymaps, box, points) {
        var block = box.closest('[data-sx-block]');
        var marks = points.map(function (point) {
            var mark = new ymaps.Placemark([point[1], point[2]], { balloonContent: caption(point) });
            mark.events.add('click', function () {
                cards(block).forEach(function (card) { card.toggleAttribute('data-sx-marked', idOf(card) === point[0]); });
            });
            return mark;
        });
        var map = new ymaps.Map(box, { center: [points[0][1], points[0][2]], zoom: 14, controls: ['zoomControl'] }, { suppressMapOpenBlock: true });
        // Колесо и один палец листают страницу, а не карту.
        map.behaviors.disable('scrollZoom');
        if (window.matchMedia('(pointer: coarse)').matches) { map.behaviors.disable('drag'); }
        var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        function show() {
            var hidden = {};
            cards(block).forEach(function (card) { if (card.hasAttribute('data-sx-hidden')) { hidden[idOf(card)] = true; card.removeAttribute('data-sx-marked'); } });
            map.balloon.close();
            var lat = [], lng = [];
            marks.forEach(function (mark, i) {
                var isShown = !hidden[points[i][0]];
                mark.options.set('visible', isShown);
                if (isShown) { lat.push(points[i][1]); lng.push(points[i][2]); }
            });
            if (!lat.length) { return; }
            var from = [Math.min.apply(null, lat), Math.min.apply(null, lng)], to = [Math.max.apply(null, lat), Math.max.apply(null, lng)];
            var move = { duration: calm ? 0 : 300 };
            if (from[0] === to[0] && from[1] === to[1]) { map.setCenter(from, 14, move); } else { map.setBounds([from, to], { checkZoomRange: true, zoomMargin: 40, duration: move.duration }); }
        }
        marks.forEach(function (mark) { map.geoObjects.add(mark); });
        show();
        block.addEventListener('sx:block:update', function (event) { if (event.target === block) { show(); } });
    }

    function start(src) {
        document.querySelectorAll('[data-sx-part="map"]').forEach(function (box) {
            if (box.sxMap) { return; }
            box.sxMap = true;
            var points = JSON.parse(box.getAttribute('data-sx-points'));
            var go = function () {
                load(src).then(function (ymaps) { draw(ymaps, box, points); }).catch(function () { box.remove(); });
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
