# Third-party components

Code written by others and bundled (vendored) in this repository. Each component keeps its own
license; the license file or header named here is the authority. Versions and licenses are read
from the files themselves; "not stated" means the bundled file does not say it.

| Component | Version | License | Path |
|---|---|---|---|
| FullCalendar (Adam Shaw) | 1.6.4 (Tlania patch for jQuery 3 in the JS, `fullcalendar.js:3-4`) | NOASSERTION: the bundled header says only "Docs & License: http://arshaw.com/fullcalendar/" and names no license; upstream is understood to be MIT, not verified offline | `modules/calendar/themes/default/js/fullcalendar.js`, `modules/calendar/themes/default/css/fullcalendar.css` |
| bootstrap-datetimepicker (Stefan Petre; improvements by Andrew Rowls) | not stated (Issabel patch comment in the JS) | Apache-2.0 (stylesheet header, UTF-16LE file: "Licensed under the Apache License v2.0"); the JS file carries no license notice | `modules/calendar/themes/default/js/bootstrap-datetimepicker.min.js`, `modules/calendar/themes/default/css/bootstrap-datetimepicker.min.css` |

## Notes for review

- FullCalendar: no MIT text is bundled and the header names no license, so the earlier "MIT (header)" claim was not supported by the file. The original header is kept unchanged; the upstream license text and version check are pending (no network access during the audit).
- bootstrap-datetimepicker: Apache-2.0 content sits in a repository labelled GPL-2.0-only; compatibility is recorded as an open review item in `tlania-distro/reports/license-audit/`. Nothing was relicensed.

## Cross-check

The repository has no `LICENSE*` or `COPYING*` file other than the root `LICENSE`.
