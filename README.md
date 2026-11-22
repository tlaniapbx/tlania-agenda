```
  ___               _          _ 
 |_ _|___ ___  __ _| |__   ___| |
  | |/ __/ __|/ _` | '_ \ / _ \ |
  | |\__ \__ \ (_| | |_) |  __/ |
 |___|___/___/\__,_|_.__/ \___|_|
```

Tlania es una distribución y una interfaz gráfica de código abierto para sistemas de comunicaciones unificadas, basada en [Issabel](https://www.issabel.org/ "Sitio de Issabel").

Usa como núcleo el software de PBX de código abierto [Asterisk©](http://www.asterisk.org/ "Página de Asterisk").

Agenda
----

Agenda de Tlania: libreta de direcciones (contactos externos e internos, llamar y transferir
con un clic, importación y exportación CSV, directorio para MicroSIP) y calendario (eventos con
aviso por correo y llamada recordatorio con texto a voz). Ambos módulos tienen API SOAP y REST.

Modernización (rama `modernization`)
----

Este fork porta el módulo a **AlmaLinux 10 + PHP 8.5 (Remi) + Asterisk 24**, junto con los
forks `framework`, `tlaniaPBX`, `pbx` y `system`.

- **Empaquetado:** sin `php-PHPMailer` (no existe en EL10); `festival` pasa a `Recommends`.
  Sin copias en `/tmp` ni instalador como root: el `%post` registra los menús y crea o
  actualiza las bases con `tlania-dbprocess`. El RPM solo es dueño de sus dos módulos y del
  directorio de fotos `/var/www/address_book_images` (del usuario `asterisk`). Requiere
  `tlania-framework >= 5.0.0-6`, `tlaniaPBX`, `php-gd` y `php-pdo`.
- **PHP 8.5:** constructores `__construct`; las clases SOAP envuelven a las clases `core_*`
  en vez de heredarlas (PHP 8 rechaza las firmas incompatibles), sin cambiar las operaciones
  SOAP; sin `count()` sobre `false`/`null` ni índices fuera de rango.
- **Asterisk 24:** llamar y transferir van por AMI (`127.0.0.1`, usuario `admin`, clave de
  `/etc/tlania.conf`). La transferencia busca el canal del usuario y su par puenteado con
  `CoreShowChannels` y lo redirige con `Redirect` (antes: `asterisk -rx | grep`). El estado de
  festival se consulta con `systemctl`. El texto a voz usa `picotts.agi` si existe, si no
  festival, y si no hay ninguno avisa. Los archivos de llamada se escriben en
  `/var/spool/asterisk/tmp` y se renombran a `outgoing` (sin `system("mv")`).
- **Correo:** las notificaciones salen por `/usr/sbin/sendmail -t -i` (argv, sin shell) con
  cabeceras MIME/RFC 2047 y el `.ics` adjunto; las direcciones con saltos de línea se
  rechazan.
- **Seguridad:** todo número que llega a AMI se valida (solo dígitos, `*` y `#`); token CSRF
  en guardar, borrar, importar, llamar, transferir, probar texto a voz (solo POST) y en las
  peticiones REST hechas con la sesión del navegador (cabecera `X-CSRF-Token`; los clientes
  con autenticación HTTP Basic no cambian). Los recordatorios y la prueba de voz solo llaman a
  extensiones internas (tabla `devices`), nunca a números externos. Solo el dueño cambia un
  contacto externo. El directorio MicroSIP lista los contactos propios y los públicos. La
  exportación CSV va entrecomillada y neutraliza fórmulas (`=`, `+`, `-`, `@`). Las fotos se
  validan por contenido y se guardan con nombre generado. Gravatar queda desactivado por
  omisión (`$arrConfModule['gravatar']` en `address_book/configs/default.conf.php`; tiempo
  máximo de 3 s).

**Pruebas:** `php tests/agenda_test.php` (sin Asterisk ni bases de datos: AMI y paloDB se
sustituyen por dobles de prueba).


Paquete Debian (rama `debian13`)
----

En Debian 13 el módulo se publica como el paquete `tlania-agenda` (`all`, versión `5.0.0.14`,
que continúa la numeración del RPM 5.0.0-13). El directorio `debian/` vive junto al código
(formato `3.0 (native)`).

- **Menús y bases de datos:** el paquete instala `/usr/share/tlania/module_installer/tlania-agenda/`
  (`menu.xml`, `module.conf`, `setup/db`) y el activador de dpkg de `tlania-framework` hace el
  resto: menús (`agenda`, `calendar`, `address_book`) y bases `address_book.db` y
  `calendar.db`. Al quitar el paquete se borran los menús; las bases solo se borran con
  `purge`.
- **Fotos de contactos:** `/var/www/address_book_images` (`asterisk`, 0755) lo crea
  `tmpfiles.d`. `purge` lo borra solo si está vacío: las fotos subidas son datos del usuario
  y se conservan (el `postrm` avisa dónde quedan).
- **Dependencias:** `tlania-framework`, `tlania-config-helpers`, `tlaniapbx`, `php8.4-gd` y
  `php8.4-sqlite3`; recomienda `flite`, `postfix`, `php8.4-soap`, `php8.4-mbstring` y
  `php8.4-curl`.

Construcción e instalación (necesita los paquetes de Tlania de los que depende):

    sudo apt-get build-dep ./
    dpkg-buildpackage -us -uc -b
    sudo apt-get install ../tlania-agenda_5.0.0.14_all.deb

**Pruebas de empaquetado:** `TLANIA_DEB_DIR=.. bash tests/packaging_test.sh` (campos de control,
contenido, `module.conf` y scripts del mantenedor del `.deb`, más las comprobaciones de las
fuentes). `tests/deb_lifecycle_test.sh` recorre instalación, actualización, retirada,
reinstalación y purga con datos sembrados; necesita systemd como PID 1 (contenedor
`tlania/base:deb13-clean`), por eso la CI lo salta.

License
----

GPLv2 or Later

>This program is free software; you can redistribute it and/or
>modify it under the terms of the GNU General Public License
>as published by the Free Software Foundation; either version 2
>of the License, or (at your option) any later version.

>This program is distributed in the hope that it will be useful,
>but WITHOUT ANY WARRANTY; without even the implied warranty of
>MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
>GNU General Public License for more details.

>You should have received a copy of the GNU General Public License
>along with this program; if not, write to the Free Software
>Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.

### jQuery 3 (noviembre 2026)

Requiere `tlania-framework >= 5.0.0-11` (jQuery 3.7.1, jQuery UI 1.14.2). El calendario funciona con jQuery 3 y jQuery UI 1.14 (FullCalendar y datetimepicker parchados, casillas con checkboxradio).
- Recordatorios por llamada: usan flite (vía `tlania-tts.agi`) cuando está instalado, igual que la prueba de voz; antes siempre usaban Festival, que EL10 no trae, y la llamada salía sin audio.
- RPM: al actualizar el paquete se aplican las actualizaciones de base de datos (el `%post` perdía la versión anterior y no aplicaba ninguna).
- Agenda: un contacto privado ya no cambia ni borra el nombre de llamada entrante que ven todos (`cidname/<número>`).

Créditos y licencia
----

Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto. Este repositorio conserva las licencias y los avisos de copyright del software original (ver la etiqueta `License` del paquete y las cabeceras de cada archivo).

La modernización de esta versión (AlmaLinux 10, PHP 8.5, Asterisk 24 y MariaDB 11.8) fue realizada por **Evert Daniel Romero Garrido** ([taniapbx@gmail.com](mailto:taniapbx@gmail.com)).
