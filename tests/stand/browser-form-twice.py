"""Повторная отправка, пока ответа ещё нет: форма блока на странице из example-form.php, в настоящем Chrome на медленной сети.

  python tests/stand/browser-form-twice.py 8164 sxfm            форма блока и намеренные поломки её скрипта
  python tests/stand/browser-form-twice.py 8164 sxfm old        окно заявки, прежний вид with-messages: только посмотреть, как ведёт себя оно

Каждый способ отправить дважды обязан дать один запрос, одну заявку и один верный текст, а следующая отправка с той же страницы — работать.
"""
import os, pathlib, subprocess, sys
from playwright.sync_api import sync_playwright

port, stand = sys.argv[1], sys.argv[2]
old = len(sys.argv) > 3 and sys.argv[3] == "old"
url = f"http://romashka.localhost:{port}/dve-formy"
SLOW = 1200
# Скрипт, который ломают: рабочая копия модуля форм, как у up.sh (SX_FORM).
SCRIPT = pathlib.Path(os.environ.get("SX_FORM") or pathlib.Path(__file__).parents[3] / "cms-module-form2-site-forms") / "src/assets/block/form-block.js"
FORM = "#sx-callback form" if old else "form.sx-form2-block"
SENT, FAILED = (".sx-success-message", ".sx-error-message") if old else (".sx-form2-sent", ".sx-form2-error")

# Поломка скрипта => способы, на которых она обязана быть замечена.
BREAKS = {
    "повтор не останавливается": ("if (busy) {", "if (false) {", ["click", "enter"]),
    "занятость не снимается после успеха": ("submit.on('success', function (e, response) {\n            busy = false;", "submit.on('success', function (e, response) {", ["click"]),
    "занятость не снимается после ошибки": ("submit.on('error', function (e, response) {\n            busy = false;", "submit.on('error', function (e, response) {", ["field", "offline"]),
}


def sql(query):
    out = subprocess.run(["docker", "exec", f"{stand}-db", "mysql", "-uskeeks", "-pskeeks", "skeeks_local", "-N", "-B", "-e", query], capture_output=True, check=True)
    return out.stdout.decode().split()


def last():
    return int(sql("select coalesce(max(id),0) from form2_form_send")[0])


def run(browser, way, change=None):
    """Что вышло не так; пусто — всё верно."""
    # Пределы защиты форм здесь ни при чём: прежние заявки отодвигаются в прошлое.
    sql("update form2_form_send set created_at=created_at-200000 where created_at>unix_timestamp()-100000")
    context = browser.new_context(viewport={"width": 1280, "height": 900})
    page = context.new_page()
    if change:
        text = SCRIPT.read_text(encoding="utf-8")
        if text.count(change[0]) != 1:
            sys.exit("НЕТ МЕСТА: " + change[0])
        page.route("**/form-block.js*", lambda route: route.fulfill(body=text.replace(*change), content_type="text/javascript; charset=utf-8"))
    asked, errors = [], []
    page.on("request", lambda r: asked.append(r.url) if r.url.endswith("/backend/submit") else None)
    page.on("pageerror", lambda e: errors.append(str(e)))
    page.goto(url)
    page.wait_for_timeout(300)
    form = page.locator(FORM).first
    button = form.locator("button[type=submit]").last
    name = form.locator("[name='RelatedPropertiesModel[name]']")
    # Все тексты, которые посетитель успел бы увидеть.
    page.evaluate("""([form, sent, failed]) => { const f = document.querySelector(form); window.seen = []; const was = {};
        new MutationObserver(() => [sent, failed].forEach(s => { const e = f.querySelector(s), t = e.offsetParent ? e.innerText.trim() : ''; if (t !== (was[s] || '')) { was[s] = t; t && seen.push(t); } }))
            .observe(f, {subtree: true, childList: true, characterData: true, attributes: true}); }""", [FORM, SENT, FAILED])
    if old:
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

    def answer(good=True):
        page.wait_for_function("g => seen.some(t => /Успешно/.test(t)) === g && seen.length > 0", arg=good, timeout=15000)

    problems = []

    def expect(what, requests, sends, texts):
        page.wait_for_timeout(2 * SLOW + 700)  # всё, что могло уйти следом, уже ушло бы и вернулось
        got = [len(asked), last() - start, seen()]
        if got != [requests, sends, texts]:
            problems.append(f"{what}: запросов {got[0]}, заявок {got[1]}, тексты {got[2]}")
        asked.clear()

    start = last()
    good = ["Успешно отправлена"]
    try:
        if way == "early":  # метки ещё нет: защита сама держит первую отправку
            slow(SLOW)
            fill("Рано")
            button.click()
            page.evaluate("f => { const b = [...document.querySelector(f).querySelectorAll('button[type=submit]')].pop(); b.click(); b.click(); }", FORM)
        else:
            fill("Первый")
            ready()
            if way == "field":
                name.fill("")
            if way == "offline":
                page.route("**/backend/submit", lambda route: route.abort())
            slow(0 if way in ("offline", "fast") else SLOW)
            if way in ("click", "fast"):
                page.evaluate("f => { const b = [...document.querySelector(f).querySelectorAll('button[type=submit]')].pop(); b.click(); b.click(); }", FORM)
            elif way == "enter":
                name.focus()
                page.keyboard.press("Enter")
                page.keyboard.press("Enter")
                page.wait_for_timeout(600)  # и ещё раз, когда ответа всё нет
                page.keyboard.press("Enter")
            else:
                button.click()
        if way in ("field", "offline"):
            # Сразу после отказа, не дожидаясь: исправленное уходит с первого раза.
            page.wait_for_function("seen.length > 0", timeout=15000)
            first = seen()
            text = "Проверьте правильность" if way == "field" else "Проверьте связь"
            if len(first) != 1 or text not in first[0] or last() != start:
                problems.append(f"отказ: {first}")
            page.unroute("**/backend/submit")
            name.fill("Первый")
            form.evaluate("f => f.requestSubmit()")
            answer()
            expect("после отказа", 2, 1, good)
        else:
            answer()
            expect("дважды", 1, 1, good)
        # Следующая заявка с той же страницы, снова двойным нажатием.
        start = last()
        fill("Второй")
        ready()
        page.evaluate("f => { const b = [...document.querySelector(f).querySelectorAll('button[type=submit]')].pop(); b.click(); b.click(); }", FORM)
        answer()
        expect("следующая", 1, 1, good)
    except Exception as error:
        problems.append(str(error).splitlines()[0] + f"; запросов {len(asked)}, заявок {last() - start}, тексты {seen()}")
    if errors:
        problems.append("скрипт: " + errors[0])
    context.close()

    return problems


bad = 0
with sync_playwright() as p:
    browser = p.chromium.launch(channel="chrome")
    for way, about in {"click": "двойное нажатие", "fast": "двойное нажатие на быстрой сети", "enter": "двойной Enter и ещё один", "early": "до готовности метки", "field": "после ошибки поля", "offline": "после сбоя связи"}.items():
        problems = run(browser, way)
        bad += bool(problems)
        print(("FAIL  " if problems else "ok    ") + about + "".join("\n      " + line for line in problems), flush=True)
    for name, (was, now, ways) in ({} if old else BREAKS).items():
        for way in ways:
            problems = run(browser, way, (was, now))
            bad += not problems
            print(("ЗАМЕЧЕНО  " if problems else "ПРОПУЩЕНО  ") + f"{name} ({way})" + (f": {problems[0][:150]}" if problems else ""), flush=True)
    browser.close()
print("\nне прошло", bad)
sys.exit(1 if bad else 0)
