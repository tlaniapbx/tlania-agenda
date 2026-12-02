# Componentes de terceros

Código escrito por otros e incluido (vendorizado) en este repositorio. Cada componente conserva su
propia licencia; la autoridad es el archivo de licencia o la cabecera que se nombra aquí. Las
versiones y las licencias se leen de los propios archivos; «not stated» significa que el archivo
incluido no la declara.

| Componente | Versión | Licencia | Path |
|---|---|---|---|
| FullCalendar (Adam Shaw) | 1.6.4 (parche de Tlania para jQuery 3 en el JS, `fullcalendar.js:3-4`) | NOASSERTION: la cabecera incluida dice solo «Docs & License: http://arshaw.com/fullcalendar/» y no nombra ninguna licencia; se entiende que el original es MIT, sin verificar sin conexión | `modules/calendar/themes/default/js/fullcalendar.js`, `modules/calendar/themes/default/css/fullcalendar.css` |
| bootstrap-datetimepicker (Stefan Petre; mejoras de Andrew Rowls) | not stated (comentario de parche de Issabel en el JS) | Apache-2.0 (cabecera de la hoja de estilos, archivo UTF-16LE: «Licensed under the Apache License v2.0»); el archivo JS no lleva aviso de licencia | `modules/calendar/themes/default/js/bootstrap-datetimepicker.min.js`, `modules/calendar/themes/default/css/bootstrap-datetimepicker.min.css` |

## Notas

- FullCalendar: no se incluye ningún texto MIT y la cabecera no nombra ninguna licencia, por lo que la afirmación anterior «MIT (cabecera)» no estaba respaldada por el archivo. La cabecera original se conserva sin cambios; la verificación del texto de la licencia y de la versión originales está pendiente (no hubo acceso a la red durante la auditoría).
- bootstrap-datetimepicker: el contenido Apache-2.0 está en un repositorio etiquetado como GPL-2.0-only; la compatibilidad se registra como punto de revisión abierto en `tlania-distro/reports/license-audit/`. No se relicenció nada.

## Verificación cruzada

El repositorio no tiene ningún archivo `LICENSE*` ni `COPYING*` aparte del `LICENSE` de la raíz.
