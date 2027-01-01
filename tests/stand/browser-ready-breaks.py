"""Намеренные поломки скриптов образцов: browser-ready.py обязан заметить каждую. python browser-ready-breaks.py АДРЕС КЛЮЧ — после обычного прогона: сайт уже собран."""
import concurrent.futures, json, os, pathlib, subprocess, sys
sys.stdout.reconfigure(encoding="utf-8"); here = pathlib.Path(__file__).parent
source = "".join((here.parents[1] / f"examples/{code}/script.js").read_text(encoding="utf-8") for code in ("form-window", "big-menu", "open-now"))
B = [("окно: Esc не закрывает", 1280, "if (event.key === 'Escape') {", "if (event.key === 'Esc?') {"), ("окно: фокус не возвращается", 1280, "{ opener.focus(); }", "{ }"), ("окно: Tab уходит из окна", 1280, "if (next >= 0 && list[next]) {", "if (false) {"),
    ("окно: откуда открыто, не записано", 1280, "field.form.addEventListener('submit', function () { field.value = from; }, true);\n", "field.form.addEventListener('submit', function () { field.value = ''; }, true);\n"), ("окно: тема кнопки потеряна", 360, "link.getAttribute('data-topic') || ", ""), ("окно: служебное поле видно", 360, "field.type = 'hidden';\n        if (row) { row.hidden = true; }", ""),
    ("окно: выделение текста закрывает", 1280, "if (isOutside && event.target === dialog)", "if (event.target === dialog)"), ("окно: ссылка снаружи остаётся в адресе", 1280, "history.replaceState(history.state, '', location.pathname + location.search);", ""),
    ("меню: мышь не раскрывает", 1280, "{ later(true, 120); }", "{ }"), ("меню: нажатие сразу закрывает", 1280, "Date.now() - hoveredAt < 500", "false"), ("меню: мышь ушла, а оно открыто", 1280, "{ later(false, 300); }", "{ }"), ("меню: Esc без возврата фокуса", 360, "if (isBack) { button.focus(); }", ""),
    ("меню: фокус ушёл, а оно открыто", 1280, "if (menu.open && event.relatedTarget && !menu.contains(event.relatedTarget)) { close(false); }", ""), ("меню: панель за краем экрана", 1280, "if (over > 0) {", "if (false) {"), ("меню: щелчок мимо не закрывает", 360, "if (menu.open && !menu.contains(event.target)) { close(false); }", ""),
    ("часы: время посетителя", 0, "timeZone: block.getAttribute('data-zone'), ", ""), ("часы: смена через полночь", 0, "(to > from ? to : to + DAY)", "to"), ("часы: непонятные часы — «закрыто»", 0, "isKnown = false; return;", "return;"), ("часы: надпись не меняется", 0, "setInterval(show, 30000);", "")]


# Без поломки те же прогоны обязаны пройти: иначе «замечено» значит лишь, что страница не открылась.
B = [("КОНТРОЛЬ 1280", 1280, "event.key", "event.key"), ("КОНТРОЛЬ 360", 360, "event.key", "event.key"), ("КОНТРОЛЬ часы", 0, "setInterval", "setInterval")] + B


def run(one):
    what, width, was, now = one
    if was not in source: return what, False, "НЕТ МЕСТА"
    r = subprocess.run([sys.executable, str(here / "browser-ready.py"), *sys.argv[1:3]], env={**os.environ, "SX_BREAK": json.dumps([was, now]), "SX_WIDTH": str(width), "PYTHONIOENCODING": "utf-8"}, capture_output=True, text=True, encoding="utf-8")
    seen = [line for line in r.stdout.splitlines() if line.startswith("СБОЙ")]
    if was == now: return what, r.returncode == 0, (seen or [r.stdout.strip()[-80:] + r.stderr[-300:]])[0][:300]
    if not seen and r.returncode: return what, None, (r.stdout[-80:] + r.stderr[-300:])[-300:]
    return what, bool(seen), (seen or [r.stdout[-80:] + r.stderr[-300:]])[0][:300]


missed = idle = 0
with concurrent.futures.ThreadPoolExecutor(3) as pool:
    for what, ok, said in pool.map(run, B):
        if ok is None: idle += 1; print("НЕ СОСТОЯЛАСЬ", what, "->", said); continue
        missed += not ok; print(("верно    " if what.startswith("КОНТ") else "ЗАМЕЧЕНО ") if ok else "НЕ ЗАМЕЧЕНО", what, "->", said)
print(f"поломок {len(B) - 3}, не замечено {missed}, не состоялось {idle}"); sys.exit(1 if missed else 2 if idle else 0)
