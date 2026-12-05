# Componentes de terceros

Código escrito por otros e incluido (vendorizado) en este repositorio. Cada componente conserva su
propia licencia; la autoridad es el archivo de licencia o la cabecera que se nombra aquí. Las
versiones y las licencias se leen de los propios archivos; «not stated» significa que el archivo
incluido no la declara.

| Componente | Versión | Licencia | Path |
|---|---|---|---|
| FullCalendar (Adam Shaw) | 1.6.4 (parche de Tlania para jQuery 3 en el JS, `fullcalendar.js:3-4`; dos reglas de Issabel en el CSS) | MIT: la cabecera remite a «Docs & License: http://arshaw.com/fullcalendar/» y el `license.txt` de la publicación `fullcalendar-1.6.4.zip` es MIT («Copyright (c) 2013 Adam Shaw») | `modules/calendar/themes/default/js/fullcalendar.js`, `modules/calendar/themes/default/css/fullcalendar.css` |
| bootstrap-datetimepicker (Stefan Petre; mejoras de Andrew Rowls) | not stated (comentario de parche de Issabel en el JS) | Apache-2.0 (cabecera de la hoja de estilos, archivo UTF-16LE: «Licensed under the Apache License v2.0»); el JS no lleva aviso, deriva de `js/bootstrap-datetimepicker.min.js` de github.com/smalot/bootstrap-datetimepicker (commit cf5963a) con el parche de jQuery 3 y lleva la licencia del origen (decisión E-1) | `modules/calendar/themes/default/js/bootstrap-datetimepicker.min.js`, `modules/calendar/themes/default/css/bootstrap-datetimepicker.min.css` |
| Silk Icon Set (Mark James, famfamfam.com) | 1.3 (idéntico byte a byte) | CC-BY-2.5 (`readme.txt` de `famfamfam_silk_icons_v013.zip`). Atribución: «Silk icon set 1.3 by Mark James, http://www.famfamfam.com/lab/icons/silk/» | `modules/calendar/images/delete.png` |

## Notas

- FullCalendar: la cabecera no nombra la licencia, solo la URL de la documentación y la licencia; el `license.txt` de la publicación 1.6.4 (https://github.com/fullcalendar/fullcalendar/releases/download/v1.6.4/fullcalendar-1.6.4.zip) es MIT, y `REUSE.toml` y `debian/copyright` la registran (UL-058, `AUDIT-REPORT.md` 13.8 de tlania-distro). La cabecera original se conserva sin cambios.
- bootstrap-datetimepicker: el contenido Apache-2.0 está en un repositorio etiquetado como GPL-2.0-only; la compatibilidad se registra como punto de revisión abierto en `tlania-distro/reports/license-audit/`. No se relicenció nada.

## Verificación cruzada

El repositorio no tiene ningún archivo `LICENSE*` ni `COPYING*` aparte del `LICENSE` de la raíz.
