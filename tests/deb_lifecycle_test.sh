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
# shellcheck disable=SC2016,SC2034,SC2317  # check() evaluates its condition text later, in eval (variables are read there)
# Install, upgrade, remove, reinstall and purge of the tlania-agenda .deb on a booted Debian 13
# system (systemd as PID 1, root, apt able to reach a Debian mirror): T15.4d Verify.
#
#   TLANIA_DEB_DIR=<dir with the .deb files> tests/deb_lifecycle_test.sh
#
# Destructive for the system it runs on: run it only in a throwaway container started from
# tlania/base:deb13-clean (listed in .github/ci/skip: the CI container has no systemd as PID 1).
# tlania-framework and tlania-config-helpers come from $TLANIA_DEB_DIR/siblings when they are
# not installed; tlaniapbx, when neither installed nor in $TLANIA_DEB_DIR, is replaced by an
# empty stand-in package built here (the module pass does not need it). Asserts, with a seeded
# calendar event, contact and contact picture:
# - install: the framework pass applies the module (menus, address_book.db, calendar.db,
#   record); /var/www/address_book_images asterisk 0755 (tmpfiles.d);
# - upgrade (same .deb reinstalled, the upgrade code path) keeps the seeded data;
# - remove: menus gone, databases and pictures kept, record "removed";
# - reinstall: the pass updates (never installs over the kept databases), data intact;
# - purge: databases and record gone, the picture directory kept while it holds a picture;
#   a second purge with an empty picture directory removes it.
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

# stand-ins for the Tlania packages this test does not exercise
stub() { # <package> <version>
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

# --- install ---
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

# seeded user data: a calendar event, a contact and its picture (written as the web user)
sqlite3 $DB/calendar.db "insert into events (uid, subject) values (1, 'lifecycle-seed')"
sqlite3 $DB/address_book.db "insert into contact (name, iduser) values ('lifecycle-seed', 1)"
runuser -u asterisk -- sh -c ": > $IMG/lifecycle-seed.png"
check "seed: event and contact rows written" '[ "$(event)" = 1 ] && [ "$(contact)" = 1 ]'

# --- upgrade: the same .deb again takes the upgrade path ($2 = installed version) ---
dpkg -i "$deb" > "$T/upgrade.log" 2>&1; rc=$?
check "upgrade succeeds (rc=$rc)" '[ $rc = 0 ]'
check "upgrade: event, contact and picture kept" '[ "$(event)" = 1 ] && [ "$(contact)" = 1 ] && [ -f $IMG/lifecycle-seed.png ]'
check "upgrade: menus still there" '[ "$(menus)" = 3 ]'

# --- remove ---
# tlania-menuremove needs the ACL tables of tlania-system (framework defect, guide 6.4)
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

# --- reinstall after remove: update, never install over the kept databases ---
n0=$(wc -l < $SLOG)
dpkg -i "$deb" > "$T/reinstall.log" 2>&1; rc=$?
check "reinstall succeeds (rc=$rc)" '[ $rc = 0 ]'
check "reinstall: the pass logs update for $P, never install" \
    'tail -n +$((n0 + 1)) $SLOG | grep "$P" | grep -q update && ! tail -n +$((n0 + 1)) $SLOG | grep "$P" | grep -qw install'
check "reinstall: menus back, data intact" '[ "$(menus)" = 3 ] && [ "$(event)" = 1 ] && [ "$(contact)" = 1 ]'

# --- purge with a picture kept ---
dpkg --purge $P > "$T/purge.log" 2>&1; rc=$?
check "purge succeeds (rc=$rc)" '[ $rc = 0 ]'
check "purge: address_book.db and calendar.db dropped by the pass" '[ ! -e $DB/address_book.db ] && [ ! -e $DB/calendar.db ]'
check "purge: module record gone" '[ ! -e $REC ] && [ ! -e /var/lib/tlania/modules/$P.purge ]'
check "purge: picture directory kept while it holds a picture (user data)" '[ -f $IMG/lifecycle-seed.png ]'
check "purge: says where the pictures stay" 'grep -q "contact pictures kept in $IMG" "$T/purge.log"'
check "purge: tlania-module-sync --check exits 0" 'tlania-module-sync --check'

# --- install and purge again with no picture: the empty directory goes ---
rm -f $IMG/lifecycle-seed.png
dpkg -i "$deb" > "$T/install2.log" 2>&1 && dpkg --purge $P > "$T/purge2.log" 2>&1; rc=$?
check "second install and purge succeed (rc=$rc)" '[ $rc = 0 ]'
check "purge: empty picture directory removed" '[ ! -e $IMG ]'
finish
