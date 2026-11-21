%define modname agenda

Summary: Issabel Agenda Module
Name: issabel-agenda
Version: 5.0.0
Release: 12.1
License: GPL-2.0-only
Group:   Applications/System
Source0: issabel-%{modname}-%{version}.tar.gz
BuildArch: noarch

# %%pre: rpm -q; %%post: issabel-menumerge, issabel-dbprocess
Requires(pre): coreutils
Requires(pre): rpm
Requires(post): issabel-framework >= 5.0.0-11
Requires(preun): issabel-framework >= 5.0.0-11
# obtenerClaveAMIAdmin(), generarDSNSistema() con credenciales codificadas,
# cookie de sesión SameSite, Smarty 5, framework PHP 8.5
Requires: issabel-framework >= 5.0.0-11
# AGI_AsteriskManager: /var/lib/asterisk/agi-bin/phpagi-asmanager.php
Requires: issabelPBX >= 2.12.0
# address_book.db y calendar.db en SQLite (paloDB sobre PDO)
Requires: php-pdo
# las imágenes de contactos se recodifican y redimensionan
Requires: php-gd
# Endpoints SOAP (scenarios/soap.php)
Recommends: php-soap
# cabeceras RFC 2047 en los correos de notificación (existe un respaldo base64)
Recommends: php-mbstring
# imágenes gravatar opcionales ($arrConfModule['gravatar'])
Recommends: php-curl
# los correos de notificación pasan por /usr/sbin/sendmail -t -i (sin PHPMailer)
Recommends: postfix
# Texto a voz de recordatorios: picotts.agi si está presente, si no flite (EPEL 10)
# mediante issabel-tts.agi de issabelPBX, si no festival (no distribuido en EL10)
Recommends: flite

Obsoletes: elastix-agenda

%description
Issabel Module Agenda

%prep
%setup -n %{name}-%{version}

%install
rm -rf %{buildroot}

# Módulos web
mkdir -p %{buildroot}/var/www/html/modules/
mv modules/address_book %{buildroot}/var/www/html/modules/
mv modules/calendar     %{buildroot}/var/www/html/modules/

# Imágenes de contactos (escritas por el servidor web, que se ejecuta como asterisk)
mkdir -p %{buildroot}/var/www/address_book_images

# Datos que necesita el scriptlet %%post (menu.xml, setup/db)
mkdir -p    %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
mv setup/   %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
mv menu.xml %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/

%pre
mkdir -p /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
touch /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/preversion_%{modname}.info
if [ $1 -eq 2 ]; then
    rpm -q --queryformat='%%{VERSION}-%%{RELEASE}' %{name} > /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/preversion_%{modname}.info
fi

%post
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"
preversion=$(cat "$pathModule/preversion_%{modname}.info" 2>/dev/null)
rm -f "$pathModule/preversion_%{modname}.info"

# Agregar los módulos a los menús de Issabel.
issabel-menumerge "$pathModule/menu.xml"

# address_book.db y calendar.db (no hace falta ningún otro paso del instalador)
if [ $1 -eq 1 ]; then #install
    issabel-dbprocess "install" "$pathModule/setup/db"
elif [ $1 -eq 2 ]; then #update
    issabel-dbprocess "update" "$pathModule/setup/db" "$preversion"
fi

%clean
rm -rf %{buildroot}

%preun
# Tlania bridge (T7.2): skip the uninstall actions while tlania-migrate-from-issabel --prepare
# marks the move to the tlania-* package that obsoletes this one (it keeps this state)
[ -e /var/lib/tlania/migrating ] && exit 0
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm
  echo "Delete Agenda menus"
  issabel-menuremove "%{modname}"

  echo "Dump and delete %{name} databases"
  issabel-dbprocess "delete" "$pathModule/setup/db"
fi

%files
%defattr(-, root, root, -)
/var/www/html/modules/address_book
/var/www/html/modules/calendar
%dir %attr(0755, asterisk, asterisk) /var/www/address_book_images
/usr/share/issabel/module_installer/%{name}-%{version}-%{release}

%changelog
* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-12.1
- Bridge release before the move to Tlania 0.1.0 alpha: while
  /var/lib/tlania/migrating exists (tlania-migrate-from-issabel --prepare)
  %%preun keeps the agenda menus
  when the tlania-* package obsoletes this one. A plain erase still cleans up.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-12
- License tag in SPDX form (GPL-2.0-only), matching the license texts and source headers (license text file added).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-11
- Address book: a private contact no longer sets or deletes the incoming
  caller name every user sees (cidname/<number>).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-10
- %post reads the previous version written by %pre without a newline: it
  was lost and database updates were skipped on every RPM upgrade.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-9
- Calendar reminder calls use the same text-to-speech engine as the preview:
  flite through issabel-tts.agi when installed (they always used Festival,
  which EL10 does not ship, so the reminder call had no audio). picotts is
  chosen only with pico2wave installed: picotts.agi alone (shipped by the
  issabelPBX announcement module) ended silently.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-8
- jQuery 3: calendar works with jQuery 3.7.1 and jQuery UI 1.14
  (FullCalendar 1.6.4 and bootstrap-datetimepicker patched for removed APIs,
  reminder checkboxes use checkboxradio, JSON.parse instead of $.parseJSON).
- Requires issabel-framework >= 5.0.0-11 (jQuery 3.7.1, jQuery UI 1.14.2).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-7
- address_book REST: session-less browser requests that are cross-site or
  same-site (Sec-Fetch-Site), or carry a foreign Origin, are refused (CSRF
  with cached Basic credentials); internal entries cannot be updated
  through updateContact; picture ids are unique within one second.
- calendar mail: display names are RFC 2047 encoded-words (quoted ASCII
  names were emitted as broken quoted-strings).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-6
- Reminder text to speech uses flite through issabel-tts.agi when picotts is
  missing (festival is not shipped in EL10); Recommends: flite.

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-5
- Drop imagedestroy() calls (deprecated on PHP 8.5, no-op since PHP 8.0);
  accept top-level domains longer than four letters in reminder emails.

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-4
- Port to AlmaLinux 10, PHP 8.5 and Asterisk 24: no php-PHPMailer (mails
  through sendmail -t -i, RFC 2047/MIME headers), festival only
  recommended, no /tmp/new_module copy nor root-run installer, escaped rpm
  query tags, %files owns only the two modules and the picture directory.
- PHP 8: __construct constructors, SOAP classes wrap the core classes,
  no count() on false/null, voicemail.conf parsing bounds.
- Asterisk 24: click-to-call and transfer over AMI (CoreShowChannels and
  Redirect, no asterisk -rx | grep), AMI admin secret from issabel.conf,
  festival status through systemctl, call files renamed into the spool.
- Security: every dialed value validated (digits, * and #), CSRF token on
  every write and call action (REST included), reminders and the TTS test
  call only to internal extensions, MicroSIP directory limited to the
  user's own and public contacts, escaped grid output, CSV export
  quoted with a formula guard, gravatar fetch opt-in with a timeout.
