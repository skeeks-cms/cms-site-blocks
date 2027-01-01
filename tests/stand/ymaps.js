/* Подмена службы карт для стенда: настоящая не вызывается. Точки — кнопками, подпись вставляется как HTML, как это делает настоящая. */
(function () {
    'use strict';
    window.ymapsLog = [];
    function Placemark(coords, props) {
        var handlers = [];
        this.coords = coords;
        this.events = { add: function (name, call) { handlers.push(call); } };
        this.options = { set: function (name, value) { this[name] = value; this.draw && this.draw(); }, visible: true };
        this.calls = function () { return handlers.length; };
        this.fire = function () { handlers.forEach(function (call) { call(); }); };
        this.props = props;
    }
    function Map(box, state, options) {
        box = typeof box === 'string' ? document.getElementById(box) : box; // настоящая принимает и номер блока
        var plane = document.createElement('div'), marks = [], area = null, now = function () { return box.clientWidth + 'x' + box.clientHeight; }, size = now(), balloon = document.createElement('div'), map = this;
        plane.style.cssText = 'position:absolute;inset:0;background:repeating-linear-gradient(0deg,#e4ecdf 0 38px,#d3dfcb 38px 40px),repeating-linear-gradient(90deg,transparent 0 58px,#d3dfcb 58px 60px)';
        balloon.className = 'stand-balloon';
        balloon.style.cssText = 'position:absolute;left:12px;top:12px;padding:8px 12px;background:#fff;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,.3);z-index:2';
        balloon.hidden = true;
        box.appendChild(plane);
        plane.appendChild(balloon);
        function draw() {
            plane.hidden = size !== now() || !box.clientHeight; // место изменилось, а служба об этом не знает: настоящая рисует не ту часть
            marks.forEach(function (mark) {
                mark.node.hidden = !mark.options.visible;
                var a = area || [[mark.coords[0] - 1, mark.coords[1] - 1], [mark.coords[0] + 1, mark.coords[1] + 1]];
                mark.node.style.top = 90 - 80 * (mark.coords[0] - a[0][0]) / ((a[1][0] - a[0][0]) || 1) + '%';
                mark.node.style.left = 10 + 80 * (mark.coords[1] - a[0][1]) / ((a[1][1] - a[0][1]) || 1) + '%';
            });
        }
        this.container = { fitToViewport: function () { size = now(); draw(); } };
        this.behaviors = { off: [], disable: function (name) { this.off.push(name); } };
        this.balloon = { close: function () { balloon.hidden = true; } };
        this.geoObjects = { add: function (mark) {
            var node = document.createElement('button');
            node.type = 'button';
            node.className = 'stand-point';
            node.textContent = '●';
            node.style.cssText = 'position:absolute;transform:translate(-50%,-50%);border:0;background:none;color:#c0392b;font-size:28px;line-height:1;cursor:pointer';
            node.onclick = function () { mark.fire(); balloon.innerHTML = mark.props.balloonContent; balloon.hidden = false; };
            mark.node = node;
            mark.options.draw = draw;
            marks.push(mark);
            plane.appendChild(node);
            draw();
        } };
        this.setBounds = function (bounds, more) { area = bounds; map.last = ['bounds', bounds, more]; draw(); };
        this.setCenter = function (center, zoom, more) { area = [[center[0] - 0.01, center[1] - 0.01], [center[0] + 0.01, center[1] + 0.01]]; map.last = ['center', center, more]; draw(); };
        this.marks = marks;
        window.ymapsLog.push(this);
    }
    // Подсказки адреса, поиск и перо: есть, но молчат — адрес вводит покупатель.
    var quiet = function () { var self = new Proxy(function () {}, { get: function (t, name) { return typeof name === 'symbol' ? undefined : self; }, apply: function () { return self; }, construct: function () { return self; } }); return self; };
    Map.prototype = new Proxy({}, { get: function (t, name) { return typeof name === 'symbol' || name === 'last' ? undefined : quiet(); } });
    window.ymaps = { SuggestView: quiet(), geocode: quiet(), suggest: quiet(), control: quiet(), templateLayoutFactory: quiet(), util: quiet(), ready: function (call) { setTimeout(call, 50); }, Map: Map, Placemark: Placemark };
})();
