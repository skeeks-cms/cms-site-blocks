<?php
/** Намеренные поломки меток карточки: одно поле вместо всех. */
$E = 'shop:models/ShopCmsContentElement.php';

return [
    'метки: поле любого раздела' => [$E, '(!$trees || in_array((int)$this->tree_id, array_map(\'intval\', $trees), true))', 'true', 'labels', 'labels.known'],
    'метки: поле без разделов потеряно' => [$E, '(!$trees || in_array(', '(in_array(', 'labels', 'labels.same'],
    'метки: из двух одинаковых — первое' => [$E, 'count($found) > 1 ? false : ($found ? $found[0] : null)', '$found ? $found[0] : null', 'labels', 'labels.same'],
    'метки: регистр кода не важен' => [$E, '$property->code === $code && ', '', 'labels', 'labels.queries'],
    'метки: поле чужого сайта' => [$E, "if (\$this->cms_site_id) {\n                \$query", "if (false) {\n                \$query", 'labels', 'labels.same'],
    'метки: поле другого содержимого' => [$E, "'card2contents.cms_content_id' => \$this->content_id, ", '', 'labels', 'labels.same'],
    'метки: описания читаются по разделам' => [$E, '$this->_cardProperties === null ? false : $this->cardProperty($code)', 'false', 'labels', 'labels.queries'],
    'метки: урезанный список достаётся карточке' => [$E, '$only = clone $this;', '$only = $this;', 'labels', 'labels.clean'],
];
