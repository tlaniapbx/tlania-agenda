#!/bin/bash
# shellcheck disable=SC2016,SC2034,SC2317  # check() evalúa el texto de su condición (y las variables y funciones que nombra) más tarde, con eval
# .deb construido de tlania-agenda: campos de control, contenido, modos y
# scripts de mantenedor leídos con dpkg-deb desde el propio paquete (sin analizar el spec), y después las
# verificaciones estáticas de las fuentes de los módulos.
# Paquetes: $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh). Falla, nunca omite, cuando no está definido.
#   TLANIA_DEB_DIR=<directorio con el .deb> bash tests/packaging_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

P=tlania-agenda
AB=$top/modules/address_book
CAL=$top/modules/calendar
[ -n "${TLANIA_DEB_DIR:-}" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
deb=$TLANIA_DEB_DIR/${P}_${ver}_all.deb
[ -f "$deb" ] || { bad "built package $(basename "$deb") in $TLANIA_DEB_DIR"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
dpkg-deb -c "$deb" | awk '{ print $1, $2, $6 }' | sed 's| \./| /|' > "$T/list"
dpkg-deb -e "$deb" "$T/ctl"
dpkg-deb -x "$deb" "$T/root"
has()   { awk '{ print $3 }' "$T/list" | grep -qx "$1"; }
field() { dpkg-deb -f "$deb" "$1"; }
inst=/usr/share/tlania/module_installer/$P

# --- campos de control ---
check "version continues the RPM line (5.0.0-13 -> 5.0.0.14 or later)" 'dpkg --compare-versions "$ver" ge 5.0.0.14'
check "changelog distribution trixie" '[ "$(dpkg-parsechangelog -l "$top/debian/changelog" -S Distribution)" = trixie ]'
check "source format 3.0 (native)" '[ "$(cat "$top/debian/source/format")" = "3.0 (native)" ]'
check "Architecture: all" '[ "$(field Architecture)" = all ]'
check "Section: web" '[ "$(field Section)" = web ]'
dep=$(field Depends); rec=$(field Recommends)
for p in tlania-framework tlania-config-helpers tlaniapbx php8.4-gd php8.4-sqlite3; do
    check "Depends names $p" 'tr "," "\n" <<< "$dep" | grep -qE "^ *$p( |\$)"'
done
check "tlania-framework constraint on the first .deb version (>= 5.0.0.30)" 'grep -q "tlania-framework (>= 5.0.0.30)" <<< "$dep"'
for p in tlania-piper tlania-piper-voices-es-mx sox postfix php8.4-soap php8.4-mbstring php8.4-curl; do
    check "Recommends names $p" 'tr "," "\n" <<< "$rec" | grep -qE "^ *$p( |\$)"'
done
check "festival and PHPMailer are not dependencies" '! { field Depends; field Recommends; } | grep -qiE "festival|phpmailer"'
check "R3: no Provides/Replaces/Breaks/Conflicts" '[ -z "$(for f in Provides Replaces Breaks Conflicts; do field $f; done)" ]'
check "R3: no relation names issabel or elastix" '! { field Depends; field Recommends; field Suggests; } | grep -qiE "issabel|elastix"'

# --- contenido ---
check "ships the address_book and calendar modules" 'has /var/www/html/modules/address_book/index.php && has /var/www/html/modules/calendar/index.php'
check "installer directory without version: menu.xml, module.conf, setup/db/db.info" \
    'has "$inst/menu.xml" && has "$inst/module.conf" && has "$inst/setup/db/db.info"'
check "no installer.php shipped (installer=none)" '! awk "{print \$3}" "$T/list" | grep -q "installer\.php$"'
mc=$T/root$inst/module.conf
check "module.conf: menu_remove=agenda" 'grep -qx "menu_remove=agenda" "$mc"'
check "module.conf: db=setup/db" 'grep -qx "db=setup/db" "$mc"'
check "module.conf: installer=none" 'grep -qx "installer=none" "$mc"'
check "picture directory is not in the archive (tmpfiles.d creates it)" '! has /var/www/address_book_images/'
check "tmpfiles.d: /var/www/address_book_images 0755 asterisk" \
    'grep -Eq "^d /var/www/address_book_images 0755 asterisk asterisk" "$T/root/usr/lib/tmpfiles.d/$P.conf"'
check "R9: nothing under /usr/local, /tftpboot or /etc/init.d" '! awk "{print \$3}" "$T/list" | grep -qE "^/(usr/local|tftpboot|etc/init\.d)(/|$)"'
check "every file root:root in the archive (R7)" '! awk "\$2 != \"root/root\"" "$T/list" | grep -q .'
check "no world-writable file" '! awk "\$1 ~ /^-.......w/" "$T/list" | grep -q .'
check "no executable file (modules and installer data are data)" '! awk "\$1 ~ /^-..x/" "$T/list" | grep -q .'
check "no conffile" '[ ! -s "$T/ctl/conffiles" ]'
check "copyright: DEP-5 with the bundled FullCalendar and datetimepicker" \
    'grep -q "^Format: https://www.debian.org/doc/packaging-manuals/copyright-format/1.0/" "$T/root/usr/share/doc/$P/copyright" && grep -q "fullcalendar.js" "$T/root/usr/share/doc/$P/copyright" && grep -q "bootstrap-datetimepicker.min.js" "$T/root/usr/share/doc/$P/copyright"'

# --- scripts de mantenedor ---
check "no own postinst action beyond debhelper (no preinst)" '[ ! -e "$T/ctl/preinst" ]'
for s in postinst prerm postrm; do
    [ -f "$T/ctl/$s" ] || continue
    check "$s: shellcheck -s sh clean" 'shellcheck -s sh "$T/ctl/$s"'
    check "$s: never runs the menu/DB tools (R5)" '! grep -qE "tlania-(menumerge|menuremove|dbprocess)|installer\.php" "$T/ctl/$s"'
done
check "postrm handles every case of \$1 (R4)" \
    'grep -q "remove|upgrade|failed-upgrade|abort-install|abort-upgrade|disappear)" "$T/ctl/postrm"'
check "postrm purge files the purge request and activates the trigger" \
    'grep -q "$P.purge" "$T/ctl/postrm" && grep -q "dpkg-trigger --no-await /usr/share/tlania/module_installer" "$T/ctl/postrm"'
check "postrm purge removes the picture directory only with rmdir (pictures are user data)" \
    'grep -q "rmdir /var/www/address_book_images" "$T/ctl/postrm" && ! grep -qE "rm -[a-z]*r[a-z]* .*address_book_images" "$T/ctl/postrm"'
# purga de postrm ejecutada sobre una raíz simulada: un directorio de imágenes vacío se elimina, uno no vacío permanece
fake() { # <con imagen: 0|1> -> imprime "kept" o "gone"
    local r=$T/fake$1; mkdir -p "$r/var/www/address_book_images" "$r/var/lib/tlania/modules"
    [ "$1" = 1 ] && : > "$r/var/www/address_book_images/1.png"
    sed -e "s|/var/www/address_book_images|$r/var/www/address_book_images|g" \
        -e "s|/var/lib/tlania/modules|$r/var/lib/tlania/modules|g" \
        -e 's|command -v dpkg-trigger|false|' "$T/ctl/postrm" > "$r/postrm"
    sh "$r/postrm" purge 2>/dev/null || { echo error; return; }
    [ -f "$r/var/lib/tlania/modules/$P.purge" ] || { echo norequest; return; }
    if [ -d "$r/var/www/address_book_images" ]; then echo kept; else echo gone; fi
}
check "postrm purge: empty picture directory removed, purge request written" '[ "$(fake 0)" = gone ]'
check "postrm purge: picture directory with a picture kept" '[ "$(fake 1)" = kept ]'
# Audios de los recordatorios del calendario (Piper, CALENDAR_TTS_SOUNDS): se generan en tiempo de ejecución y
# se pueden reconstruir; la purga los elimina con su carpeta, la remoción y la actualización los conservan.
fakesounds() { # <acción de postrm> [link] -> imprime "kept", "gone" o "error"
    local r=$T/sounds-$1-${2:-dir} s
    s=$r/var/lib/asterisk/sounds/tlania-calendar
    mkdir -p "$r/var/lib/asterisk/sounds" "$r/var/lib/tlania/modules" "$r/elsewhere"
    : > "$r/elsewhere/keep.wav"
    if [ "${2:-}" = link ]; then ln -s "$r/elsewhere" "$s"; else mkdir "$s" && : > "$s/reminder-0123456789abcdef.wav" && : > "$s/.lock"; fi
    sed -e "s|/var/lib/asterisk/sounds/tlania-calendar|$s|g" \
        -e "s|/var/www/address_book_images|$r/var/www/address_book_images|g" \
        -e "s|/var/lib/tlania/modules|$r/var/lib/tlania/modules|g" \
        -e 's|command -v dpkg-trigger|false|' "$T/ctl/postrm" > "$r/postrm"
    sh "$r/postrm" "$1" 2>/dev/null || { echo error; return; }
    [ -f "$r/elsewhere/keep.wav" ] || { echo error; return; }
    if [ -e "$s" ] || [ -L "$s" ]; then echo kept; else echo gone; fi
}
check "postrm purge: calendar reminder audio directory removed" '[ "$(fakesounds purge)" = gone ]'
check "postrm remove and upgrade: calendar reminder audio directory kept" \
    '[ "$(fakesounds remove)" = kept ] && [ "$(fakesounds upgrade)" = kept ]'
check "postrm purge: a link at the audio directory is not followed" '[ "$(fakesounds purge link)" = kept ]'

# --- menu.xml ---
check "menu.xml: well-formed" 'php -r "exit(simplexml_load_file(\$argv[1]) === false ? 1 : 0);" "$top/menu.xml"'

# --- fuentes de los módulos ---
check "module: no PHP4-style constructors" '! grep -Eq "function[[:space:]]+(core_AddressBook|core_Calendar|SOAP_AddressBook|SOAP_Calendar)[[:space:]]*\(" "$AB/libs/core.class.php" "$CAL/libs/core.class.php" "$AB/scenarios/SOAP_AddressBook.class.php" "$CAL/scenarios/SOAP_Calendar.class.php"'
check "module: no PHPMailer" '! grep -rEq "class\.phpmailer|new PHPMailer" "$top/modules"'
check "module: no shell execution (exec, system, passthru, shell_exec, popen)" \
    '! grep -rEq "(^|[^a-zA-Z_>:])(exec|system|passthru|shell_exec|popen)[[:space:]]*\(" --include=*.php "$top/modules"'
check "module: no asterisk -rx" '! grep -rq "asterisk -rx" --include=*.php "$top/modules"'
check "module: no /sbin/service" '! grep -rq "/sbin/service" --include=*.php "$top/modules"'
check "module: no AMPMGRPASS (AMI secret from tlania.conf)" '! grep -rq AMPMGRPASS --include=*.php "$top/modules"'
check "module: no \${} string interpolation" '! grep -rEq "\"[^\"]*\\\$\{[a-z_]" --include=*.php "$top/modules"'
check "calendar js: previewtts is not sent by GET" '! grep -Eq "\\\$\.get\([^)]*previewtts" "$CAL/themes/default/js/javascript.js"'
check "calendar js: X-CSRF-Token header on changes" 'grep -q X-CSRF-Token "$CAL/themes/default/js/javascript.js"'
check "address book js: token sent with call and transfer" 'grep -q agenda_csrf "$AB/themes/default/js/javascript.js"'
check "address book: no inline onclick with contact ids" '! grep -q "onclick='"'"'callContact" "$AB/index.php"'
check "ical: SUMMARY escaped" 'grep -q "SUMMARY:{\$event->ical_title}" "$CAL/themes/default/icalout.tpl"'
while IFS= read -r f; do
    check "php -l ${f#"$top"/}" 'php -l "$f"'
done < <(find "$top/modules" "$top/setup" "$top/tests" \( -name '*.php' -o -name '*.lang' \) 2>/dev/null | sort)
finish
