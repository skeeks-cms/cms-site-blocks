/* Проверка окна секции настоящим браузером, см. browser-window.php. Работает на вкладке «Секции» страницы-примера; editor — вошёл сотрудник без права на скрипты. */
window.sxWindowCheck = async function (editor) {
    const bad = [], title = "Проверка окна " + Date.now(), stack = () => (sx.BackendWindowStack ? sx.BackendWindowStack.entries : []);
    const sleep = ms => new Promise(done => setTimeout(done, ms));
    const until = async (what, test) => { for (let i = 0; i < 80; i++) { try { if (test()) { return true; } } catch (e) { /* окно ещё грузится */ } await sleep(50); } bad.push("не дождались: " + what); return false; };
    const ok = (name, value) => { value || bad.push(name); };
    const row = code => document.querySelector('.sx-sections__row[data-code="' + code + '"]');
    const open = async link => {
        await sleep(1100); // тот же адрес в течение секунды второй раз не открывается
        link.click();
        await until("окно", () => stack().length === 1 && stack()[0].iframe.contentWindow.sx.Window.openerWidget() && stack()[0].iframe.contentDocument.querySelector("#sx-section-form .CodeMirror") && !stack()[0].iframe.contentDocument.querySelector(".blockUI"));
        await sleep(300);
        const entry = stack()[0], win = entry.iframe.contentWindow, doc = win.document;
        return {entry, win, doc, field: name => doc.querySelector("[name=" + name + "]"), editor: () => doc.querySelector(".CodeMirror").CodeMirror, ask: () => doc.querySelectorAll(".sx-confirm"),
            answer: index => doc.querySelectorAll(".sx-confirm button")[index].click(), leaves: () => win.dispatchEvent(new win.Event("beforeunload", {cancelable: true}))};
    };
    const closed = () => until("окно закрылось", () => !stack().length);
    const edit = () => row("steps").querySelector("a.sx-button");
    const ways = {крестик: w => w.entry.close.click(), мимо: w => w.entry.backdrop.click(), Esc: () => document.dispatchEvent(new KeyboardEvent("keydown", {key: "Escape"}))};

    for (const [name, close] of Object.entries(ways)) {
        let w = await open(edit());
        ok(name + ": без правок уход свободен", w.leaves());
        close(w);
        await sleep(50);
        ok(name + ": без правок спросили", !w.ask().length);
        if (w.ask().length) { w.answer(1); }
        await closed();
        w = await open(edit());
        const text = w.editor().getValue();
        w.editor().setValue(text + "<!-- правка -->");
        ok(name + ": уход с правкой не остановлен", !w.leaves());
        close(w); close(w);
        await sleep(400);
        ok(name + ": вопрос один", w.ask().length === 1 && stack().length === 1);
        if (w.ask().length) { w.answer(0); }
        await sleep(400);
        ok(name + ": отмена оставила окно и текст", stack().length === 1 && !w.ask().length && w.editor().getValue().endsWith("<!-- правка -->"));
        if (!stack().length) { continue; }
        w.editor().setValue(text);
        ok(name + ": правку вернули — уход свободен", w.leaves());
        w.field("name").value += " x";
        close(w);
        await sleep(50);
        if (w.ask().length) { w.answer(1); }
        await sleep(100);
        ok(name + ": второй вопрос после «Закрыть»", !w.ask().length);
        if (w.ask().length) { w.win.sx.Window.openerWidget().off("beforeClose").isAllowClose = true; w.win.sx.Window.openerWidget().close(); }
        await closed();
    }
    // каждое поле; новая секция
    let w = await open(document.querySelector('.sx-surface-stack a.sx-button--primary[data-sections-window]'));
    ok("новая: пустая", w.leaves());
    for (const name of ["name", "code", "question", "from", "until", "is_shown"]) {
        const field = w.field(name), was = field.type === "checkbox" ? field.checked : field.value;
        field.type === "checkbox" ? field.checked = !was : field.value = field.type === "datetime-local" ? "2030-01-01T10:00" : "abcd";
        ok("новая: " + name, !w.leaves());
        field.type === "checkbox" ? field.checked = was : field.value = was;
        ok("новая: " + name + " как было", w.leaves());
    }
    w.doc.querySelectorAll(".CodeMirror").forEach((box, i) => {
        if (box.CodeMirror.getOption("readOnly")) { return; }
        box.CodeMirror.setValue("x");
        ok("новая: редактор " + i, !w.leaves());
        box.CodeMirror.setValue("");
    });
    // отказ сервера: правка не сохранена
    w.editor().setValue("<div>");
    w.field("name").value = title;
    w.doc.querySelector("button[value=apply]").click();
    await until("отказ", () => !w.doc.querySelector("[data-section-alert]").hidden);
    ok("после отказа уход остановлен", !w.leaves());
    // сохранить и остаться, правка после этого, сохранить
    w.editor().setValue("<p>Проверка окна</p>");
    w.doc.querySelector("button[value=apply]").click();
    await until("сохранено", () => w.field("revision").value !== "");
    ok("после «Сохранить и остаться» уход свободен", w.leaves());
    w.editor().setValue("<p>Проверка окна ещё раз</p>");
    ok("правка после сохранения", !w.leaves());
    w.doc.querySelector("button[value=save]").click();
    await sleep(700);
    ok("«Сохранить» не спрашивает", !w.ask().length);
    if (w.ask().length) { w.answer(1); }
    await closed();
    ok("новая секция в списке", await until("список", () => [...document.querySelectorAll(".sx-sections__name")].some(a => a.textContent === title)));

    // скрытие секции со скриптом
    const page = () => document.querySelectorAll(".sx-confirm");
    const label = () => row("calc").querySelector("[data-sections-post]").textContent.trim();
    await sleep(500);
    row("calc").querySelector("[data-sections-post]").click();
    if (editor) {
        await until("вопрос перед скрытием", () => page().length === 1);
        page().length && page()[0].querySelectorAll("button")[0].click();
        await sleep(1200);
        ok("отмена ничего не меняет", label() === "Скрыть" && !row("calc").querySelector("[data-sections-post]").disabled);
        w = await open(row("calc").querySelector("a.sx-button"));
        w.field("is_shown").checked = false;
        w.doc.querySelector("button[value=save]").click();
        await until("вопрос в окне", () => w.ask().length === 1);
        if (w.ask().length) { w.answer(0); }
        await sleep(300);
        ok("отмена в окне: правка не сохранена и на месте", stack().length === 1 && !w.leaves());
        w.field("is_shown").checked = true;
        w.entry.close.click();
        await closed();
        ok("секция на сайте", label() === "Скрыть");
    } else {
        await sleep(1500);
        ok("с правом не спрашивают", !page().length && label() === "Показать");
        row("calc").querySelector("[data-sections-post]").click();
        await sleep(1500);
    }
    return bad.length ? bad : "всё верно";
};
/** Целый скрипт и все поломки подряд: у целого — «всё верно», у каждой поломки — список сбоев. */
window.sxWindowAll = async function (editor, names, results) {
    const load = name => fetch("/?stand-js=" + name); // без повторного входа: он сменил бы ключ формы открытой страницы
    for (const name of names) {
        await load(name);
        try { results[name || "целый"] = await sxWindowCheck(editor); } catch (error) { results[name || "целый"] = ["остановилась: " + error.message]; }
        document.querySelectorAll(".sx-confirm").forEach(box => box.querySelector("button").click());
        for (const entry of [...(sx.BackendWindowStack ? sx.BackendWindowStack.entries : [])]) {
            entry.widget.off("beforeClose");
            entry.widget.isAllowClose = true;
            entry.widget.close();
        }
        await new Promise(done => setTimeout(done, 600));
    }
    await load("");
    results.done = true;
};
