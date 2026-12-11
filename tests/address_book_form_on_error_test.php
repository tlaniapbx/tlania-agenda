<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * AG-2 (validación de la beta.1): en «Nuevo Contacto», un error de validación (por ejemplo, solo el
 * Nombre) devolvía un formulario sin la fila Apellido ni los botones Contacto Privado/Público, porque
 * save_adress_book() no asignaba TYPE a la plantilla (new_adress_book.tpl muestra esas filas solo con
 * TYPE = external). El formulario devuelto debe ser el mismo de un contacto nuevo, con lo ya escrito.
 *
 * Se ejecutan las funciones reales de modules/address_book/index.php con dobles de paloForm, paloACL
 * y Smarty. Uso: php tests/address_book_form_on_error_test.php   (AGENDA_REPO=<copia> para otro árbol)
 * Termina con 1 cuando alguna verificación falla.
 */
error_reporting(E_ALL);
$repo = getenv('AGENDA_REPO') ? getenv('AGENDA_REPO') : dirname(__DIR__);
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}
function _tr($s) { return $s; }
function getParameter($k) {
    if (isset($_POST[$k])) return $_POST[$k];
    if (isset($_GET[$k])) return $_GET[$k];
    return NULL;
}
function agendaCsrfInput() { return ''; }

/* Código fuente de una función de nivel superior de $file (mismo enfoque que gui_fixes_test.php). */
function extract_function($file, $name)
{
    $tokens = token_get_all(file_get_contents($file));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != T_FUNCTION) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][1] !== $name) continue;
        $src = ''; $depth = 0; $opened = FALSE;
        for ($k = $i; $k < $n; $k++) {
            $t = $tokens[$k];
            $src .= is_array($t) ? $t[1] : $t;
            if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) {
                $depth++; $opened = TRUE;
            } elseif ($t === '}') {
                $depth--;
                if ($opened && $depth == 0) return $src;
            }
        }
    }
    return NULL;
}

/* Smarty de prueba: guarda las variables asignadas. */
class FakeSmarty {
    var $vars = array();
    function assign($k, $v = NULL) { $this->vars[$k] = $v; }
}
/* paloForm de prueba: valida los campos REQUIRED vacíos y registra lo que recibe fetchForm(). */
class paloForm {
    var $arrErroresValidacion = array();
    var $fields;
    static $fetched = NULL;
    function __construct($smarty, $fields) { $this->fields = $fields; }
    function validateForm($data) {
        foreach ($this->fields as $k => $f) {
            if (isset($f['REQUIRED']) && $f['REQUIRED'] == 'yes' && (!isset($data[$k]) || trim((string)$data[$k]) === ''))
                $this->arrErroresValidacion[$f['LABEL']] = 'required';
        }
        return count($this->arrErroresValidacion) == 0;
    }
    function fetchForm($tpl, $title, $data) {
        self::$fetched = array('tpl' => basename($tpl), 'data' => $data);
        return 'FORM';
    }
}
class paloACL {
    function __construct(&$pDB) {}
    function getIdUser($u) { return 1; }
    function isUserAdministratorGroup($u) { return TRUE; }
}

$index = "$repo/modules/address_book/index.php";
foreach (array('createFieldForm', 'agendaValidationErrorMessage', 'new_adress_book', 'save_adress_book') as $fn) {
    $src = extract_function($index, $fn);
    if ($src === NULL) { check(FALSE, "index.php defines $fn()"); exit(1); }
    eval($src);
}
$_SESSION = array('tlania_user' => 'admin');
$pDB = NULL; $pDB2 = NULL;

/* Envía «Nuevo Contacto» con $post y devuelve las variables de Smarty del formulario devuelto. */
function submit_new_contact($post)
{
    global $pDB, $pDB2;
    $_GET = array(); $_POST = $post;
    paloForm::$fetched = NULL;
    $smarty = new FakeSmarty();
    save_adress_book($smarty, 'address_book', '/tpl', $pDB, $pDB2, array(), NULL, NULL);
    return $smarty->vars;
}

// AG-2: solo Nombre (y correo); el formulario vuelve como el de un contacto nuevo
$post = array('type' => 'external', 'name' => 'RA-Contacto', 'last_name' => '', 'work_phone' => '',
    'email' => 'ra@example.com', 'address_book_options' => 'new_contact', 'address_book_status' => 'isPrivate', 'save' => 'Save');
$v = submit_new_contact($post);
check(isset($v['mb_message']) && strpos($v['mb_message'], 'Last Name') !== FALSE,
    'AG-2: the validation error names the missing Last Name');
check(isset($v['TYPE']) && $v['TYPE'] === 'external',
    'AG-2: the returned form keeps TYPE=external (Last Name row and Private/Public buttons)');
check(isset($v['check_isPrivate']) && $v['check_isPrivate'] === 'checked'
    && (!isset($v['check_isPublic']) || $v['check_isPublic'] === ''),
    'AG-2: the returned form keeps Private Contact selected');
check(isset($v['ShowImg']) && $v['ShowImg'] == 0, 'AG-2: the returned form of a new contact shows no photo');
check(is_array(paloForm::$fetched) && paloForm::$fetched['tpl'] === 'new_adress_book.tpl'
    && paloForm::$fetched['data']['name'] === 'RA-Contacto' && paloForm::$fetched['data']['email'] === 'ra@example.com',
    'AG-2: the returned form keeps what was typed');

// AG-2: si eligió Contacto Público, el formulario devuelto lo conserva
$post['address_book_status'] = 'isPublic';
$v = submit_new_contact($post);
check(isset($v['check_isPublic']) && $v['check_isPublic'] === 'checked'
    && (!isset($v['check_isPrivate']) || $v['check_isPrivate'] === ''),
    'AG-2: the returned form keeps Public Contact selected');

// Comportamiento previo: «Nuevo Contacto» sin envío abre como contacto externo y privado
$_GET = array(); $_POST = array();
$smarty = new FakeSmarty();
new_adress_book($smarty, 'address_book', '/tpl', $pDB, $pDB2, array(), NULL, NULL);
$v = $smarty->vars;
check(isset($v['TYPE']) && $v['TYPE'] === 'external' && isset($v['check_isPrivate']) && $v['check_isPrivate'] === 'checked'
    && (!isset($v['check_isPublic']) || $v['check_isPublic'] === '') && isset($v['check_new_contact']),
    'new contact form still opens as an external, private contact');

// La plantilla muestra Apellido y los botones Privado/Público solo con TYPE = external
$tpl = file_get_contents("$repo/modules/address_book/themes/default/new_adress_book.tpl");
check(preg_match('/\{if \$TYPE eq \'external\'\}\s*<tr[^>]*>\s*<td[^>]*><b>\{\$last_name\.LABEL\}/', $tpl) === 1
    && strpos($tpl, 'name="address_book_status" id="isPublic"') !== FALSE,
    'template shows Last Name and the Private/Public buttons for TYPE=external');

exit($fails ? 1 : 0);
