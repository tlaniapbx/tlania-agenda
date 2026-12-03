#!/bin/bash
# Tlania PBX
# Open Source IP Telephony and Unified Communications
# https://github.com/tlaniapbx
# Based on Issabel 5
#
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 2 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2016,SC2034,SC2317  # check() evalúa el texto de su condición más tarde, con eval (ahí se leen las variables)
# Instalación, actualización, remoción, reinstalación y purga del .deb de tlania-agenda en un sistema Debian 13
# iniciado (systemd como PID 1, root, apt con acceso a un espejo de Debian).
#
#   TLANIA_DEB_DIR=<directorio con los archivos .deb> tests/deb_lifecycle_test.sh
#
# Destructiva para el sistema donde se ejecuta: ejecútela solo en un contenedor desechable iniciado desde
# tlania/base:deb13-clean (listada en .github/ci/skip: el contenedor de CI no tiene systemd como PID 1).
# tlania-framework y tlania-config-helpers provienen de $TLANIA_DEB_DIR/siblings cuando no están
# instalados; tlaniapbx, cuando no está instalado ni en $TLANIA_DEB_DIR, se sustituye por un
# paquete vacío de sustitución construido aquí (el procesamiento de módulos no lo necesita). Verifica, con un
# evento de calendario, un contacto y una imagen de contacto sembrados:
# - instalación: el procesamiento de módulos del framework aplica el módulo (menús, address_book.db, calendar.db,
#   registro); /var/www/address_book_images asterisk 0755 (tmpfiles.d);
# - actualización (el mismo .deb reinstalado, la ruta de código de actualización) conserva los datos sembrados;
# - remoción: los menús desaparecen, las bases de datos y las imágenes se conservan, el registro queda "removed";
# - reinstalación: la fase actualiza (nunca instala sobre las bases de datos conservadas), los datos quedan intactos;
# - purga: las bases de datos y el registro desaparecen, el directorio de imágenes se conserva mientras contenga una imagen;
#   una segunda purga con el directorio de imágenes vacío lo elimina.
set -u
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; return 1; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

P=tlania-agenda
[ "$(id -u)" = 0 ] || { bad "runs as root"; finish; }
[ -d /run/systemd/system ] || { bad "systemd is PID 1"; finish; }
D=${TLANIA_DEB_DIR:-}
[ -n "$D" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
deb=""
for f in "$D"/${P}_*_all.deb; do [ -f "$f" ] && deb=$f; done
[ -f "$deb" ] || { bad "built package $P in $D"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
export DEBIAN_FRONTEND=noninteractive
DB=/var/www/db
IMG=/var/www/address_book_images
REC=/var/lib/tlania/modules/$P.version
SLOG=/var/log/tlania/module-sync.log
menus() { sqlite3 $DB/menu.db "select count(*) from menu where id in ('agenda','calendar','address_book')"; }
event() { sqlite3 $DB/calendar.db "select count(*) from events where subject='lifecycle-seed'"; }
contact() { sqlite3 $DB/address_book.db "select count(*) from contact where name='lifecycle-seed'"; }

# paquetes de sustitución para los paquetes de Tlania que esta prueba no ejercita
stub() { # <paquete> <versión>
    dpkg-query -W -f='${Status}' "$1" 2>/dev/null | grep -q 'ok installed' && return 0
    ls "$D/$1"_*.deb "$D/siblings/$1"_*.deb >/dev/null 2>&1 && return 0
    mkdir -p "$T/stub-$1/DEBIAN"
    printf 'Package: %s\nVersion: %s\nArchitecture: all\nMaintainer: test <test@localhost>\nDescription: stand-in for the lifecycle test of %s\n' \
        "$1" "$2" "$P" > "$T/stub-$1/DEBIAN/control"
    dpkg-deb --build "$T/stub-$1" "$T/$1_$2_all.deb" >/dev/null && echo "$T/$1_$2_all.deb"
}
extra=""
f=$(stub tlaniapbx 2.12.0.27) && extra="$extra $f"
sibs=""
for f in "$D"/siblings/tlania-config-helpers_*.deb "$D"/siblings/tlania-framework_*.deb "$D"/siblings/tlaniapbx_*.deb; do
    [ -f "$f" ] && sibs="$sibs $f"
done

# --- instalación ---
apt-get -qq update > "$T/update.log" 2>&1 || true
apt-get -y -q install $sibs $extra "$deb" > "$T/install.log" 2>&1; rc=$?
check "apt-get install resolves every dependency (rc=$rc)" '[ $rc = 0 ]'
[ $rc = 0 ] || { tail -20 "$T/install.log"; finish; }
check "$P installed" '[ "$(dpkg-query -W -f="\${db:Status-Status}" $P)" = installed ]'
check "module record = installed version" '[ "$(cat $REC)" = "$(dpkg-query -W -f="\${Version}" $P)" ]'
check "agenda menus merged (agenda, calendar, address_book)" '[ "$(menus)" = 3 ]'
check "address_book.db and calendar.db created by the pass" '[ -s $DB/address_book.db ] && [ -s $DB/calendar.db ]'
check "picture directory asterisk:asterisk 0755 (tmpfiles.d)" '[ "$(stat -c "%U:%G %a" $IMG)" = "asterisk:asterisk 755" ]'
check "tlania-module-sync --check exits 0" 'tlania-module-sync --check'

# datos de usuario sembrados: un evento de calendario, un contacto y su imagen (escritos como el usuario web)
sqlite3 $DB/calendar.db "insert into events (uid, subject) values (1, 'lifecycle-seed')"
sqlite3 $DB/address_book.db "insert into contact (name, iduser) values ('lifecycle-seed', 1)"
runuser -u asterisk -- sh -c ": > $IMG/lifecycle-seed.png"
check "seed: event and contact rows written" '[ "$(event)" = 1 ] && [ "$(contact)" = 1 ]'

# --- actualización: el mismo .deb de nuevo toma la ruta de actualización ($2 = versión instalada) ---
dpkg -i "$deb" > "$T/upgrade.log" 2>&1; rc=$?
check "upgrade succeeds (rc=$rc)" '[ $rc = 0 ]'
check "upgrade: event, contact and picture kept" '[ "$(event)" = 1 ] && [ "$(contact)" = 1 ] && [ -f $IMG/lifecycle-seed.png ]'
check "upgrade: menus still there" '[ "$(menus)" = 3 ]'

# --- remoción ---
# tlania-menuremove necesita las tablas ACL de tlania-system (defecto del framework)
if [ -z "$(sqlite3 $DB/acl.db "select name from sqlite_master where name='acl_user_profile'")" ]; then
    sqlite3 $DB/acl.db "CREATE TABLE IF NOT EXISTS acl_profile_properties (id_profile INTEGER NOT NULL,
        property VARCHAR(32) NOT NULL, value VARCHAR(256), PRIMARY KEY (id_profile, property));
        CREATE TABLE IF NOT EXISTS acl_user_profile (id_profile INTEGER NOT NULL, id_user INTEGER NOT NULL,
        id_resource INTEGER NOT NULL, profile VARCHAR(32) NOT NULL, PRIMARY KEY (id_profile));"
fi
dpkg -r $P > "$T/remove.log" 2>&1; rc=$?
check "remove succeeds (rc=$rc)" '[ $rc = 0 ]'
check "remove: agenda menus gone" '[ "$(menus)" = 0 ]'
check "remove: databases, event, contact and picture kept (D40)" \
    '[ "$(event)" = 1 ] && [ "$(contact)" = 1 ] && [ -f $IMG/lifecycle-seed.png ]'
check "remove: record kept as removed" '[ -e /var/lib/tlania/modules/$P.removed ]'

# --- reinstalación tras la remoción: actualiza, nunca instala sobre las bases de datos conservadas ---
n0=$(wc -l < $SLOG)
dpkg -i "$deb" > "$T/reinstall.log" 2>&1; rc=$?
check "reinstall succeeds (rc=$rc)" '[ $rc = 0 ]'
check "reinstall: the pass logs update for $P, never install" \
    'tail -n +$((n0 + 1)) $SLOG | grep "$P" | grep -q update && ! tail -n +$((n0 + 1)) $SLOG | grep "$P" | grep -qw install'
check "reinstall: menus back, data intact" '[ "$(menus)" = 3 ] && [ "$(event)" = 1 ] && [ "$(contact)" = 1 ]'

# --- purga con una imagen conservada ---
dpkg --purge $P > "$T/purge.log" 2>&1; rc=$?
check "purge succeeds (rc=$rc)" '[ $rc = 0 ]'
check "purge: address_book.db and calendar.db dropped by the pass" '[ ! -e $DB/address_book.db ] && [ ! -e $DB/calendar.db ]'
check "purge: module record gone" '[ ! -e $REC ] && [ ! -e /var/lib/tlania/modules/$P.purge ]'
check "purge: picture directory kept while it holds a picture (user data)" '[ -f $IMG/lifecycle-seed.png ]'
check "purge: says where the pictures stay" 'grep -q "contact pictures kept in $IMG" "$T/purge.log"'
check "purge: tlania-module-sync --check exits 0" 'tlania-module-sync --check'

# --- instalación y purga de nuevo sin imagen: el directorio vacío se elimina ---
rm -f $IMG/lifecycle-seed.png
dpkg -i "$deb" > "$T/install2.log" 2>&1 && dpkg --purge $P > "$T/purge2.log" 2>&1; rc=$?
check "second install and purge succeed (rc=$rc)" '[ $rc = 0 ]'
check "purge: empty picture directory removed" '[ ! -e $IMG ]'
finish
