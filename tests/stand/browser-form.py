"""Формы в настоящем браузере на сайте из example-form.php. В общий набор не входит: нужны Chrome и playwright на этом компьютере.

  python tests/stand/browser-form.py 8164 sxfm "<ссылка просмотра черновика>" [папка для снимков]

Заявки уходят только в базу стенда. Каждая проверка смотрит, что появилось в «Сообщениях формы», а не только на страницу.
"""
import pathlib, random, re, struct, subprocess, sys, zlib
from playwright.sync_api import sync_playwright

port, stand, preview = sys.argv[1], sys.argv[2], sys.argv[3]
shots = pathlib.Path(sys.argv[4]) if len(sys.argv) > 4 else None
base = f"http://romashka.localhost:{port}"
bad = 0


def png(size=64):
    rows = b"".join(b"\0" + random.Random(1).randbytes(size * 3) for _ in range(size))
    part = lambda kind, data: struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data))
    return b"\x89PNG\r\n\x1a\n" + part(b"IHDR", struct.pack(">IIBBBBB", size, size, 8, 2, 0, 0, 0)) + part(b"IDAT", zlib.compress(rows, 0)) + part(b"IEND", b"")


PNG = png()


def sql(query):
    out = subprocess.run(["docker", "exec", f"{stand}-db", "mysql", "-uskeeks", "-pskeeks", "skeeks_local", "--default-character-set=utf8mb4", "-N", "-B", "-e", query], capture_output=True)
    if out.returncode:
        raise RuntimeError(out.stderr.decode())
    return [line.split("\t") for line in out.stdout.decode("utf-8").splitlines()]


def last():
    return int(sql("select coalesce(max(id),0) from form2_form_send")[0][0])


def sends(after):
    """Заявки после этой: форма, состояние проверки, значения полей."""
    result = []
    for id_, code, status in sql(f"select s.id, f.code, s.check_status from form2_form_send s join form2_form f on f.id=s.form_id where s.id>{after} order by s.id"):
        # «Нет» и пустое в таблицу значений не пишутся, а карточка заявки показывает снимок.
        values = dict(re.findall(r's:\d+:"(\w+)";(?:s:\d+:"|i:|b:)([^";]*)', sql(f"select data_values from form2_form_send where id={id_}")[0][0]))
        rows = sql(f"select p.code, coalesce(v.value,'') from form2_form_send_property v join form2_form_property p on p.id=v.property_id where v.element_id={id_}")
        result.append((code, status, values | {r[0]: r[1] if len(r) > 1 else "" for r in rows}))
    return result


def check(name, ok, about=""):
    global bad
    bad += 0 if ok else 1
    print(("ok    " if ok else "FAIL  ") + name + ("" if ok else f" — {about}"), flush=True)


def limits():
    # Пределы защиты форм (3 заявки в час с адреса) испытанию мешают: прежние заявки стенда отодвигаются в прошлое.
    sql("update form2_form_send set created_at=created_at-200000 where created_at>unix_timestamp()-100000")


def fill(form, name, phone, keyboard=False):
    form.locator("[name='RelatedPropertiesModel[name]']").fill(name)
    form.locator("[name='RelatedPropertiesModel[phone]']").fill(phone)
    if form.locator(".sx-rules").count():
        form.locator(".sx-rules").check()


with sync_playwright() as p:
    browser = p.chromium.launch(channel="chrome")

    def open_(path, width=1280, height=900, **more):
        page = browser.new_context(viewport={"width": width, "height": height}, **more).new_page()
        page.errors = []
        page.answers = []
        page.on("response", lambda r: page.answers.append(re.sub(r'.*"success"', '"success"', r.text())[:400]) if r.url.endswith("/backend/submit") else None)
        page.on("pageerror", lambda e: page.errors.append(str(e)))
        page.goto(path if path.startswith("http") else base + path, wait_until="load")
        page.wait_for_timeout(300)
        return page

    def sent(form):
        try:
            form.locator(".sx-form2-sent:not(:empty)").wait_for(timeout=20000)
        except Exception:
            print("FAIL  не отправлено: " + form.locator(".sx-form2-error").inner_text() + " " + form.evaluate("f => [...f.querySelectorAll('.help-block')].map(e => e.textContent).join('/')"), form.page.answers[-1:], flush=True)
            sys.exit(1)

    # 1. Блок: ошибка, отправка, вторая отправка с той же страницы, все поля
    limits()
    page = open_("/partneram")
    page.evaluate("window.goals=[]; sx.EventManager.on('form2Conversion', (e, d) => goals.push(d.form_code))")
    form = page.locator("form.sx-form2-block")
    button = form.locator("button[type=submit]")
    check("кнопка включена скриптом, подпись — из блока", button.is_enabled() and button.inner_text().strip() == "Стать партнёром")
    start = last()
    form.locator(".sx-rules").check()
    button.click()
    form.locator(".sx-form2-error:not(:empty)").wait_for(timeout=20000)
    wrong = form.locator("[aria-invalid=true]").count()
    focus = page.evaluate("document.activeElement.name")
    check("пустые обязательные поля: ошибка в форме, фокус на первом поле", wrong >= 2 and focus == "RelatedPropertiesModel[name]" and last() == start, f"{wrong} {focus}")
    check("сообщение читает программа экранного доступа", form.locator("[role=alert]").inner_text() != "" and form.locator(".sx-form2-sent[role=status]").count() == 1, [form.locator("[role=alert]").all_inner_texts(), form.locator(".sx-form2-sent[role=status]").count()])
    check("всплывающих сообщений нет", page.locator(".ui-pnotify, .noty_bar, .jGrowl-notification").count() == 0)
    page.wait_for_timeout(700)
    fill(form, "Анна", "9001112233")
    form.locator("input[type=checkbox][name='RelatedPropertiesModel[team]']").check()
    form.locator("input[type=radio][value='1']").check()
    form.locator("textarea").fill("О себе")
    # список: как посетитель, через выпадающий список
    form.locator(".select2-selection").first.click()
    page.locator(".select2-results__option", has_text="Казань").click()
    file = form.locator("input[type=file].sx-ajax-upload").first
    ready = "document.querySelector(\"form.sx-form2-block [name='RelatedPropertiesModel[file]']\").value"
    file.set_input_files({"name": "plan.txt", "mimeType": "text/plain", "buffer": b"plan"})
    page.wait_for_function(ready + " !== ''", timeout=20000)
    button.click()
    form.locator(".sx-form2-error:not(:empty)").wait_for(timeout=20000)
    text = form.locator(".sx-form2-error").inner_text()
    check("неподходящий файл: причина названа, пути на сервере нет", "plan.txt" in text and "/" not in text and last() == start, text)
    page.wait_for_timeout(700)
    file.set_input_files({"name": "plan.png", "mimeType": "image/png", "buffer": PNG})
    page.wait_for_function(ready + ".includes('.png')", timeout=20000)
    check("маска телефона", form.locator("[type=tel]").input_value().startswith("+7"), form.locator("[type=tel]").input_value())
    button.click()
    sent(form)
    got = sends(start)
    v = got[0][2] if got else {}
    check("первая заявка дошла со всеми полями", len(got) == 1 and got[0][:2] == ("partner", "accepted") and v.get("name") == "Анна" and v.get("team") == "1" and v.get("vat") == "1" and v.get("phone") == "+7 900 111-22-33" and v.get("city") and v.get("file"), got)
    clean = page.evaluate("""() => { const f = document.querySelector('form.sx-form2-block'), v = n => f.elements['RelatedPropertiesModel[' + n + ']'];
        return [v('name').value, v('phone').value, v('about').value, v('city').value, v('file').value, f.querySelector('[type=checkbox][name*=team]').checked, f.querySelector('[type=checkbox][name*=team]').value,
            f.querySelectorAll('[type=radio]:checked').length, [...f.querySelectorAll('[type=radio]')].map(r => r.value).join(), f.querySelector('.sx-rules').checked, f.querySelectorAll('.sx-files .sx-file').length,
            f.querySelector('.select2-selection__rendered').textContent.replace(/\\s/g, ''), f.querySelectorAll('[aria-invalid=true], .has-error').length] }""")
    check("после отправки форма как новая, значения флажков целы", clean[:6] == ["", "", "", "", "", False] and clean[6] == "1" and clean[7] == 0 and clean[8] in ("1,0", "0,1") and clean[9:] == [False, 0, "", 0], clean)
    page.wait_for_timeout(700)
    fill(form, "Борис", "9001112244")
    form.locator("input[type=checkbox][name='RelatedPropertiesModel[team]']").check()
    form.locator("input[type=radio][value='0']").check()
    button.click()
    page.wait_for_function("n => document.querySelector('form.sx-form2-block .sx-form2-sent').textContent !== '' && document.querySelector(\"form.sx-form2-block [name='RelatedPropertiesModel[name]']\").value === ''", timeout=20000)
    page.wait_for_timeout(300)
    got = sends(start)
    v = got[1][2] if len(got) > 1 else {}
    check("вторая заявка с той же страницы — своя и целая", len(got) == 2 and got[1][1] == "accepted" and v.get("name") == "Борис" and v.get("team") == "1" and v.get("vat") == "0" and not v.get("file") and not v.get("city"), got)
    check("цель сработала на каждую заявку", page.evaluate("goals") == ["partner", "partner"], page.evaluate("goals"))
    check("ошибок скриптов нет", not page.errors, page.errors)
    if shots:
        page.evaluate("scrollTo(0,0)")
        page.screenshot(path=str(shots / "forma-1280.png"), full_page=True)

    # 2. Окно заявки на той же странице
    limits()
    start = last()
    check("заголовок окна — из настройки темы", page.locator("#sx-callback .modal-title, #sx-callback .modal-header").first.inner_text().replace("×", "").strip() == "Перезвоним за 10 минут", page.locator("#sx-callback .modal-header").inner_text())
    page.evaluate("$('#sx-callback').modal('show')")
    modal = page.locator("#sx-callback form")
    modal.locator("[type=tel]").wait_for()
    page.wait_for_timeout(500)
    fill(modal, "Вера", "9001112255")
    form.locator("[name='RelatedPropertiesModel[name]']").evaluate("e => e.value = 'НЕ ТРОГАТЬ'")
    modal.locator("[type=submit]").click()
    modal.locator(".sx-success-message").wait_for(state="visible", timeout=20000)
    got = sends(start)
    check("окно заявки отправляет своё", len(got) == 1 and got[0][0] == "callback" and got[0][2].get("name") == "Вера", got)
    check("очищается только своя форма", form.locator("[name='RelatedPropertiesModel[name]']").input_value() == "НЕ ТРОГАТЬ" and modal.locator("[name='RelatedPropertiesModel[name]']").input_value() == "")
    if shots:
        page.screenshot(path=str(shots / "okno-1280.png"))

    # 3. Две одинаковые формы, прежняя вставка и окно
    limits()
    start = last()
    page = open_("/dve-formy")
    ids = page.evaluate("[...document.querySelectorAll('form.sx-form2-block [id], form.sx-form2-block')].map(e => e.id)")
    check("в двух блоках ни одного одинакового id", len(ids) > 10 and len(ids) == len(set(ids)), [i for i in ids if ids.count(i) > 1])
    labels = page.evaluate("[...document.querySelectorAll('form.sx-form2-block label[for]')].filter(l => { const t = document.getElementById(l.htmlFor); return t && t.closest('form') !== l.closest('form') }).length")
    check("подписи ведут в свою форму", labels == 0, labels)
    blocks = page.locator("form.sx-form2-block")
    fill(blocks.nth(0), "НЕ МЕНЯТЬ", "9000000000")
    fill(blocks.nth(1), "Глеб", "9001112266")
    blocks.nth(1).locator("[type=submit]").click()
    sent(blocks.nth(1))
    got = sends(start)
    check("вторая из двух отправляет и очищает только себя", len(got) == 1 and got[0][2].get("name") == "Глеб" and blocks.nth(0).locator("[name='RelatedPropertiesModel[name]']").input_value() == "НЕ МЕНЯТЬ" and blocks.nth(0).locator(".sx-form2-sent").inner_text() == "", got)
    old = page.locator("main.fm form:not(.sx-form2-block)")
    fill(old, "Дина", "9001112277")
    old.locator("[type=checkbox][name*=team]").check()
    old.locator("[type=radio][value='1']").check()
    old.locator("[type=submit]").click()
    page.wait_for_function("document.querySelector(\"main.fm form:not(.sx-form2-block) [name='RelatedPropertiesModel[name]']\").value === ''", timeout=20000)
    page.wait_for_timeout(900)
    boxes = old.evaluate("f => [...f.querySelectorAll('[type=checkbox][name],[type=radio]')].map(e => e.value + e.checked).join()")
    check("прежняя вставка: отметки сняты, значения целы", boxes in ("1false,1false,0false", "1false,0false,1false"), boxes)
    fill(old, "Егор", "9001112288")
    old.locator("[type=checkbox][name*=team]").check()
    old.locator("[type=radio][value='1']").check()
    old.locator("[type=submit]").click()
    page.wait_for_function("document.querySelector(\"main.fm form:not(.sx-form2-block) [name='RelatedPropertiesModel[name]']\").value === ''", timeout=20000)
    got = sends(start)
    check("прежняя вставка: вторая заявка целая", len(got) == 3 and got[2][2].get("name") == "Егор" and got[2][2].get("team") == "1" and got[2][2].get("vat") == "1", got)
    check("ошибок скриптов нет (две формы)", not page.errors, page.errors)

    # 4. С клавиатуры
    limits()
    start = last()
    page = open_("/v-obertke")
    page.locator("form.sx-form2-block [name='RelatedPropertiesModel[text]']").focus()
    page.keyboard.type("Сколько стоит?")
    page.keyboard.press("Tab")
    outline = page.evaluate("[document.activeElement.type, document.activeElement.textContent.trim()]")
    page.keyboard.press("Enter")
    sent(page.locator("form.sx-form2-block"))
    got = sends(start)
    check("форма в обёртке списка: с клавиатуры", outline == ["submit", "Спросить"] and len(got) == 1 and got[0][:2] == ("question", "accepted"), [outline, got])

    # 5. Связь пропала
    page.wait_for_timeout(700)
    page.route("**/form2/backend/submit", lambda route: route.abort())
    page.locator("form.sx-form2-block [name='RelatedPropertiesModel[text]']").fill("Ещё вопрос")
    page.locator("form.sx-form2-block [type=submit]").click()
    page.locator("form.sx-form2-block .sx-form2-error:not(:empty)").wait_for(timeout=20000)
    text = page.locator("form.sx-form2-block .sx-form2-error").inner_text()
    check("сбой связи: понятный текст, набранное цело", "Проверьте связь" in text and page.locator("form.sx-form2-block [name='RelatedPropertiesModel[text]']").input_value() == "Ещё вопрос", text)

    # 6. Черновик
    start = last()
    page = open_(preview)
    asked = []
    page.on("request", lambda r: asked.append(r.url) if "/form2/" in r.url else None)
    forms = page.evaluate("""[...document.querySelectorAll('form')].filter(f => f.querySelector('[name=sx-model]')).map(f => [f.id, f.getAttribute('action'), [...f.querySelectorAll('[type=submit]')].every(b => b.disabled), (f.querySelector('.sx-form2-off') || {}).textContent, f.querySelectorAll('.sx-form2-off').length])""")
    check("просмотр: у всех четырёх форм кнопка выключена и написано почему", "Черновик" in page.locator("h1").first.inner_text() and len(forms) == 4 and all("form2" not in f[1] and f[2] and "просмотр черновика" in (f[3] or "") and f[4] == 1 for f in forms), forms)
    page.evaluate("""[...document.querySelectorAll('form')].filter(f => f.querySelector('[name=sx-model]')).forEach(f => { const n = f.querySelector("[name='RelatedPropertiesModel[name]']"); n.value = 'НЕЛЬЗЯ'; n.focus(); $(f).trigger('submit'); })""")
    page.wait_for_timeout(1500)
    check("просмотр: и скриптом заявка не уходит", last() == start and not asked, asked)
    if shots:
        page = open_(preview)
        page.screenshot(path=str(shots / "chernovik-1280.png"), full_page=True)

    # 7. Без скрипта
    page = open_("/partneram", java_script_enabled=False)
    f = page.locator("form.sx-form2-block")
    check("без скрипта: кнопка выключена и сказано почему", f.locator("[type=submit]").is_disabled() and "JavaScript" in f.locator("noscript").inner_text(), f.locator("noscript").inner_text())

    # 8. Телефон
    for path, shot in (("/partneram", "forma-360.png"), ("/v-obertke", "obertka-360.png")):
        page = open_(path, 360, 740, is_mobile=True, has_touch=True)
        wide = page.evaluate("[document.documentElement.scrollWidth, innerWidth, Math.max(...[...document.querySelectorAll('form.sx-form2-block *')].filter(e => e.offsetParent && !e.closest('[aria-hidden=true]')).map(e => e.getBoundingClientRect().right))]")
        check(f"360 точек: {path} не шире экрана", wide[0] <= 360 and wide[2] <= 360, wide)
        if shots:
            page.locator("form.sx-form2-block").scroll_into_view_if_needed()
            page.screenshot(path=str(shots / shot), full_page=True)

    # 9. Запасной текст
    page = open_("/net-formy")
    check("нет формы — запасной текст", "Позвоните нам" in page.locator("main.fm").inner_text() and page.locator("main.fm form").count() == 0)
    browser.close()
limits()
print("\nне прошло", bad)
sys.exit(1 if bad else 0)
