<?php
/**
 * Окно секции в настоящем браузере: несохранённая правка и вопрос перед скрытием. Список поломок sections.js и запуск — вручную:
 * стенд с example.php, вход редактором по адресу из него с добавкой &stand-js= , затем на вкладке «Секции» выполнить /assets/browser-window.js и
 * sxWindowAll(true, ['', 'close', …], window.results = {}); около полуминуты на имя. Пустое имя — целый скрипт, каждая поломка обязана дать сбой.
 */
return [
    'close' => ['widget.isAllowClose = !isUnsaved();', 'widget.isAllowClose = true;'],
    'leave' => ["event.preventDefault();\n                event.returnValue = \"\";", ''],
    'always' => ['return !leaving && content(false) !== saved;', 'return !leaving;'],
    'editors' => ['editor && editor.CodeMirror ? editor.CodeMirror.getValue() : this.value', 'this.value'],
    'checkbox' => ['initial ? this.defaultChecked : this.checked', 'true'],
    'saved' => ["            saved = sent;\n", ''],
    'refused' => ["        var sent = content(false);\n", "        var sent = saved = content(false);\n"],
    'twice' => ['if (widget.isAllowClose || asking) {', 'if (widget.isAllowClose) {'],
    'discard' => ["                leaving = true;\n", ''],
    'question' => ['if (!answer.question) {', "if (answer.question) {\n                return post(url, typeof data === \"string\" ? data + \"&sure=1\" : \$.extend({}, data, {sure: 1}));\n            }\n            if (true) {"],
];
