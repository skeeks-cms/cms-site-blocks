"""Карта, выбор и слайдер в настоящем Chrome на страницах из example-dealers.php. Служба карт — подменная (ymaps.js), к настоящей запросов нет.

  python tests/stand/browser-list.py 8164 [папка для снимков]

Вместе с проверкой — намеренные поломки скриптов: каждая обязана быть замечена.
"""
import pathlib, re, sys, traceback, urllib.request
from playwright.sync_api import sync_playwright

port = sys.argv[1]
shots = pathlib.Path(sys.argv[2]) if len(sys.argv) > 2 else None
base = f"http://romashka.localhost:{port}"
PARTS = pathlib.Path(__file__).parents[2] / "src/assets/parts"
CITY = {"Все города": 7, "Казань": 2, "Москва": 2, "Рязань": 1, "Тверь": 1}
bad = 0

BREAKS = [
    ("choices.js", "чужой блок тоже отбирается", "if (card.parentElement.closest('[data-sx-block]') !== block) { return; }", "", "nested"),
    ("choices.js", "события нет", "block.dispatchEvent(", "(function () {})(", "map"),
    ("choices.js", "нажатая кнопка не отмечена", "other.setAttribute('aria-pressed', String(other === button));", "", "choices"),
    ("map.js", "служба загружается сразу", "if (!window.IntersectionObserver) { go(); return; }", "go(); return;", "lazy"),
    ("map.js", "сбой оставляет пустое место", "box.remove();", "", "offline"),
    ("map.js", "подпись — HTML", "node.textContent = point[3];", "node.innerHTML = point[3];", "attack"),
    ("map.js", "колесо листает карту", "map.behaviors.disable('scrollZoom');", "", "map"),
    ("map.js", "карта не слушает выбор", "block.addEventListener('sx:block:update'", "block.addEventListener('x'", "map"),
    ("map.js", "карточка не отмечена", "card.toggleAttribute('data-sx-marked', idOf(card) === point[0]);", "", "map"),
    ("choices.js", "стиль автора показывает спрятанное", "card.style.setProperty('display', 'none', 'important');", "card.style.setProperty('display', 'none');", "styles"),
    ("choices.js", "прежний стиль не возвращается", "card.setAttribute('style', style.text);", "card.removeAttribute('style');", "styles"),
    ("choices.js", "чужая правка стиля теряется", "if (card.getAttribute('style') !== style.hidden) {", "if (false) {", "styles"),
    ("map.js", "карта без точек занимает место", "if (isEmpty) {", "if (false) {", "empty"),
    ("map.js", "карта не возвращается", "else if (wasEmpty) {", "else if (false) {", "empty"),
    ("map.js", "размер вернувшейся карты не перечитан", "if (isBack) { map.container.fitToViewport(); }", "", "empty"),
    ("map.js", "выбор до загрузки службы забыт", "show = draw(ymaps, box, points); update();", "show = draw(ymaps, box, points); show(points, false);", "early"),
    ("map.js", "у контактов ищется карточка", "if (point[0] !== null) {", "if (true) {", "contacts"),
    ("script.js", "кнопки ставятся дважды", "if (slider.querySelector('.cards-slider__buttons')) { return; }", "", "sliders"),
    ("script.js", "берётся чужой слайдер", "'[data-slider=\"cards-slider\"]'", "'.cards-slider'", "sliders"),
]


def fetch(url):
    # Имя *.localhost понимает только браузер.
    request = urllib.request.Request(url.replace("romashka.localhost", "127.0.0.1"), headers={"Host": f"romashka.localhost:{port}"})
    return urllib.request.urlopen(request, timeout=20).read().decode()


def changed(text, was, now, times):
    if text.count(was) != times:
        sys.exit(f"НЕТ МЕСТА: {was}")
    return text.replace(was, now)


class Run:
    def __init__(self, browser, change=None):
        self.browser, self.change, self.problems = browser, change, []

    def open(self, path, width=1280, height=900, before=None, **more):
        context = self.browser.new_context(viewport={"width": width, "height": height}, **more)
        page = context.new_page()
        page.asked, page.errors = [], []
        page.on("request", lambda r: page.asked.append(r.url))
        page.on("pageerror", lambda e: page.errors.append(str(e)))
        page.route("**/*yandex*/**", lambda route: route.abort())  # на всякий случай
        if self.change:
            file, _, was, now, _ = self.change
            if file == "script.js":  # скрипт шаблона: в общем файле страницы, у обеих копий; отпечаток файла в странице мешал бы подмене
                page.route("**/site-blocks/page-*.js*", lambda route: route.fulfill(body=changed(fetch(route.request.url), was, now, 2), content_type="text/javascript; charset=utf-8"))
                page.route(base + path, lambda route: route.fulfill(body=re.sub(r' integrity="[^"]*"', "", fetch(route.request.url)), content_type="text/html; charset=utf-8"))
            else:
                text = changed((PARTS / file).read_text(encoding="utf-8"), was, now, 1)
                page.route(f"**/{file}*", lambda route: route.fulfill(body=text, content_type="text/javascript; charset=utf-8"))
        before and before(page)
        page.goto(base + path, wait_until="load")
        page.wait_for_timeout(150)
        return page

    def check(self, name, ok, about=""):
        ok or self.problems.append(f"{name} — {about}")
        if not self.change:
            print(("ok    " if ok else "FAIL  ") + name + ("" if ok else f" — {about}"), flush=True)


def shown(page):
    return page.evaluate("[...document.querySelectorAll('main.dl [data-sx-item]')].filter(e => e.getClientRects().length).map(e => e.querySelector('.card__title').textContent.trim())")


def points(page):
    return page.locator(".stand-point:visible").count()


def draw(page):
    page.locator(".sx-part-map").scroll_into_view_if_needed()
    page.wait_for_function("window.ymapsLog && ymapsLog.length", timeout=8000)


def choices(run):
    page = run.open("/dilery")
    names = page.locator(".sx-part-choices__button").all_inner_texts()
    run.check("кнопки: все и города по алфавиту", names == list(CITY), names)
    for name, count in CITY.items():
        page.get_by_role("button", name=name, exact=True).click()
        on = page.locator(".sx-part-choices__button[aria-pressed=true]").all_inner_texts()
        run.check(f"«{name}»: {count}", len(shown(page)) == count and on == [name], [shown(page), on])
    # С клавиатуры
    page.locator(".sx-part-choices__button").first.focus()
    page.keyboard.press("Tab")
    page.keyboard.press("Space")
    run.check("с клавиатуры", len(shown(page)) == 2 and page.evaluate("document.activeElement.textContent") == "Казань", shown(page))
    run.check("ошибок скриптов нет", not page.errors, page.errors)


def lazy(run):
    page = run.open("/dilery", height=300, before=lambda page: page.add_init_script("new MutationObserver((m, o) => { if (document.head) { o.disconnect(); document.head.insertAdjacentHTML('beforeend', '<style>main.dl{padding-top:2500px!important}</style>'); } }).observe(document, {childList: true, subtree: true})"))
    page.wait_for_timeout(500)
    before = [u for u in page.asked if "ymaps" in u]
    height = page.evaluate("document.documentElement.scrollHeight")
    draw(page)
    run.check("до карты не долистали — службы нет", not before, before)
    run.check("место карты занято заранее", page.evaluate("document.documentElement.scrollHeight") == height, height)
    run.check("к настоящей службе запросов нет", not [u for u in page.asked if "yandex" in u])


def map_(run):
    page = run.open("/dilery")
    draw(page)
    run.check("точки — у всех, кроме записей без точки", points(page) == 5, points(page))
    log = page.evaluate("[ymapsLog.length, ymapsLog[0].behaviors.off.join(), ymapsLog[0].last[0]]")
    run.check("колесо листает страницу", log[0] == 1 and "scrollZoom" in log[1] and log[2] == "bounds", log)
    page.locator(".stand-point").nth(2).dispatch_event("click")
    marked = page.evaluate("[...document.querySelectorAll('[data-sx-marked]')].map(e => e.querySelector('.card__title').textContent.trim())")
    link = page.locator(".stand-balloon a")
    run.check("нажатие: подпись со ссылкой, карточка отмечена", marked == ["Волга-Сервис"] and link.count() == 1 and link.inner_text() == "Волга-Сервис" and "dealer-3" in link.get_attribute("href"), [marked, page.locator(".stand-balloon").inner_html()])
    page.get_by_role("button", name="Москва", exact=True).click()
    run.check("выбор: на карте только нужные точки", points(page) == 2 and page.locator("[data-sx-marked]").count() == 0 and page.locator(".stand-balloon").is_hidden(), points(page))
    page.get_by_role("button", name="Тверь", exact=True).click()
    run.check("одна точка — по центру", points(page) == 1 and page.evaluate("ymapsLog[0].last[0]") == "center", points(page))
    page.get_by_role("button", name="Все города", exact=True).click()
    run.check("все — снова все", points(page) == 5 and len(shown(page)) == 7, points(page))


def styles(run):
    page = run.open("/dilery")
    # Хуже для нас не бывает: важное правило автора с идентификатором, свой стиль карточки, обёртка карточки из нескольких корней.
    page.add_style_tag(content="#hard#hard#hard [data-sx-item], #hard#hard#hard .card{display:flex !important}")
    page.evaluate("""() => { document.querySelector('main.dl').id = 'hard'; const cards = document.querySelectorAll('main.dl [data-sx-item]');
        cards[0].setAttribute('style', 'display:contents'); cards[1].setAttribute('style', 'color:red;display:grid!important'); cards[2].setAttribute('style', ''); window.was = [...cards].map(e => e.getAttribute('style')); }""")
    click = lambda name: page.get_by_role("button", name=name, exact=True).click()
    click("Тверь")
    seen = page.evaluate("[...document.querySelectorAll('main.dl [data-sx-item], main.dl .card__title')].filter(e => e.getClientRects().length).map(e => e.closest('[data-sx-item]').getAttribute('data-sx-item'))")
    run.check("важное правило автора спрятанное не покажет", len(seen) == 2 and len(set(seen)) == 1, seen)
    click("Рязань")
    click("Все города")
    now = page.evaluate("[JSON.stringify([...document.querySelectorAll('main.dl [data-sx-item]')].map(e => e.getAttribute('style'))), JSON.stringify(was), document.querySelectorAll('[data-sx-hidden]').length]")
    run.check("прежний стиль вернулся до буквы", now[0] == now[1] and now[2] == 0, now)
    click("Тверь")
    page.evaluate("document.querySelector('main.dl [data-sx-item]').style.width = '50%'")
    click("Все города")
    own = page.evaluate("(e => [e.style.display, e.style.width])(document.querySelector('main.dl [data-sx-item]'))")
    run.check("правка скрипта автора за это время цела", own == ["contents", "50%"], own)


def empty(run):
    page = run.open("/dilery")
    page.add_style_tag(content=".sx-part-map{display:block !important}")
    draw(page)
    box, list_ = page.locator(".sx-part-map"), page.locator("main.dl .cards-grid")
    gap = lambda: page.evaluate("Math.round(document.querySelector('main.dl .cards-grid').getBoundingClientRect().top - document.querySelector('.sx-part-choices').getBoundingClientRect().bottom)")
    page.get_by_role("button", name="Рязань", exact=True).click()
    run.check("точек нет — карты и её места нет", box.is_hidden() and gap() == 24 and len(shown(page)) == 1, gap())
    page.set_viewport_size({"width": 700, "height": 900})  # пока карты не видно, место для неё меняется
    page.get_by_role("button", name="Москва", exact=True).click()
    last = page.evaluate("[ymapsLog.length, ...ymapsLog[0].last]")
    run.check("точки есть — карта вернулась и показывает их", box.is_visible() and points(page) == 2 and last[:3] == [1, "bounds", [[55.7558, 37.5], [55.8, 37.6173]]] and last[3]["duration"] == 0, [points(page), last])
    run.check("ошибок скриптов нет", not page.errors, page.errors)


def early(run):
    # Выбрали раньше, чем долистали до карты.
    far = lambda page: page.add_init_script("new MutationObserver((m, o) => { if (document.head) { o.disconnect(); document.head.insertAdjacentHTML('beforeend', '<style>.sx-part-choices{margin-bottom:2500px}</style>'); } }).observe(document, {childList: true, subtree: true})")
    asked = lambda page: len([u for u in page.asked if "ymaps" in u])
    page = run.open("/dilery", height=500, before=far)
    page.get_by_role("button", name="Тверь", exact=True).click()
    before = asked(page)
    draw(page)
    page.wait_for_timeout(100)
    run.check("выбор до загрузки: на карте только выбранное", before == 0 and points(page) == 1 and page.evaluate("ymapsLog[0].last[0]") == "center", [before, points(page)])
    page = run.open("/dilery", height=500, before=far)
    page.get_by_role("button", name="Рязань", exact=True).click()
    page.locator("main.dl .cards-grid").scroll_into_view_if_needed()
    page.wait_for_timeout(400)
    run.check("показать нечего — карты нет, службу не зовём", page.locator(".sx-part-map").is_hidden() and asked(page) == 0, asked(page))
    page.get_by_role("button", name="Казань", exact=True).click()
    draw(page)
    page.wait_for_timeout(100)
    run.check("точки появились — карта загрузилась", points(page) == 2 and not page.errors, [points(page), page.errors])


def contacts(run):
    page = run.open("/adresa")
    draw(page)
    page.locator(".stand-point").first.dispatch_event("click")
    calls = page.evaluate("ymapsLog[0].marks.map(m => m.calls())")
    run.check("контакты: подпись есть, карточку не ищем и не отмечаем", points(page) == 1 and page.locator(".stand-balloon").is_visible() and calls == [0] and page.locator("[data-sx-marked]").count() == 0 and not page.errors, [points(page), calls, page.errors])


def sliders(run):
    page = run.open("/dva-slaydera")
    panels = lambda: page.evaluate("[...document.querySelectorAll('.cards-slider')].map(e => e.querySelectorAll('.cards-slider__buttons').length)")
    run.check("копия под другим кодом: кнопки у каждого одни, у чужого слайдера их нет", panels() == [0, 1, 1], panels())
    # Кнопки листают свой слайдер.
    page.get_by_role("button", name="Вперёд").nth(1).click()
    page.wait_for_timeout(900)
    at = page.evaluate("[...document.querySelectorAll('.cards-slider__track')].map(e => e.scrollLeft > 0)")
    run.check("кнопки листают свой слайдер", at == [False, False, True] and not page.errors, [at, page.errors])
    # Подгруженный кусок приходит без кнопок и со скриптом страницы: он выполняется ещё раз.
    page.evaluate("""async () => { const html = await (await fetch('/dilery-slayder')).text(), doc = new DOMParser().parseFromString(html, 'text/html'), piece = doc.querySelector('main.dl [data-sx-block^="content:"]');
        piece.id = 'piece'; document.querySelector('main.dl').append(piece); const old = [...document.scripts].find(s => s.src.includes('/site-blocks/page-')), again = document.createElement('script'); again.src = old.src + '?again'; await new Promise(done => { again.onload = done; document.body.append(again); }); }""")
    run.check("подгруженный кусок получил кнопки, у прежних они не удвоились", panels() == [0, 1, 1, 1], panels())
    page.locator("#piece").get_by_role("button", name="Вперёд").click()
    page.wait_for_timeout(900)
    run.check("кнопки куска работают", page.evaluate("document.querySelector('#piece .cards-slider__track').scrollLeft") > 0)


def offline(run):
    for name, reply in {"служба недоступна": lambda route: route.abort(), "вместо службы пустой ответ": lambda route: route.fulfill(body="", content_type="text/javascript")}.items():
        page = run.open("/dilery", before=lambda page: page.route("**/stand-ymaps.js*", reply))
        page.wait_for_timeout(700)
        page.get_by_role("button", name="Казань", exact=True).click()
        run.check(f"{name}: карты нет, список и выбор работают", page.locator(".sx-part-map").count() == 0 and len(shown(page)) == 2 and not page.errors, [page.locator(".sx-part-map").count(), page.errors])


def attack(run):
    page = run.open("/dilery")
    # Своя карта с вредной точкой: скрипт читает признак при подключении.
    page.evaluate("""() => { const map = document.querySelector('.sx-part-map').cloneNode(false), block = document.createElement('div'); block.dataset.sxBlock = 'content:evil'; block.id = 'evil';
        map.setAttribute('data-sx-points', JSON.stringify([[1, 55, 37, '<img src=x onerror="window.hit=1">', '/a"onmouseover="window.hit=1']])); block.append(map); document.querySelector('main.dl').prepend(block); window.sxPartMap.push('/stand-ymaps.js'); }""")
    page.locator("#evil .stand-point").dispatch_event("click")
    page.wait_for_timeout(300)
    page.locator("#evil .stand-balloon a").hover()
    html = page.locator("#evil .stand-balloon").inner_html()
    run.check("код в названии и адресе не выполняется", page.evaluate("window.hit") is None and page.locator("#evil .stand-balloon img").count() == 0 and "&lt;img" in html, html)


def nested(run):
    # Два блока на странице и блок внутри блока: каждый отбирает только своё.
    page = run.open("/dilery")
    page.evaluate("""() => { const one = document.querySelector('main.dl [data-sx-block^="content:"]'), two = one.cloneNode(true); two.id = 'two'; two.querySelector('.sx-part-map').remove(); one.after(two);
        const inner = document.createElement('div'); inner.dataset.sxBlock = 'content:x'; inner.innerHTML = '<p id="inner" data-sx-item="content_element:1">внутри</p>'; one.appendChild(inner); }""")
    page.locator(".sx-part-choices").first.get_by_role("button", name="Тверь").click()
    count = page.evaluate("[document.querySelectorAll('#two [data-sx-hidden]').length, document.getElementById('inner').hasAttribute('data-sx-hidden'), document.querySelectorAll('[data-sx-hidden]').length]")
    run.check("два блока и вложенный не мешают друг другу", count == [0, False, 6], count)
    # Подгруженный кусок: своя карта и кнопки работают без перезагрузки.
    page.evaluate("""() => { const piece = document.getElementById('two').cloneNode(true), map = document.querySelector('.sx-part-map').cloneNode(false); piece.id = 'three'; piece.prepend(map);
        document.querySelector('main.dl').prepend(piece); (window.sxPartMap = window.sxPartMap || []).push('/stand-ymaps.js'); }""")
    page.locator("#three .stand-point").first.wait_for()
    run.check("подгруженный кусок: карта появилась", page.locator("#three .stand-point").count() == 5)


def slider(run):
    page = run.open("/dilery-slayder")
    back, forward = page.get_by_role("button", name="Назад"), page.get_by_role("button", name="Вперёд")
    at = lambda: page.evaluate("Math.round(document.querySelector('.cards-slider__track').scrollLeft)")
    visible = page.evaluate("(() => { const t = document.querySelector('.cards-slider__track').getBoundingClientRect(); return [...document.querySelectorAll('.cards-slider__track > *')].filter(e => { const r = e.getBoundingClientRect(); return r.left >= t.left - 1 && r.right <= t.right + 1; }).length })()")
    run.check("видно три карточки, «назад» погашена", visible == 3 and back.is_disabled() and forward.is_enabled(), visible)
    for _ in range(2):
        forward.click()
        page.wait_for_timeout(900)
    run.check("вперёд — до края, «вперёд» погашена", at() > 0 and back.is_enabled() and forward.is_disabled(), at())
    page.get_by_role("button", name="Казань", exact=True).click()
    page.wait_for_timeout(200)
    run.check("выбор: всё поместилось — кнопок нет, список с начала", page.locator(".cards-slider__buttons").is_hidden() and at() == 0 and len(shown(page)) == 2, [at(), shown(page)])
    page.get_by_role("button", name="Все города", exact=True).click()
    page.wait_for_timeout(200)
    page.locator(".cards-slider__track").focus()
    page.keyboard.press("ArrowRight")
    page.wait_for_timeout(700)
    run.check("с клавиатуры — стрелками", at() > 0 and page.locator(".cards-slider__buttons").is_visible(), at())
    page = run.open("/dilery-slayder", reduced_motion="reduce")
    page.get_by_role("button", name="Вперёд").click()
    page.wait_for_timeout(60)
    run.check("без плавности, если движение просили убавить", page.evaluate("document.querySelector('.cards-slider__track').scrollLeft") > 0)


def noscript(run):
    page = run.open("/dilery", java_script_enabled=False)
    run.check("без скрипта: список целиком, ни кнопок, ни пустой карты", page.locator("main.dl [data-sx-item]:visible").count() == 7 and page.locator(".sx-part-choices").is_hidden() and page.locator(".sx-part-map").is_hidden())
    page = run.open("/dilery-slayder", java_script_enabled=False)
    run.check("слайдер без скрипта листается сам, кнопок нет", page.locator(".cards-slider__buttons").count() == 0 and page.locator("main.dl [data-sx-item]").count() == 7)


def screens(run):
    for width in (1280, 768, 360):
        for path in ("/dilery", "/dilery-slayder"):
            page = run.open(path, width, 800, **({"is_mobile": True, "has_touch": True} if width == 360 else {}))
            if path == "/dilery":
                draw(page)
                page.evaluate("scrollTo(0,0)")
            wide = page.evaluate("document.documentElement.scrollWidth")
            low = page.evaluate("Math.min(...[...document.querySelectorAll('.sx-part-choices__button')].map(e => e.getBoundingClientRect().height))")
            run.check(f"{width} точек, {path}: не шире экрана, кнопки не ниже 44", wide <= width and low >= 44, [wide, low])
            if width == 360 and path == "/dilery":
                run.check("телефон: палец листает страницу", "drag" in page.evaluate("ymapsLog[0].behaviors.off.join()"))
            shots and page.screenshot(path=str(shots / f"{path[1:]}-{width}.png"), full_page=True)


CASES = {"choices": choices, "lazy": lazy, "map": map_, "styles": styles, "empty": empty, "early": early, "contacts": contacts, "sliders": sliders, "offline": offline, "attack": attack, "nested": nested, "slider": slider, "noscript": noscript, "screens": screens}
with sync_playwright() as p:
    browser = p.chromium.launch(channel="chrome")
    for case in CASES.values():
        run = Run(browser)
        try:
            case(run)
        except Exception as error:
            run.problems.append(str(error))
            traceback.print_exc(limit=-1)
        bad += len(run.problems)
    for change in BREAKS:
        run = Run(browser, change)
        try:
            CASES[change[4]](run)
        except Exception as error:
            run.problems.append(str(error).splitlines()[0])
        bad += not run.problems
        print(("ЗАМЕЧЕНО  " if run.problems else "ПРОПУЩЕНО  ") + change[1], flush=True)
    browser.close()
print("\nне прошло", bad)
sys.exit(1 if bad else 0)
