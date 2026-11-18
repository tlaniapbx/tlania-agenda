<?php
/*
 * Regressions found by the functional GUI run of the address book on
 * EL10 / PHP 8.5: deleting a contact warned "Trying to access array offset on
 * true", and a picture smaller than the 48x48 thumbnail left no thumbnail
 * (the rename after the INSERT warned and the list showed no photo).
 *
 * Usage: php tests/gui_fixes_test.php   (AGENDA_REPO=<checkout> to test another tree)
 * Exits 1 when any check fails. Scratch files go to a temp dir removed at exit.
 */
error_reporting(E_ALL);
$msgs = array();
set_error_handler(function ($no, $str, $file, $line) {
    $GLOBALS['msgs'][] = "$str at ".basename($file).":$line";
    return TRUE;
});
$repo = getenv('AGENDA_REPO') ? getenv('AGENDA_REPO') : dirname(__DIR__);
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}
function _tr($s) { return $s; }

/* Source of a top-level function of $file (same approach as agenda_test.php). */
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

class GuiFakeDB {
    var $errMsg = '';
    function genQuery($q, $p = NULL) { return TRUE; }
}

// deleteContact(): no warning, TRUE on success
require_once "$repo/modules/address_book/libs/paloSantoAdressBook.class.php";
$ab = new paloAdressBook(new GuiFakeDB());
$msgs = array();
$r = $ab->deleteContact(5, 1);
check($r === TRUE && count($msgs) == 0, 'deleteContact returns TRUE without PHP warnings'.(count($msgs) ? ': '.implode('; ', $msgs) : ''));

// redimensionarImagen(): a small picture still gets its thumbnail file
if (!function_exists('imagecreatetruecolor')) {
    echo "SKIP: php-gd not available\n";
} else {
    eval(extract_function("$repo/modules/address_book/index.php", 'redimensionarImagen'));
    $tmp = sys_get_temp_dir().'/agenda-gui-'.getmypid();
    @mkdir($tmp, 0700);
    register_shutdown_function(function () use ($tmp) { array_map('unlink', glob("$tmp/*")); @rmdir($tmp); });
    $img = imagecreatetruecolor(10, 10);
    imagepng($img, "$tmp/small.png");
    $img = imagecreatetruecolor(300, 150);
    imagepng($img, "$tmp/big.png");
    $msgs = array();
    check(redimensionarImagen("$tmp/small.png", "$tmp/small_Thumbnail.png", 48, 48) && is_file("$tmp/small_Thumbnail.png"),
        'small picture: thumbnail file is created');
    $s = getimagesize("$tmp/small_Thumbnail.png");
    check(is_array($s) && $s[0] == 10 && $s[1] == 10, 'small picture: thumbnail is not enlarged');
    check(redimensionarImagen("$tmp/small.png", "$tmp/small.png", 280, 200) && is_file("$tmp/small.png"),
        'small picture resized in place stays as is');
    check(redimensionarImagen("$tmp/big.png", "$tmp/big_Thumbnail.png", 48, 48), 'large picture: thumbnail created');
    $s = getimagesize("$tmp/big_Thumbnail.png");
    check(is_array($s) && $s[0] == 48 && $s[1] == 24, 'large picture: thumbnail scaled to 48 wide');
    check(count($msgs) == 0, 'no PHP warnings while resizing'.(count($msgs) ? ': '.implode('; ', $msgs) : ''));
}

// searchCalendarContacts(): paloACL takes its DB by reference; passing
// "new paloDB()" directly raised "Only variables should be passed by reference"
class paloDB { var $errMsg = ''; function __construct($dsn) {} function fetchTable($q, $a = FALSE, $p = array()) { return array(); } }
class paloACL { function __construct(&$pDB) {} function getIdUser($u) { return 1; } }
$arrConf = array('issabel_dsn' => array('acl' => 'sqlite3:////x/acl.db'), 'dsn_conn_database3' => 'sqlite3:////x/ab.db');
eval(extract_function("$repo/modules/calendar/libs/calendarutils.lib.php", 'searchCalendarContacts'));
$msgs = array();
$r = searchCalendarContacts('gui', 'admin');
check($r === array() && count($msgs) == 0, 'searchCalendarContacts raises no PHP notice'.(count($msgs) ? ': '.implode('; ', $msgs) : ''));

exit($fails > 0 ? 1 : 0);
