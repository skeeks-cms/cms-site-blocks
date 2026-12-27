/* Экран «Секции» в админке: список с перетаскиванием, окна правки и истории. Правила — на сервере, здесь только показ ответа. */
(function (sx, $) {
    "use strict";

    var LIST = "#sx-sections";

    var notify = function (type, text) {
        sx.notify.show(text, {type: type, allowHtml: false});
    };

    var post = function (url, data) {
        return $.ajax({url: url, method: "POST", data: data, dataType: "json"}).then(null, function (xhr) {
            return $.Deferred().resolve({success: false, message: xhr.status === 403 ? "Нет права править этот раздел. Возможно, вы вышли из админки: обновите страницу."
                : "Сервер не ответил, изменения не сохранены. Проверьте связь и повторите."});
        });
    };

    /** То же, но сервер может переспросить. Отказались — ответ { cancelled: true }, на сайте ничего не изменилось. */
    var postAsking = function (url, data) {
        return post(url, data).then(function (answer) {
            if (!answer.question) {
                return answer;
            }
            var result = $.Deferred();
            sx.backend.confirm({title: answer.question.title, text: answer.question.text, ok: answer.question.ok, cancel: "Отмена", danger: true, onOk: function () {
                post(url, typeof data === "string" ? data + "&sure=1" : $.extend({}, data, {sure: 1})).done(result.resolve);
            }, onCancel: function () {
                result.resolve({success: false, cancelled: true});
            }});
            return result;
        });
    };

    // ---------- список ----------

    var sortable = function () {
        var list = $(LIST).find(".sx-sections__list");
        if (list.length && list.find("[data-sections-move]").length && sx.backend.sortable) {
            sx.backend.sortable.create(list, {handle: ".sx-sections__handle", itemSelector: ".sx-sections__row", onUpdate: order});
        }
    };

    /** Тот же адрес ещё раз: права и данные проверяет он же. */
    var refresh = function () {
        return $.get(window.location.href).done(function (html) {
            var fresh = $("<div>").append($.parseHTML(html, document, false)).find(LIST);
            if (fresh.length) {
                $(LIST).replaceWith(fresh);
                sortable();
            } else {
                window.location.reload();
            }
        });
    };

    var order = function () {
        var root = $(LIST);
        var blocker = sx.block(root);
        post(root.data("order-url"), {revision: root.data("order"), codes: root.find(".sx-sections__row").map(function () { return $(this).data("code"); }).get()}).done(function (answer) {
            notify(answer.success ? "success" : "error", answer.success ? answer.message : (answer.reason === "stale" ? "Секции тем временем изменил кто-то другой. Порядок не сохранён, вот нынешний список." : answer.message));
            refresh().always(function () { blocker.unblock(); });
        });
    };

    var openWindow = function (url) {
        var action = new sx.classes.backend.widgets.Action({isOpenNewWindow: true, url: url, updateSuccessCallback: $(LIST).length ? refresh : function () { window.location.reload(); }});
        if ($(LIST).length) {
            action.getWindow().on("model-update", refresh);
        }
        action.go();
    };

    $(document).on("click", "[data-sections-window]", function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.which === 2) {
            return;
        }
        event.preventDefault();
        openWindow(this.href);
    });

    $(document).on("click", "[data-sections-move]", function () {
        var row = $(this).closest(".sx-sections__row"), step = Number($(this).data("sections-move"));
        step < 0 ? row.prev().before(row) : row.next().after(row);
        order();
    });

    $(document).on("click", "[data-sections-post]", function () {
        var button = $(this).prop("disabled", true), row = button.closest(".sx-sections__row"), blocker = sx.block(row);
        postAsking(button.data("sections-post"), {revision: row.data("revision"), shown: button.data("shown")}).done(function (answer) {
            if (answer.cancelled) {
                blocker.unblock();
                button.prop("disabled", false).trigger("focus");
                return;
            }
            notify(answer.success ? "success" : "error", answer.success ? answer.message : (answer.conflict ? "Секцию только что изменили: " + answer.conflict.who + ". Вот нынешний список, проверьте и повторите." : answer.message));
            refresh().always(function () { blocker.unblock(); });
        });
    });

    $(document).on("click", "[data-sections-restore]", function () {
        var button = $(this), data = {revision: button.closest("[data-revision]").data("revision")};
        data[button.data("field")] = button.data("value");
        sx.backend.confirm({title: button.data("title"), text: button.data("text"), ok: "Вернуть", cancel: "Отмена", onOk: function () {
            var blocker = sx.block(button.closest(".sx-sections"));
            postAsking(button.data("sections-restore"), data).done(function (answer) {
                blocker.unblock();
                if (answer.cancelled) {
                    return;
                }
                if (answer.success) {
                    sx.Window.openerWidgetTriggerEvent("model-update", {submitBtn: "apply"});
                    notify("success", answer.message);
                    window.setTimeout(function () { window.location.reload(); }, 700);
                } else {
                    notify("error", answer.reason === "stale" ? "Пока окно было открыто, это изменил кто-то другой. Ничего не возвращено: посмотрите новую историю и повторите." : answer.message);
                    answer.reason === "stale" && window.setTimeout(function () { window.location.reload(); }, 2500);
                }
            });
        }});
    });

    // ---------- окно секции ----------

    var form = null, saving = false;

    /** Что введено в форме; initial — что пришло с сервера: браузер при обновлении страницы сам возвращает набранное в поля. */
    var content = function (initial) {
        return JSON.stringify(form.find("input[name], textarea[name]").not("[type=hidden]").map(function () {
            var value;
            if (this.type === "checkbox") {
                value = initial ? this.defaultChecked : this.checked;
            } else if (this.tagName === "TEXTAREA") {
                var editor = $(this).next(".CodeMirror")[0];
                value = initial ? this.defaultValue : editor && editor.CodeMirror ? editor.CodeMirror.getValue() : this.value;
            } else {
                var field = this;
                if (initial) {
                    field = this.cloneNode();
                    field.value = this.defaultValue;
                }
                value = field.value;
            }
            return [[this.name, typeof value === "string" ? value.replace(/\r\n?/g, "\n") : value]];
        }).get());
    };

    /** Закрытие и уход с несохранённой правкой. Крестик, Esc и щелчок мимо окна сводятся к его событию beforeClose. */
    var saved = "", leaving = false, asking = false;

    var isUnsaved = function () {
        return !leaving && content(false) !== saved;
    };

    var guard = function () {
        saved = content(true);
        window.addEventListener("beforeunload", function (event) {
            if (isUnsaved()) {
                event.preventDefault();
                event.returnValue = "";
            }
        });
        var widget = sx.Window.openerWidget();
        if (!widget) {
            return;
        }
        widget.off("beforeClose").on("beforeClose", function () {
            widget.isAllowClose = !isUnsaved();
            if (widget.isAllowClose || asking) {
                return;
            }
            asking = true;
            sx.backend.confirm({title: "Закрыть без сохранения?", text: "Правка секции не сохранена. Если закрыть окно, она пропадёт.", ok: "Закрыть", cancel: "Вернуться к правке", danger: true, onOk: function () {
                asking = false;
                leaving = true;
                widget.close();
            }, onCancel: function () {
                asking = false;
            }});
        });
        // Окно перешло на другой адрес: за него эта форма больше не отвечает.
        window.addEventListener("pagehide", function () {
            widget.off("beforeClose");
            widget.isAllowClose = true;
        });
    };

    var editors = function (each) {
        form.find(".CodeMirror").each(function () { this.CodeMirror && each(this.CodeMirror); });
    };

    var alertBox = function (text, conflict) {
        var box = form.find("[data-section-alert]").empty();
        box.prop("hidden", !text);
        if (!text) {
            return;
        }
        $("<p>").text(text).appendTo(box);
        if (conflict) {
            $("<p>").text("На сайте сейчас: " + conflict.who + ".").appendTo(box);
            $('<button type="button" class="sx-button sx-button--secondary sx-button--sm">Посмотреть, что изменили</button>').on("click", function () { openWindow(conflict.history); }).appendTo(box);
            $('<button type="button" class="sx-button sx-button--secondary sx-button--sm">Сохранить мой вариант</button>').on("click", function () {
                form.find("[name=revision]").val(conflict.revision);
                send("apply");
            }).appendTo(box);
            $("<small>").text("Чужая правка в любом случае останется в истории секции.").appendTo(box);
        }
        box[0].scrollIntoView({block: "nearest"});
    };

    var send = function (button) {
        if (saving) {
            return;
        }
        saving = true;
        editors(function (editor) { editor.save(); });
        var blocker = sx.block(form);
        alertBox("");
        var sent = content(false);
        postAsking(form.attr("action"), form.serialize()).done(function (answer) {
            saving = false;
            blocker.unblock();
            if (answer.cancelled) {
                return;
            }
            if (!answer.success) {
                alertBox(answer.message, answer.conflict);
                return;
            }
            saved = sent;
            notify("success", answer.message);
            sx.Window.openerWidgetTriggerEvent("model-update", {submitBtn: button});
            if (button === "save" && window.parent !== window) {
                return; // окно закроет тот, кто его открыл
            }
            form.attr("action", answer.save);
            form.find("[name=revision]").val(answer.revision);
            form.find("[name=code]").prop("readonly", true);
            var list = form.find("[data-section-warnings]").empty().prop("hidden", !answer.warnings.length);
            if (answer.warnings.length) {
                $("<b>").text("Сохранено. Что стоит поправить:").appendTo(list);
                $("<ul>").append($.map(answer.warnings, function (text) { return $("<li>").text(text); })).appendTo(list);
            }
        });
    };

    $(function () {
        sortable();
        form = $("#sx-section-form");
        if (!form.length) {
            return;
        }
        guard();
        form.on("submit", function (event) {
            event.preventDefault();
            var submitter = event.originalEvent && event.originalEvent.submitter;
            send(submitter ? submitter.value : "save");
        });
        form.on("click", "[data-section-tab]", function () {
            var name = $(this).data("section-tab");
            form.find("[data-section-tab]").attr("aria-selected", "false");
            $(this).attr("aria-selected", "true");
            form.find(".sx-section-form__pane").prop("hidden", true);
            $("#sx-pane-" + name).prop("hidden", false);
            editors(function (editor) { editor.refresh(); });
        });
        form.on("keydown", "[data-section-tab]", function (event) {
            if (event.key === "ArrowRight" || event.key === "ArrowLeft") {
                var tabs = form.find("[data-section-tab]");
                tabs.eq((tabs.index(this) + (event.key === "ArrowRight" ? 1 : tabs.length - 1)) % tabs.length).trigger("focus").trigger("click");
            }
        });
    });
})(window.sx, window.jQuery);
