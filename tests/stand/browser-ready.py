"""Образцы с готовым поведением в настоящем Chrome, 1280 и 360: окно с формой, большое меню, «открыто сейчас».

  python browser-ready.py http://vitrina8.localhost:8304 КЛЮЧ [папка снимков]

Собирает всё через API, как помощник: форма, три образца без правок, шапка и подвал. Повторный запуск берёт собранное. Нужны права cms.view.script и cms.form.write, у магазина — раздел catalog с подразделами.
"""
import datetime, json, os, pathlib, socket, sys, urllib.error, urllib.request
from playwright.sync_api import sync_playwright
sys.stdout.reconfigure(encoding="utf-8")
base, key = sys.argv[1].rstrip("/"), sys.argv[2]; out = pathlib.Path(sys.argv[3]) if len(sys.argv) > 3 else None
find = socket.getaddrinfo; socket.getaddrinfo = lambda host, *a, **k: find("127.0.0.1" if str(host).endswith(".localhost") else host, *a, **k)
bad = total = 0; spoiled = []
# Поломка: ["что в скрипте", "чем заменить"] — испытание обязано её заметить (browser-ready-breaks.py)
broken = json.loads(os.environ.get("SX_BREAK", "null"))
examples = pathlib.Path(__file__).resolve().parents[2] / "examples"


def check(ok, what, more=""):
    global bad, total
    total += 1; bad += not ok
    if not ok: print("СБОЙ ", what, "—", more)


def api(tool, args=None, may=False):
    request = urllib.request.Request(f"{base}/cms/rest-api/tools/{tool}", json.dumps(args or {}).encode(), {"Authorization": "Bearer " + key, "Content-Type": "application/json"})
    try:
        return json.loads(urllib.request.urlopen(request, timeout=60).read())["data"]
    except urllib.error.HTTPError as e:
        if may: return None
        sys.exit(f"ОТКАЗ {tool}: {e.read().decode('utf-8', 'replace')[:600]}")


def save(code, source, parts, purpose=None):
    was = api("cms_view_get", {"code": code}, True)
    args = {"code": code, "parts": parts} | ({"source": source} if source else {}) | ({"purpose": purpose} if purpose else {}) | ({"version": api("cms_view_version_list", {"code": code, "limit": 1})["items"][0]["version"]} if was else {})
    new = api("cms_view_draft_save", args); check(new["valid"], f"{code} проходит проверку", new)
    if new["version"] != new["published_version"]: api("cms_view_publish", {"code": code, "version": new["version"], "current_version": new["published_version"]})


def build():
    forms = [f["code"] for f in api("cms_view_source_get", {"source": "form"})["forms"]]; text = "skeeks\\cms\\relatedProperties\\propertyTypes\\PropertyTypeText"
    if "callback" not in forms:
        api("form2_form_create_full", {"form": {"name": "Заказ звонка", "code": "callback", "is_add_legal_checkbox": True}, "properties": [{"name": "Телефон", "code": "phone", "component": text, "component_settings": {"fieldElement": "phone"}, "is_required": True},
            {"name": "Откуда", "code": "source", "component": text, "component_settings": {"fieldElement": "hiddenInput"}}]})
    days = lambda list_, start, end: {"day": [str(d) for d in list_], "startHour": start, "startMinutes": "00", "endHour": end, "endMinutes": "00"}
    api("cms_site_update", {"work_time": json.dumps([days([1, 2, 3, 4, 5], "09", "18"), days([6], "10", "16")])})
    for code, source in {"form-window": "contacts", "big-menu": "section", "open-now": "contacts"}.items():
        save(code, source, api("cms_view_source_get", {"source": source, "example": code})["example"]["parts"])
    save("rb-head", None, {"item": '<header class="rb-head"><a href="/">{{ site.name }}</a><sx-block type="section" parent="catalog" limit="24" view="big-menu"></sx-block><sx-block type="contacts" view="open-now"></sx-block><a class="rb-call" href="#zayavka">Заказать звонок</a></header>',
        "css": ".rb-head{display:flex;flex-wrap:wrap;align-items:center;gap:12px 24px;box-sizing:border-box;max-width:1280px;margin:0 auto;padding:12px 20px}.rb-head .big-menu{order:3}@media(max-width:767px){.rb-head .big-menu{flex:1 0 100%}}"}, "header")
    save("rb-foot", None, {"item": '<footer style="padding:40px 20px"><a class="rb-topic" href="#zayavka" data-topic="Пластиковые окна">Узнать цену</a><sx-block type="contacts" view="form-window"></sx-block></footer>'}, "footer")
    for place, view in (("header", "rb-head"), ("footer", "rb-foot")):
        now = [p for p in api("cms_view_place_list")["items"] if p.get("place") == place]
        if not now or now[0].get("view") != view: api("cms_view_place_set", {"place": place, "view": view} | ({"revision": now[0]["revision"]} if now else {}))


broken or build()
active = "document.activeElement"
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome")
    for w in [int(x) for x in os.environ.get("SX_WIDTH", "1280,360").split(",") if x != "0"]:
        phone = w == 360
        c = b.new_context(**(dict(viewport=dict(width=360, height=760), is_mobile=True, has_touch=True) if phone else dict(viewport=dict(width=1280, height=800))), timezone_id="America/New_York"); g = c.new_page(); g.set_default_timeout(8000); errors = []
        if broken:
            def spoil(route):
                text = urllib.request.urlopen(route.request.url, timeout=20).read().decode("utf-8"); spoiled.append(broken[0] in text); route.fulfill(body=text.replace(*broken), content_type="text/javascript")
            g.route("**/uploads/**/*.js*", spoil); g.add_init_script("new MutationObserver(l => l.forEach(m => m.addedNodes.forEach(n => n.tagName === 'SCRIPT' && n.removeAttribute('integrity')))).observe(document, {childList: true, subtree: true})")
        g.on("pageerror", lambda e: errors.append(str(e)[:200]))
        go = lambda path="/": (g.goto(base + path), g.wait_for_load_state("networkidle"), [g.get_by_text("Принимаю").first.click() for _ in [0] if g.get_by_text("Принимаю").count() and g.get_by_text("Принимаю").first.is_visible()])
        shot = lambda name: out and (out.mkdir(parents=True, exist_ok=True), g.wait_for_timeout(250), g.screenshot(path=str(out / f"{name}-{w}.png")))
        go(); win = g.locator("#zayavka"); call = g.locator(".rb-call"); check(g.evaluate("document.documentElement.scrollWidth - innerWidth") <= 0, f"{w}: страница не шире экрана")
        # Окно: открыть, фокус, Tab по кругу, Esc, возврат
        check(not win.is_visible(), f"{w}: окно закрыто"); call.focus(); g.keyboard.press("Enter"); check(win.is_visible() and "#" not in g.url, f"{w}: окно открыто клавишей, адрес прежний", g.url); shot("window")
        check(g.evaluate(f"document.querySelector('#zayavka').contains({active})"), f"{w}: фокус в окне"); check(g.evaluate("getComputedStyle(document.documentElement).overflow") == "hidden", f"{w}: страница под окном неподвижна")
        check(not g.evaluate("[...document.querySelectorAll('#zayavka [name$=\"[source]\"]')].some(x => x.getClientRects().length)"), f"{w}: служебное поле не видно")
        check(g.evaluate("() => { const a = document.querySelector('#zayavka .sx-rules').getBoundingClientRect(), b = document.querySelector('#zayavka .field-rules label').getBoundingClientRect(); return b.left > a.right - 1 && Math.abs(b.top - a.top) < 12 }"), f"{w}: согласие рядом с галочкой")
        seen = []
        for _ in range(14): g.keyboard.press("Tab"); seen.append(g.evaluate(f"document.querySelector('#zayavka').contains({active})"))
        check(all(seen), f"{w}: Tab не выходит из окна", seen); g.keyboard.press("Shift+Tab"); check(g.evaluate(f"document.querySelector('#zayavka').contains({active})"), f"{w}: Shift+Tab тоже")
        g.keyboard.press("Escape"); check(not win.is_visible(), f"{w}: Esc закрыл"); check(g.evaluate(f"{active}.className") == "rb-call", f"{w}: фокус вернулся на кнопку", g.evaluate(f"{active}.outerHTML").__str__()[:120])
        (call.tap if phone else call.click)(); win.locator(".form-window__close").click(); check(not win.is_visible(), f"{w}: крестик"); call.click(); g.mouse.click(5, 300); check(not win.is_visible(), f"{w}: щелчок мимо")
        call.click(); g.mouse.move(*(lambda r: (r["x"] + 60, r["y"] + 60))(win.locator(".form-window__box").bounding_box())); g.mouse.down(); g.mouse.move(4, 300); g.mouse.up(); check(win.is_visible(), f"{w}: выделение текста окна не закрывает"); g.keyboard.press("Escape")
        # Заявка: тема кнопки и страница дошли до сервера
        go("/dostavka"); g.locator(".rb-topic").scroll_into_view_if_needed(); g.locator(".rb-topic").click(); field = win.locator('[name$="[source]"]'); said = field.input_value(); check("«Пластиковые окна»" in said and "/dostavka" in said, f"{w}: откуда открыто", said)
        win.locator('[name$="[phone]"]').click(); g.keyboard.type("9001234567"); win.locator(".sx-rules").check(); sent = []
        g.on("request", lambda r: r.method == "POST" and sent.append(r.post_data or "")); win.locator('[type="submit"]').click()
        try: g.wait_for_function("document.querySelector('#zayavka .sx-form2-sent').textContent.length > 0", timeout=9000); ok = True
        except Exception: ok = False
        last = api("form2_form_send_list", {"limit": 1}); body = json.dumps(last, ensure_ascii=False); check(ok, f"{w}: заявка принята", win.locator(".sx-form2-error").text_content()); check("Пластиковые окна" in json.dumps(api("form2_form_send_get", {"id": last["items"][0]["id"]}), ensure_ascii=False), f"{w}: менеджер видит, откуда заявка", body[:300])
        shot("sent"); g.keyboard.press("Escape")
        # Ссылка с другой страницы
        g.goto("about:blank"); go("/dostavka#zayavka"); check(win.is_visible() and "#" not in g.url, f"{w}: ссылка с #zayavka открывает окно", g.url); g.keyboard.press("Escape"); check(not win.is_visible(), f"{w}: и оно закрывается")
        # Меню
        go(); button = g.locator(".big-menu__button"); panel = g.locator(".big-menu__panel"); is_open = lambda: g.evaluate("document.querySelector('[data-big-menu]').open")
        check(not panel.is_visible(), f"{w}: меню закрыто"); button.focus(); g.keyboard.press("Enter"); check(is_open() and panel.is_visible(), f"{w}: Enter раскрыл"); g.wait_for_timeout(200); box = panel.bounding_box(); check(box["x"] >= 0 and box["x"] + box["width"] <= w and g.evaluate("document.documentElement.scrollWidth - innerWidth") <= 0, f"{w}: панель в экране", box); shot("menu")
        check(g.evaluate("[...document.querySelectorAll('.big-menu__image')].length > 2"), f"{w}: картинки разделов"); g.evaluate("document.querySelectorAll('.big-menu__image').forEach(i => i.loading = 'eager')"); g.wait_for_load_state("networkidle"); check(g.evaluate("[...document.querySelectorAll('.big-menu__image')].every(i => i.naturalWidth)"), f"{w}: картинки загружены")
        g.keyboard.press("Tab"); check(g.evaluate(f"document.querySelector('.big-menu__panel').contains({active})"), f"{w}: Tab ведёт в панель"); g.keyboard.press("Escape"); check(not is_open() and g.evaluate(f"{active}.tagName") == "SUMMARY", f"{w}: Esc закрыл и вернул фокус")
        g.keyboard.press("ArrowDown"); check(is_open() and g.evaluate(f"{active}.className") == "big-menu__title", f"{w}: стрелка вниз — к первому разделу")
        for _ in range(40):
            if not g.evaluate(f"document.querySelector('[data-big-menu]').contains({active})"): break
            g.keyboard.press("Tab")
        check(not is_open(), f"{w}: фокус ушёл — меню закрылось"); g.evaluate("scrollTo(0, 0)")
        if phone: button.tap(); g.wait_for_timeout(500); check(is_open(), f"{w}: палец раскрыл, и меню не закрылось само"); button.tap(); g.wait_for_timeout(300); check(not is_open(), f"{w}: второе нажатие закрыло")
        else:
            button.hover(); g.wait_for_timeout(350); check(is_open(), "мышь навела — раскрылось"); button.click(); check(is_open(), "нажатие сразу после наведения не закрывает"); g.locator(".big-menu__title").nth(1).hover(); g.wait_for_timeout(500); check(is_open(), "мышь в панели — открыто"); g.mouse.move(640, 795); g.wait_for_timeout(600); check(not is_open(), "мышь ушла — закрылось")
            g.mouse.move(640, 790); g.evaluate("document.querySelector('.rb-head').style.justifyContent = 'flex-end'; document.querySelector('.big-menu').style.order = 9"); button.click(); g.wait_for_timeout(600); box = panel.bounding_box(); check(box["x"] >= 0 and box["x"] + box["width"] <= 1280, "кнопка справа — панель всё равно в экране", box)
        if not is_open(): button.click()
        g.wait_for_timeout(600); g.mouse.click(w - 6, 755 if phone else 795); check(not is_open(), f"{w}: щелчок мимо закрыл"); button.click(); g.wait_for_timeout(200); g.locator(".big-menu__title").first.click(); g.wait_for_load_state(); check("/catalog/" in g.url, f"{w}: раздел открыт", g.url)
        check("Сейчас" in (g.locator(".open-now__state").text_content() or ""), f"{w}: состояние показано"); check(not errors, f"{w}: ошибок скрипта нет", errors[:3]); c.close()
        if not phone and not broken: # широкий экран, но палец: планшет
            c = b.new_context(viewport=dict(width=1024, height=768), has_touch=True); g = c.new_page(); g.goto(base + "/"); g.wait_for_load_state("networkidle"); button = g.locator(".big-menu__button"); button.tap(); g.wait_for_timeout(700); check(g.evaluate("document.querySelector('[data-big-menu]').open"), "планшет: нажатие раскрыло, и меню не закрылось само"); button.tap(); g.wait_for_timeout(500); check(not g.evaluate("document.querySelector('[data-big-menu]').open"), "планшет: второе нажатие закрыло"); c.close()
        # Без скрипта: всё содержимое доступно
        c = b.new_context(viewport=dict(width=w, height=800), java_script_enabled=False); g = c.new_page(); g.goto(base + "/"); g.locator(".rb-call").click(); check(g.locator("#zayavka").is_visible() and g.locator(".form-window__phone").is_visible(), f"{w}: без скрипта окно открывает ссылка"); g.locator(".form-window__close").click(); check(not g.locator("#zayavka").is_visible(), f"{w}: и закрывает")
        g.locator(".big-menu__button").click(); check(g.locator(".big-menu__title").first.is_visible(), f"{w}: меню без скрипта"); check(g.locator(".open-now__hours").is_visible() and not g.locator(".open-now__state").is_visible(), f"{w}: без скрипта — часы работы"); c.close()
    # «Открыто сейчас» по таблице: время сайта, а посетитель в другом поясе
    script = (examples / "open-now/script.js").read_text(encoding="utf-8").replace(*(broken or ["", ""])); week = [("Пн–Пт", "09:00", "18:30"), ("Сб", "10:00", "02:00")]
    lunch = [("Пн, Вт, Чт", "09:00", "13:00"), ("Пн, Вт, Чт", "14:00", "18:00")]; always = [("Пн–Вс", "00:00", "00:00")]; late = [("Пн–Вс", "00:00", "23:59")]
    for zone, rows, moment, want in [] if broken and os.environ.get("SX_WIDTH") != "0" else [("Europe/Moscow", week, "2027-01-04T09:00Z", "Сейчас открыто, до 18:30"), ("Europe/Moscow", week, "2027-01-04T05:59Z", "Сейчас закрыто, откроемся в 9:00"), ("Europe/Moscow", week, "2027-01-04T06:00Z", "Сейчас открыто, до 18:30"),
            ("Europe/Moscow", week, "2027-01-04T15:30Z", "Сейчас закрыто, откроемся завтра в 9:00"), ("Europe/Moscow", week, "2027-01-08T16:00Z", "Сейчас закрыто, откроемся завтра в 10:00"), ("Europe/Moscow", week, "2027-01-09T20:30Z", "Сейчас открыто, до 2:00"),
            ("Europe/Moscow", week, "2027-01-09T22:00Z", "Сейчас открыто, до 2:00"), ("Europe/Moscow", week, "2027-01-10T00:00Z", "Сейчас закрыто, откроемся завтра в 9:00"), ("Asia/Vladivostok", week, "2027-01-03T23:30Z", "Сейчас открыто, до 18:30"), ("Asia/Vladivostok", week, "2027-01-04T09:00Z", "Сейчас закрыто, откроемся завтра в 9:00"),
            ("Europe/Moscow", lunch, "2027-01-04T10:30Z", "Сейчас закрыто, откроемся в 14:00"), ("Europe/Moscow", lunch, "2027-01-05T17:00Z", "Сейчас закрыто, откроемся в четверг в 9:00"), ("Europe/Moscow", lunch, "2027-01-07T16:00Z", "Сейчас закрыто, откроемся в понедельник в 9:00"),
            ("Europe/Moscow", [("Ср", "09:00", "10:00")], "2027-01-06T08:00Z", "Сейчас закрыто, откроемся в среду в 9:00"), ("Europe/Moscow", always, "2027-01-04T09:00Z", "Сейчас открыто"), ("Europe/Moscow", late, "2027-01-10T20:58Z", "Сейчас открыто"),
            ("Europe/Moscow", [("Пн–Пт", "09:00", "18:00"), ("Сб", "", "")], "2027-01-09T09:00Z", ""), ("Europe/Moscow", [("Пн–Пт", "", "")], "2027-01-04T09:00Z", ""), ("Europe/Moscow", [("Mon", "09:00", "18:00")], "2027-01-04T09:00Z", ""), ("Нет/Такого", week, "2027-01-04T09:00Z", "")]:
        c = b.new_context(timezone_id="America/New_York"); g = c.new_page(); g.clock.install(time=datetime.datetime.fromisoformat(moment.replace("Z", "+00:00")))
        g.set_content(f'<div data-open-now data-zone="{zone}"><span class="open-now__state" hidden></span><ul>' + "".join(f'<li data-days="{d}" data-from="{f}" data-to="{t}"></li>' for d, f, t in rows) + "</ul></div>"); g.evaluate("text => { (new Function(text))(); (new Function(text))() }", script); s = g.locator(".open-now__state")
        check(s.text_content() == want and s.evaluate("e => e.hidden") == (want == ""), f"{zone} {moment}", [s.text_content(), want])
        if moment == "2027-01-04T05:59Z": g.clock.run_for(65000); check(s.text_content() == "Сейчас открыто, до 18:30", "минута прошла — надпись сменилась", s.text_content())
        c.close()
    b.close()
if broken and os.environ.get("SX_WIDTH") != "0" and not any(spoiled): sys.exit("ПОЛОМКА НЕ ДОШЛА ДО СТРАНИЦЫ")
print(f"сверок {total}, сбоев {bad}"); sys.exit(bool(bad))
