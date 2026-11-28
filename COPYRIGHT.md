# Copyright

Factual summary of copyright holders for `tlania-agenda`. It is not legal advice and not a compliance certification. Evidence: file headers, `git log`, `THIRD_PARTY.md`, `NOTICE` and `docs/legal/PROVENANCE.md`. Unknown values are `NOASSERTION`.

## Holders by component

| Component | Holders | License evidence |
|---|---|---|
| Original module code (files with the PaloSanto Solutions banner header) | PaloSanto Solutions S.A. (1997-2003, 2006); Issabel Foundation (2017, 2019, 2021); further per-file authors named in headers | Header text "(GPL) Version 2", no later-version clause: GPL-2.0-only (S19). 0 of these headers carry no SPDX tag and are mapped in `REUSE.toml`; the others carry SPDX tags in the file |
| Files modified by Tlania | Evert Daniel Romero Garrido <tlaniapbx@gmail.com>, 2026, added only where git history shows a substantive change | 15 files carry a "Modifications Copyright (C) 2026" block below the unchanged original notice |
| Files first written by Tlania | Evert Daniel Romero Garrido <tlaniapbx@gmail.com>, 2026 | Documents written for this audit (`COPYRIGHT.md`, `docs/legal/PROVENANCE.md`) are mapped to GPL-2.0-only in `REUSE.toml`; other header-less original files stay unresolved |
| FullCalendar 1.6.4 | Adam Shaw (c) 2013; Tlania patch for jQuery 3 in the JS | NOASSERTION: the header names only a URL; upstream understood to be MIT, unverified offline |
| bootstrap-datetimepicker | Stefan Petre 2012; improvements by Andrew Rowls | Apache-2.0 (stylesheet header); the JS carries no notice; a patch comment in the JS |
| Files with no header, notice or sidecar | NOASSERTION | `LicenseRef-Tlania-Unresolved` placeholder in `REUSE.toml`; no license is granted or implied |
| Logos and greca art (`docs/images/`) | Evert Daniel Romero Garrido (declared holder; creation not documented) | No per-asset license evidence; unresolved |
| Inherited UI images and other media | NOASSERTION | No per-file notice; blanket labels are not evidence for media |

## Rules applied

- Original copyright lines, authors, holders and license notices are preserved verbatim; none was removed or replaced.
- Tlania credit is added only for verified modifications or original files, never to inherited code.
- Header text decides a file's license; `LICENSE`, `NOTICE`, `README.md` and `debian/copyright` labels do not override it.
- Third-party components keep their own holders and licenses (`THIRD_PARTY.md`).
