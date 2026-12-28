"""Повторная отправка, пока ответа ещё нет: все виды форм конструктора на страницах из example-form.php, в настоящем Chrome на медленной сети.

  python tests/stand/browser-form-twice.py 8164 sxfm            форма блока, окно заявки (with-messages) и прежняя вставка (default), затем намеренные поломки
  python tests/stand/browser-form-twice.py 8164 sxfm window     только названный вид: block, window, insert; поломки — break

Каждый способ отправить дважды обязан дать один запрос, одну заявку, одно событие цели и один верный текст, а следующая отправка с той же страницы — работать.
После любого отказа форма отправляется снова.
"""
import os, pathlib, subprocess, sys
from playwright.sync_api import sync_playwright

port, stand = sys.argv[1], sys.argv[2]
only = sys.argv[3:] or ["block", "window", "insert", "break"]
SLOW = 1200
# Скрипт, который ломают: рабочая копия модуля форм, как у up.sh (SX_FORM).
SCRIPT = pathlib.Path(os.environ.get("SX_FORM") or pathlib.Path(__file__).parents[3] / "cms-module-form2-site-forms") / "src/assets/protection/form2-protection.js"
OK, WRONG, CUT = "Успешно отправлена", "Проверьте правильность", "Ошибка выполнения ajax запроса"
# Вид => страница, форма, где тексты (у default — всплывающие сообщения), текст сбоя связи, обязательное поле.
VIEWS = {
    "block": ("/dve-formy", "form.sx-form2-block", [".sx-form2-sent", ".sx-form2-error"], "Проверьте связь", "[name='RelatedPropertiesModel[name]']"),
    "window": ("/dve-formy", "#sx-callback form", [".sx-success-message", ".sx-error-message"], CUT, "[type=tel]"),
    "insert": ("/vstavka", "main form[data-form_code=partner]", None, CUT, "[name='RelatedPropertiesModel[name]']"),
}
WAYS = {"click": "двойное нажатие", "fast": "двойное нажатие на быстрой сети", "enter": "двойной Enter и ещё один", "early": "до готовности метки", "field": "после ошибки поля",
    "offline": "после сбоя связи", "http500": "после ошибки сервера 500", "cancelled": "отправку отменил скрипт проекта"}
# Поломка скрипта => вид и способы, на которых она обязана быть замечена.
BREAKS = {
    "повтор не останавливается": ("if (sending) {", "if (false) {", [("block", "click"), ("window", "click"), ("window", "enter"), ("insert", "click")]),
    "занятость не снимается после ответа": ("query.on('done fail'", "query.on('fail'", [("block", "click"), ("window", "field")]),
    "занятость не снимается после отказа": ("query.on('done fail'", "query.on('done'", [("block", "offline"), ("window", "http500")]),
    "занятость — по событию, а не по запросу": ("if (sending) {", "if (sending++) {", [("window", "cancelled")]),
}
TWICE = "f => { const b = [...document.querySelector(f).querySelectorAll('button[type=submit]')].pop(); b.click(); b.click(); }"


def sql(query):
    out = subprocess.run(["docker", "exec", f"{stand}-db", "mysql", "-uskeeks", "-pskeeks", "skeeks_local", "-N", "-B", "-e", query], capture_output=True, check=True)
    return out.stdout.decode().split()


def run(browser, view, way, change=None):
    """Что вышло не так; пусто — всё верно."""
    path, FORM, places, cut, required = VIEWS[view]
    # Пределы защиты форм здесь ни при чём: прежние заявки отодвигаются в прошлое.
    sql("update form2_form_send set created_at=created_at-200000 where created_at>unix_timestamp()-100000")
    context = browser.new_context(viewport={"width": 1280, "height": 900})
    page = context.new_page()
    if change:
        text = SCRIPT.read_text(encoding="utf-8")
        if text.count(change[0]) != 1:
            sys.exit("НЕТ МЕСТА: " + change[0])
        page.route("**/form2-protection.js*", lambda route: route.fulfill(body=text.replace(*change), content_type="text/javascript; charset=utf-8"))
    asked, ended, errors = [], [], []
    submit = lambda r: r.url.endswith("/backend/submit")
    page.on("request", lambda r: submit(r) and asked.append(r.url))
    page.on("requestfinished", lambda r: submit(r) and ended.append(r.url))
    page.on("requestfailed", lambda r: submit(r) and ended.append(r.url))
    page.on("pageerror", lambda e: errors.append(str(e)))
    page.goto(f"http://romashka.localhost:{port}{path}")
    page.wait_for_timeout(300)
    form = page.locator(FORM).first
    button = form.locator("button[type=submit]").last
    name = form.locator("[name='RelatedPropertiesModel[name]']")
    # Все тексты, которые посетитель успел бы увидеть, и события для целей.
    page.evaluate("""([form, places]) => { const f = document.querySelector(form); window.seen = []; window.goals = {form2Conversion: 0, ajaxFormSuccessSubmited: 0}; const was = {};
        Object.keys(goals).forEach(n => sx.EventManager.on(n, () => goals[n]++));
        if (!places) { ['success', 'error'].forEach(n => { sx.notify[n] = t => seen.push(String(t).trim()); }); return; }
        new MutationObserver(() => places.forEach(s => { const e = f.querySelector(s), t = e.offsetParent ? e.innerText.trim() : ''; if (t !== (was[s] || '')) { was[s] = t; t && seen.push(t); } }))
            .observe(f, {subtree: true, childList: true, characterData: true, attributes: true}); }""", [FORM, places])
    if view == "window":
        page.evaluate("$('#sx-callback').modal('show')")
        page.wait_for_timeout(600)
    network = context.new_cdp_session(page)
    slow = lambda ms: network.send("Network.emulateNetworkConditions", {"offline": False, "latency": ms, "downloadThroughput": -1, "uploadThroughput": -1})
    ready = lambda: page.wait_for_function("f => document.querySelector(f).querySelector('[name=form2_protect]').value !== ''", arg=FORM)
    seen = lambda: page.evaluate("seen.splice(0)")

    def fill(who):
        name.fill(who)
        form.locator("[type=tel]").fill("+7 900 555-11-22")
        form.locator(".sx-rules").check()

    def answer(times):
        for _ in range(150):
            if len(ended) >= times:
                return
            page.wait_for_timeout(100)
        raise Exception(f"ответа нет: запросов {len(asked)}, ответов {len(ended)}")

    problems = []

    def expect(what, requests, sends, texts):
        page.wait_for_timeout(2 * SLOW + 700)  # всё, что могло уйти следом, уже ушло бы и вернулось
        got = [len(asked), int(sql(f"select count(*) from form2_form_send where id>{start[0]}")[0]), page.evaluate("Object.values(goals)"), seen()]
        if got != [requests, sends, [sends, sends], texts]:
            problems.append(f"{what}: запросов {got[0]}, заявок {got[1]}, событий {got[2]}, тексты {got[3]}")
        asked.clear(), ended.clear()
        page.evaluate("Object.keys(goals).forEach(n => { goals[n] = 0; })")
        start[0] = last()

    last = lambda: int(sql("select coalesce(max(id),0) from form2_form_send")[0])
    start = [last()]
    try:
        if way == "early":  # метки ещё нет: защита сама держит первую отправку
            slow(SLOW)
            fill("Рано")
            button.click()
            page.evaluate(TWICE, FORM)
        else:
            fill("Первый")
            ready()
            if way == "field":
                form.locator(required).fill("")
            if way == "offline":
                page.route("**/backend/submit", lambda route: route.abort())
            if way == "http500":
                page.route("**/backend/submit", lambda route: route.fulfill(status=500, body="<h1>Internal Server Error</h1>", content_type="text/html"))
            if way == "cancelled":  # обработчик проекта, который стоит раньше штатного, останавливает первую отправку
                page.evaluate("f => { const form = document.querySelector(f); let once = false; $(form).on('submit', e => { if (!once) { once = true; e.stopImmediatePropagation(); return false; } }); const all = $._data(form, 'events').submit; all.unshift(all.pop()); }", FORM)
                button.click()
                page.wait_for_timeout(300)
                if asked:
                    problems.append("отмена не сработала")
            slow(0 if way in ("offline", "http500", "fast") else SLOW)
            if way in ("click", "fast", "cancelled"):
                page.evaluate(TWICE, FORM)
            elif way == "enter":
                name.focus()
                page.keyboard.press("Enter")
                page.keyboard.press("Enter")
                page.wait_for_timeout(600)  # и ещё раз, когда ответа всё нет
                page.keyboard.press("Enter")
            else:
                button.click()
        if way in ("field", "offline", "http500"):
            # Сразу после отказа, не дожидаясь: исправленное уходит с первого раза.
            page.wait_for_function("seen.length > 0", timeout=15000)
            first = seen()
            if len(first) != 1 or (WRONG if way == "field" else cut) not in first[0] or last() != start[0]:
                problems.append(f"отказ: {first}")
            page.unroute("**/backend/submit")
            fill("Первый")
            page.evaluate(TWICE, FORM)
            answer(2)
            expect("после отказа", 2, 1, [OK])
        else:
            answer(1)
            expect("дважды", 1, 1, [OK])
        # Следующая заявка с той же страницы, снова двойным нажатием. Окно держит прежний текст, поэтому нового в нём не появляется.
        fill("Второй")
        ready()
        page.evaluate(TWICE, FORM)
        answer(1)
        expect("следующая", 1, 1, [] if view == "window" else [OK])
    except Exception as error:
        problems.append(str(error).splitlines()[0] + f"; запросов {len(asked)}, тексты {seen()}")
    if errors:
        problems.append("скрипт: " + errors[0])
    context.close()

    return problems


bad = 0
with sync_playwright() as p:
    browser = p.chromium.launch(channel="chrome")
    for view in [one for one in VIEWS if one in only]:
        for way, about in WAYS.items():
            problems = run(browser, view, way)
            bad += bool(problems)
            print(("FAIL  " if problems else "ok    ") + f"{view}: {about}" + "".join("\n      " + line for line in problems), flush=True)
    for name, (was, now, places) in (BREAKS if "break" in only else {}).items():
        for view, way in places:
            problems = run(browser, view, way, (was, now))
            bad += not problems
            print(("ЗАМЕЧЕНО  " if problems else "ПРОПУЩЕНО  ") + f"{name} ({view}, {way})" + (f": {problems[0][:150]}" if problems else ""), flush=True)
    browser.close()
print("\nне прошло", bad)
sys.exit(1 if bad else 0)
