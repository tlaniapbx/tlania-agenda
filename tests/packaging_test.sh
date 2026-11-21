#!/bin/bash
# Comprobaciones estáticas de empaquetado y fuentes de tlania-agenda en EL10 (AlmaLinux 10,
# dnf, PHP 8.5, Asterisk 24).
# Uso: bash tests/packaging_test.sh   (desde cualquier lugar; termina con 1 ante cualquier FAIL)
#        AGENDA_REPO=<otra copia> bash tests/packaging_test.sh
set -u

REPO=${AGENDA_REPO:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}
SPEC=$REPO/tlania-agenda.spec
AB=$REPO/modules/address_book
CAL=$REPO/modules/calendar

fails=0
pass() { echo "PASS: $*"; }
fail() { echo "FAIL: $*"; fails=$((fails + 1)); }
# check "description" command...: PASS cuando el comando tiene éxito
check() { local d=$1; shift; if "$@" >/dev/null 2>&1; then pass "$d"; else fail "$d"; fi; }
# refute "description" command...: PASS cuando el comando falla (patrón ausente)
refute() { local d=$1; shift; if "$@" >/dev/null 2>&1; then fail "$d"; else pass "$d"; fi; }

# Spec sin %changelog (el historial puede mencionar cosas eliminadas).
BODY=$(sed '/^%changelog/,$d' "$SPEC")
# Solo scriptlets (%pre, %post, %preun, ...), hasta %files.
SCRIPTS=$(sed -n '/^%\(pre\|post\|preun\|postun\)\b/,/^%files/p' "$SPEC")
# Solo la sección %files.
FILES=$(sed -n '/^%files/,/^%changelog/p' "$SPEC")

# --- spec: dependencias ---
refute "spec: no php-PHPMailer (not packaged for EL10)" grep -Eiq '^Requires(\([a-z,]+\))?:.*PHPMailer' <<<"$BODY"
refute "spec: festival is not a hard dependency" grep -Eq '^Requires(\([a-z,]+\))?:[[:space:]]*festival' <<<"$BODY"
check "spec: flite recommended (festival is not in EL10)" grep -Eq '^Recommends:[[:space:]]*flite' <<<"$BODY"
refute "spec: no file requires on /bin or /sbin paths" \
    grep -Eq '^(Requires|Requires\([a-z,]+\)):[[:space:]]*/(s?bin)/' <<<"$BODY"
check "spec: requires tlania-framework >= 5.0.0-11" \
    grep -Eq '^Requires:[[:space:]]*tlania-framework[[:space:]]*>=[[:space:]]*5\.0\.0-11' <<<"$BODY"
check "spec: %post requires tlania-framework (menumerge, dbprocess)" \
    grep -Eq '^Requires\(post\):[[:space:]]*tlania-framework' <<<"$BODY"
check "spec: requires tlaniaPBX (AGI_AsteriskManager)" grep -Eq '^Requires:[[:space:]]*tlaniaPBX' <<<"$BODY"
check "spec: requires php-gd (contact pictures)" grep -Eq '^Requires:[[:space:]]*php-gd' <<<"$BODY"
check "spec: requires php-pdo (SQLite)" grep -Eq '^Requires:[[:space:]]*php-pdo' <<<"$BODY"
check "spec: a sendmail provider is recommended" grep -Eq '^Recommends:[[:space:]]*postfix' <<<"$BODY"
refute "spec: no BuildRoot tag" grep -Eq '^BuildRoot:' <<<"$BODY"

# --- spec: scriptlets ---
refute "spec: no /tmp/ paths" grep -q '/tmp/' <<<"$BODY"
refute "spec: no /tmp/new_module" grep -q 'new_module' <<<"$BODY"
refute "spec: no installer.php run as root" grep -q 'installer\.php' <<<"$SCRIPTS"
refute "spec: no backtick command substitution in scriptlets" grep -q '`' <<<"$SCRIPTS"
refute "spec: no chown in scriptlets" grep -Eq '(^|[[:space:]])chown[[:space:]]' <<<"$SCRIPTS"
refute "spec: no unescaped rpm query tags in scriptlets" grep -Eq "[^%]%\{(VERSION|RELEASE|NAME)\}" <<<"$SCRIPTS"
check "spec: escaped rpm query format" grep -Fq -e "--queryformat='%%{VERSION}-%%{RELEASE}'" <<<"$SCRIPTS"
check "spec: %post runs tlania-menumerge on menu.xml" grep -Eq 'tlania-menumerge "\$pathModule/menu.xml"' <<<"$SCRIPTS"
check "spec: %post installs and updates the databases" grep -Eq 'tlania-dbprocess "update" "\$pathModule/setup/db" "\$preversion"' <<<"$SCRIPTS"
check "spec: %preun removes the menus only on erase" grep -Eq 'tlania-menuremove "%\{modname\}"' <<<"$SCRIPTS"
check "spec: release bumped with a changelog entry" grep -Eq '^\* .* - 5\.0\.0-4$' "$SPEC"
# D5: the renamed package replaces the package of the old name on upgrade
check "spec: Release 13" grep -Eq '^Release:[[:space:]]*13$' <<<"$BODY"
check "spec: Obsoletes issabel-agenda < %{version}-%{release}" grep -Eqx 'Obsoletes:[[:space:]]*issabel-agenda < %\{version\}-%\{release\}' <<<"$BODY"
check "spec: Provides issabel-agenda = %{version}-%{release}" grep -Eqx 'Provides:[[:space:]]*issabel-agenda = %\{version\}-%\{release\}' <<<"$BODY"
check "spec: changelog entry for 5.0.0-13" grep -Eq '^\* Sat Nov 21 2026 .* - 5\.0\.0-13$' "$SPEC"
check "spec: changelog rename entry text" \
    grep -Fqx -- "- Renamed from $(sed -n 's/^Obsoletes:[[:space:]]*\([^ ]*\) <.*/\1/p' <<<"$BODY"); part of Tlania 0.1.0 alpha." "$SPEC"

# --- spec: %files ---
refute "%files: does not claim /var/www/html/*" grep -Eq '^(%\{_localstatedir\}|/var)/www/html/\*' <<<"$FILES"
refute "%files: no module_installer/* glob" grep -Eq '^/usr/share/tlania/module_installer/\*' <<<"$FILES"
check "%files: owns the address_book module" grep -Eq '^/var/www/html/modules/address_book$' <<<"$FILES"
check "%files: owns the calendar module" grep -Eq '^/var/www/html/modules/calendar$' <<<"$FILES"
check "%files: picture directory owned by asterisk" \
    grep -Eq '^%dir %attr\(0755, *asterisk, *asterisk\) /var/www/address_book_images$' <<<"$FILES"
check "%files: owns its module_installer directory only" \
    grep -Eq '^/usr/share/tlania/module_installer/%\{name\}-%\{version\}-%\{release\}$' <<<"$FILES"
check "%install: creates the picture directory" grep -Eq '^mkdir -p %\{buildroot\}/var/www/address_book_images$' <<<"$BODY"
refute "setup: no installer.php left" test -e "$REPO/setup/installer.php"

# --- menu.xml ---
check "menu.xml: well-formed" php -r 'exit(simplexml_load_file($argv[1]) === false ? 1 : 0);' "$REPO/menu.xml"

# --- módulos fuente ---
refute "module: no PHP4-style constructors" grep -Eq 'function[[:space:]]+(core_AddressBook|core_Calendar|SOAP_AddressBook|SOAP_Calendar)[[:space:]]*\(' \
    "$AB/libs/core.class.php" "$CAL/libs/core.class.php" \
    "$AB/scenarios/SOAP_AddressBook.class.php" "$CAL/scenarios/SOAP_Calendar.class.php"
refute "module: no PHPMailer" grep -rEq "class\.phpmailer|new PHPMailer" "$REPO/modules"
refute "module: no shell execution (exec, system, passthru, shell_exec, popen, backticks)" \
    grep -rEq '(^|[^a-zA-Z_>:])(exec|system|passthru|shell_exec|popen)[[:space:]]*\(' --include=*.php "$REPO/modules"
refute "module: no asterisk -rx" grep -rq 'asterisk -rx' --include=*.php "$REPO/modules"
refute "module: no /sbin/service" grep -rq '/sbin/service' --include=*.php "$REPO/modules"
refute "module: no AMPMGRPASS (AMI secret from tlania.conf)" grep -rq 'AMPMGRPASS' --include=*.php "$REPO/modules"
refute "module: no \${} string interpolation" grep -rEq '"[^"]*\$\{[a-z_]' --include=*.php "$REPO/modules"
refute "calendar js: previewtts is not sent by GET" grep -Eq "\\\$\.get\([^)]*previewtts" "$CAL/themes/default/js/javascript.js"
check "calendar js: X-CSRF-Token header on changes" grep -q 'X-CSRF-Token' "$CAL/themes/default/js/javascript.js"
check "address book js: token sent with call and transfer" grep -q 'agenda_csrf' "$AB/themes/default/js/javascript.js"
refute "address book: no inline onclick with contact ids" grep -q "onclick='callContact" "$AB/index.php"
check "ical: SUMMARY escaped" grep -q 'SUMMARY:{$event->ical_title}' "$CAL/themes/default/icalout.tpl"

for f in $(find "$REPO/modules" "$REPO/setup" "$REPO/tests" -name '*.php' -o -name '*.lang' 2>/dev/null); do
    check "php -l ${f#"$REPO"/}" php -l "$f"
done
for f in "$AB/themes/default/js/javascript.js" "$CAL/themes/default/js/javascript.js"; do
    if command -v node >/dev/null 2>&1; then check "node --check ${f#"$REPO"/}" node --check "$f"; fi
done

# %pre guarda la versión anterior sin salto de línea (rpm --queryformat);
# "read -r preversion < file || preversion=''" la perdía y cada actualización de base de
# datos se omitía silenciosamente en las actualizaciones RPM (encontrado en un servidor real).
pv_line=$(grep -E '^[^#]*preversion=.*preversion_%\{modname\}\.info' "$SPEC" | head -1)
pv_dir=$(mktemp -d); printf '5.0.0-7' > "$pv_dir/preversion_m.info"
pv=$(pathModule="$pv_dir"; eval "${pv_line//%\{modname\}/m}" 2>/dev/null; echo "$preversion"); rm -rf "$pv_dir"
check "spec %post: reads the previous version written without newline (got '$pv')" test "$pv" = "5.0.0-7"

if [ "$fails" -eq 0 ]; then echo "ALL PASS"; else echo "$fails FAILED"; fi
[ "$fails" -eq 0 ]
