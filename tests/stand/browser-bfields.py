"""Поля «Бренд» и «Коллекция» в админке — в настоящем Chrome: запись, раздел, настройка поля.

python tests/stand/browser-bfields.py <порт> <номер записи> <номер раздела> <номер записи с одной коллекцией> [магазин]
Запись и раздел с полем-списком брендов уже собраны; в корне копии сайта лежат login.php и login.json {"anna": <номер сотрудника>}.
"""
import json
import re
import sys
import urllib.parse

from playwright.sync_api import sync_playwright

sys.stdout.reconfigure(encoding="utf-8")
port, record, tree, article = sys.argv[1:5]
shop = sys.argv[5] if len(sys.argv) > 5 else "magazin"
base = f"http://{shop}.localhost:{port}"
bad = 0


def same(right, got, what):
    if right != got:
        raise Exception(f"{what}: ждали {json.dumps(right, ensure_ascii=False)}, вышло {json.dumps(got, ensure_ascii=False)}")


def go(page, path):
    page.goto(f"{base}/?stand-login=anna&go={urllib.parse.quote(path)}")
    page.wait_for_load_state("networkidle")
    # Плашка cookie сайта лежит поверх кнопки «Сохранить».
    page.add_style_tag(content=".sx-legal-cookie { display: none !important }")


def field(page):
    """Поле с брендами: подписи выбранного по порядку."""
    select = page.locator("select[id^=relatedpropertiesmodel-]").filter(has=page.locator("option")).first
    box = select.locator("xpath=following-sibling::span[contains(@class,'select2')]").first
    return select, box


def chosen(page):
    _, box = field(page)
    return [re.sub(r"^×|×$", "", text).strip() for text in box.locator(".select2-selection__choice").all_inner_texts()]


def pick(page, word, name):
    _, box = field(page)
    box.locator(".select2-selection").click()
    page.keyboard.type(word, delay=20)
    option = page.locator(".select2-results__option", has_text=name).first
    option.wait_for(timeout=8000)
    option.click()


def save(page):
    with page.expect_response(lambda r: r.request.method == "POST" and "/~s" in r.url, timeout=15000):
        page.locator("button[type=submit]:visible, .sx-btn-save:visible").filter(has_text=re.compile("Сохранить|Применить")).first.click()
    page.wait_for_timeout(1200)


def edit(page, path):
    go(page, path)
    before = chosen(page)
    assert len(before) >= 2, f"нужны хотя бы два бренда, а в поле {before}"
    # Поиск по названию, новый бренд встаёт в конец.
    pick(page, "Норв", "Норвуд")
    same([*before, "Норвуд"], chosen(page), "выбрали")
    save(page)
    go(page, path)
    same([*before, "Норвуд"], chosen(page), "сохранили и открыли снова")
    # Снять первый, поставить обратно: порядок — тот, в каком выбирали. Поиск по коду.
    _, box = field(page)
    box.locator(".select2-selection__choice__remove").first.click()
    page.keyboard.press("Escape")
    pick(page, "brand-magazin-0" if before[0] == "Скандика" else before[0], before[0])
    save(page)
    go(page, path)
    same([*before[1:], "Норвуд", before[0]], chosen(page), "порядок выбора")
    # Вернуть как было.
    while chosen(page):
        field(page)[1].locator(".select2-selection__choice__remove").first.click()
        page.keyboard.press("Escape")
    for name in before:
        pick(page, name, name)
    save(page)
    go(page, path)
    same(before, chosen(page), "как было")


def record_form(page):
    edit(page, f"/~sxx/cms/admin-cms-content-element/update?pk={record}")


def tree_form(page):
    edit(page, f"/~sxx/cms/admin-tree/update?pk={tree}")


def required(page):
    """Обязательное поле пустым форма не отпускает, как и любое другое."""
    path = f"/~sxx/cms/admin-cms-content-element/update?pk={record}"
    go(page, path)
    before = chosen(page)
    while chosen(page):
        field(page)[1].locator(".select2-selection__choice__remove").first.click()
        page.keyboard.press("Escape")
    page.locator("button[type=submit]:visible").filter(has_text=re.compile("Сохранить|Применить")).first.click()
    page.wait_for_timeout(1500)
    go(page, path)
    same(before, chosen(page), "пустое обязательное не сохранилось")


def single(page):
    """Одно значение: снять, сохранить, поставить обратно. У коллекции в подписи — бренд: названия у разных брендов совпадают."""
    path = f"/~sxx/cms/admin-cms-content-element/update?pk={article}"
    text = lambda: re.sub(r"^×\s*", "", field(page)[1].locator(".select2-selection__rendered").inner_text()).strip()
    go(page, path)
    before = text()
    same(True, " — " in before, before)
    field(page)[1].locator(".select2-selection__clear").click()
    page.keyboard.press("Escape")
    save(page)
    go(page, path)
    same("", text(), "сняли")
    pick(page, before.split(" — ")[0], before)
    save(page)
    go(page, path)
    same(before, text(), "вернули")


def settings(page):
    """Вид выбирается среди прочих, настройка «несколько значений» — у него."""
    go(page, "/~sxx/cms/admin-cms-content-property/create")
    options = page.locator("select[name*='[component]'] option").all_inner_texts()
    same(True, "Бренд магазина" in options and "Коллекция магазина" in options, "виды в перечне")


CASES = {"record": record_form, "tree": tree_form, "single": single, "required": required, "settings": settings}

with sync_playwright() as p:
    browser = p.chromium.launch(channel="chrome")
    for name, case in CASES.items():
        context = browser.new_context(viewport={"width": 1280, "height": 1000}, locale="ru-RU")
        page = context.new_page()
        page.set_default_timeout(12000)
        errors = []
        page.on("pageerror", lambda error: errors.append(str(error)))
        page.on("console", lambda message: message.type == "error" and "Failed to load resource" not in message.text and errors.append(message.text))
        page.on("response", lambda response: response.status >= 500 and errors.append(f"{response.status} {response.url}"))
        try:
            case(page)
            same([], errors, "ошибки в консоли")
            print("верно ", name, flush=True)
        except Exception as error:
            bad += 1
            print("FAIL  ", name, str(error)[:600], errors[:3], flush=True)
        context.close()
    browser.close()
print(f"проверок {len(CASES)}, сбоев {bad}")
sys.exit(1 if bad else 0)
