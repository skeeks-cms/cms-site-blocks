"""Корзина, избранное и сравнение в своей шапке и закреплённой панели — в настоящем Chrome на магазине, где стоят образцы shop-header и shop-footer.

  python tests/stand/browser-hparts.py 8304 [папка для снимков] [магазин]

Вместе с проверкой — намеренные поломки скрипта и стилей: каждая обязана быть замечена.
"""
import pathlib, re, sys, urllib.request
from playwright.sync_api import sync_playwright

port, shots, shop = sys.argv[1], pathlib.Path(sys.argv[2]) if len(sys.argv) > 2 and sys.argv[2] else None, sys.argv[3] if len(sys.argv) > 3 else "magazin"
base = f"http://{shop}.localhost:{port}"
sys.stdout.reconfigure(encoding="utf-8")
bad = 0
BREAKS = [
    ("HeaderParts.js", "меняется одна копия", "$('[data-sx-part=\"' + name + '\"]').each(", "$('[data-sx-part=\"' + name + '\"]').first().each(", "cart"),
    ("HeaderParts.js", "корзину не слушает", "sx.Shop.on('change', cart);", "", "cart"),
    ("HeaderParts.js", "сумма прежняя", "sum.text(text).prop('hidden', !text);", "", "cart"),
    ("HeaderParts.js", "имя ссылки прежнее", "part.attr('aria-label',", "part.attr('data-x',", "cart"),
    ("HeaderParts.js", "ноль виден", ".prop('hidden', !count);", ";", "cart"),
    ("HeaderParts.js", "состояние прежнее", ".toggleClass('is-filled', count > 0)", "", "cart"),
    ("HeaderParts.js", "избранное и сравнение перепутаны", "paint(name, data.result.total)", "paint(name === 'compare' ? 'favorites' : 'compare', data.result.total)", "marks"),
    ("HeaderParts.js", "число до ответа сервера", "sx.Shop.on('change', cart);", "sx.Shop.on('change', cart); sx.Shop.on('beforeAddProduct', function () { paint('cart', 99); });", "refusal"),
    ("header-parts.css", "стиль автора показывает ноль", "display: none !important;", "", "zero"),
    ("shop-footer-", "панель закрывает конец страницы", "height: calc(var(--panel-size) + env(safe-area-inset-bottom, 0px));", "", "place"),
    ("shop-footer-", "панель под плашкой cookie", ".sx-legal-cookie { bottom: calc(76px + env(safe-area-inset-bottom, 0px)); }", ".x { color: red; }", "place"),
    ("shop-footer-", "страница под боковой панелью", "{ padding-left: 64px; }", "{ padding-left: 0; }", "place"),
    ("shop-footer-", "сосед справа закрыт", "{ padding-right: 64px; }", "{ padding-right: 0; }", "place"),
]
READ = """() => Object.fromEntries(['cart','favorites','compare'].map(n => [n, [...document.querySelectorAll('[data-sx-part="' + n + '"]')].map(a => { const c = a.querySelector('[class$=__count]'), t = a.querySelector('[class$=__total]'), see = e => e && getComputedStyle(e).display !== 'none' || false;
  return [a.getAttribute('aria-label').replace(/\\s/g, ' '), c.textContent, c.hidden, t ? t.textContent.replace(/\\s/g, ' ') : null, t ? t.hidden : null, a.classList.contains('is-filled')]; })]))"""


def same(right, got, what):
    if right != got:
        raise AssertionError(f"{what}\n   ждали {right}\n   вышло {got}")


def read(page, copies=2):
    """Все копии одинаковы; ответ — [имя ссылки, число, скрыто, сумма, скрыта, не пусто]."""
    result = page.evaluate(READ)
    for name, all in result.items():
        same(copies, len(all), f"{name}: копий")
        same([all[0]] * len(all), all, f"{name}: копии разные")
    return {name: all[0] for name, all in result.items()}


def server(page):
    """То же, что нарисует сервер: другая страница того же посетителя."""
    other = page.context.new_page()
    other.goto(base + "/stati")
    result = read(other)
    other.close()
    return result


def settle(page, do):
    with page.expect_response(lambda r: "/shop/" in r.url and r.request.method == "POST"):
        do()
    page.wait_for_timeout(150)


def close(page):
    page.evaluate("document.querySelector('#sx-cart-right') && document.querySelector('#sx-cart-right').classList.remove('sx-open'); document.body.classList.remove('sx-right-cart-opened')")


def cart(page):
    page.goto(base + "/catalog/divany")
    same(["Корзина", "0", True, "", True, False], read(page)["cart"], "новый гость")
    buttons = page.locator(".sx-product-card .js-to-cart")
    settle(page, lambda: buttons.nth(0).click())
    first = read(page)["cart"]
    same(["1", False, False, True], [first[1], first[2], first[4], first[5]], "добавлен")
    same(f"Корзина: 1, {first[3]}", first[0], "имя ссылки вместе с числом и суммой")
    same(server(page)["cart"], first, "как у сервера")
    close(page)
    settle(page, lambda: buttons.nth(1).click())
    same(server(page)["cart"], read(page)["cart"], "второй товар")
    # Количество и удаление — в выезжающей корзине темы.
    field = page.locator("#sx-cart-right input.sx-basket-quantity").first
    settle(page, lambda: field.evaluate("e => { e.value = 4; sx.$(e).trigger('change'); }"))
    same("5", read(page)["cart"][1], "количество")
    same(server(page)["cart"], read(page)["cart"], "сумма после изменения количества")
    settle(page, lambda: page.locator("#sx-cart-right .sx-remove-order-item").first.evaluate("e => e.click()"))
    same(server(page)["cart"], read(page)["cart"], "удалён")
    settle(page, lambda: page.evaluate("void sx.Shop.clearCart()"))
    same(["Корзина", "0", True, "", True, False], read(page)["cart"], "очищена")


def marks(page):
    page.goto(base + "/catalog/divany")
    hearts = page.locator(".sx-favorite-product-trigger")
    settle(page, lambda: hearts.nth(0).click())
    settle(page, lambda: hearts.nth(1).click())
    same(["2", "0"], [read(page)[n][1] for n in ("favorites", "compare")], "два в избранном")
    settle(page, lambda: hearts.nth(0).click())
    page.goto(page.locator(".sx-product-card a[href]").first.evaluate("a => a.href"))
    settle(page, lambda: page.locator(".sx-compire-product-trigger").first.evaluate("e => e.click()"))
    got = read(page)
    same(["1", "1"], [got[n][1] for n in ("favorites", "compare")], "страница товара")
    same(server(page), got, "как у сервера")


def refusal(page):
    page.goto(base + "/catalog/divany")
    settle(page, lambda: page.locator(".sx-product-card .js-to-cart").nth(0).click())
    was = read(page)
    close(page)
    settle(page, lambda: page.evaluate("void sx.Shop.addProduct(999999999, 1)"))
    same(was, read(page), "отказ сервера числа не меняет")
    page.route("**/shop/cart/add-product", lambda route: route.abort())
    page.evaluate("void sx.Shop.addProduct(1, 1)")
    page.wait_for_timeout(500)
    same(was, read(page), "нет связи")
    page.unroute("**/shop/cart/add-product")
    # Двойное нажатие: оба запроса дошли, число — как у сервера.
    page.evaluate("close => { const b = document.querySelectorAll('.sx-product-card .js-to-cart')[1]; b.click(); b.click(); }")
    page.wait_for_timeout(1500)
    same(server(page)["cart"], read(page)["cart"], "двойное нажатие")
    # Вторая вкладка очистила корзину; назад к странице — число не из памяти браузера.
    page.goto(base + "/stati")
    settle(page, lambda: page.evaluate("void sx.Shop.clearCart()"))
    page.go_back()
    page.wait_for_load_state()
    same("0", read(page)["cart"][1], "назад после очистки")


def zero(page):
    page.goto(base + "/stati")
    # Bootstrap темы прячет [hidden] сам; на сайте без него это делает только свой стиль частей.
    page.evaluate("[...document.styleSheets].forEach(s => { s.disabled = !(s.href || '').includes('header-parts'); })")
    page.add_style_tag(content=".sx-part-cart__count { display: flex; }")
    same(False, page.evaluate("[...document.querySelectorAll('.sx-part-cart__count')].some(e => getComputedStyle(e).display !== 'none')"), "нуля не видно при любом стиле")


PLACE = """async place => { const wait = ms => new Promise(r => setTimeout(r, ms)), hit = (a, b) => a && b && a.width && b.width && a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1, box = e => e && e.getBoundingClientRect();
  document.querySelector('.shop-panel').className = 'shop-panel shop-panel--phone-' + place + ' shop-panel--desktop-' + place; document.documentElement.style.scrollBehavior = 'auto';
  if (!document.querySelector('.js-go-to')) { document.body.insertAdjacentHTML('beforeend', '<a class="js-go-to" href="#" style="position:fixed;bottom:15px;right:15px;display:block;width:50px;height:50px"></a>'); }
  window.scrollTo(0, 1e6); await wait(250); window.scrollTo(0, 1e6); await wait(50);
  const p = box(document.querySelector('.shop-panel__box')), found = []; const no = (name, list) => list.some(e => hit(p, box(e))) && found.push(name);
  if (place === 'none') { return [p.width === 0 ? '' : 'видна']; }
  no('подвал', [...document.querySelectorAll('.shop-foot a, .shop-foot p, .shop-foot b')]); no('cookie', [document.querySelector('.sx-legal-cookie')]); no('наверх', [document.querySelector('.js-go-to')]);
  if (place !== 'bottom') { window.scrollTo(0, 0); await wait(80); no('товары и фильтры', [...document.querySelectorAll('.sx-product-card, .sx-filters, .shop-head__row > *, .sx-filter')]); }
  document.documentElement.scrollWidth > innerWidth && found.push('прокрутка вбок'); p.width || found.push('панели нет'); p.bottom > innerHeight + 1 && found.push('ниже экрана'); return found; }"""


def place(page):
    for width, height in ((360, 740), (1280, 800)):
        page.set_viewport_size({"width": width, "height": height})
        page.goto(base + "/catalog/divany")
        page.wait_for_selector(".sx-legal-cookie", timeout=5000)
        for where in ("bottom", "left", "right", "none"):
            same([""] if where == "none" else [], page.evaluate(PLACE, where), f"{width}, {where}: панель закрывает")
            shots and page.screenshot(path=str(shots / f"panel-{width}-{where}.png"))
        # Выезжающая корзина темы — поверх панели.
        page.evaluate("document.querySelector('.shop-panel').className = 'shop-panel shop-panel--phone-right shop-panel--desktop-right'")
        settle(page, lambda: page.locator(".sx-product-card .js-to-cart").nth(0).click())
        page.wait_for_timeout(500)
        same(True, page.evaluate("() => { const p = document.querySelector('.shop-panel__box').getBoundingClientRect(); return !!document.elementFromPoint(p.left + 20, p.top + 20).closest('#sx-cart-right'); }"), f"{width}: корзина темы поверх панели")
        close(page)
        page.wait_for_timeout(400)
        # С клавиатуры: по порядку, видимая рамка, Enter открывает корзину.
        page.evaluate("document.querySelector('.shop-panel__box a').focus()")
        page.keyboard.press("Tab")
        page.keyboard.press("Tab")
        same(["cart", "solid"], page.evaluate("[document.activeElement.dataset.sxPart, getComputedStyle(document.activeElement).outlineStyle]"), "клавиатура")
        page.keyboard.press("Enter")
        page.wait_for_url("**cart**")


CASES = {"cart": cart, "marks": marks, "refusal": refusal, "zero": zero, "place": place}


def run(browser, name, patch=None):
    context = browser.new_context(viewport={"width": 1280, "height": 900}, locale="ru-RU")
    page = context.new_page()
    page.set_default_timeout(12000)
    errors, hit = [], []
    page.on("pageerror", lambda error: errors.append(str(error)))
    page.on("console", lambda message: message.type == "error" and "Failed to load resource" not in message.text and errors.append(message.text))
    if patch:
        file, old, new = patch

        def change(route):
            # Имя *.localhost понимает только браузер.
            url = route.request.url.replace(f"{shop}.localhost", "127.0.0.1")
            answer = urllib.request.urlopen(urllib.request.Request(url, headers={"Host": f"{shop}.localhost"}), timeout=20)
            text = answer.read().decode()
            old in text and hit.append(1)
            route.fulfill(status=200, content_type=answer.headers["Content-Type"], body=text.replace(old, new))
        context.route(re.compile(re.escape(file)), change)
    try:
        CASES[name](page)
        same([], errors, "ошибки в консоли")
        return None, hit
    except Exception as error:
        return str(error)[:500], hit
    finally:
        context.close()


with sync_playwright() as p:
    browser = p.chromium.launch(channel="chrome")
    for name in CASES:
        error, _ = run(browser, name)
        bad += error is not None
        print("верно " if error is None else "FAIL  ", name, error or "", flush=True)
    for file, title, old, new, name in BREAKS:
        error, hit = run(browser, name, (file, old, new))
        ok = error is not None and hit
        bad += not ok
        print("ЗАМЕЧЕНО  " if ok else ("НЕТ МЕСТА " if not hit else "ПРОПУЩЕНО "), title, "->", name, flush=True)
    browser.close()
print(f"проверок {len(CASES)}, поломок {len(BREAKS)}, сбоев {bad}")
sys.exit(1 if bad else 0)
