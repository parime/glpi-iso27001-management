# GRC Manager accessibility statement

[Version française](ACCESSIBILITY.md)

This statement covers the GRC Manager plugin for GLPI 11 and GLPI 12: the operational screens (the
plugin's menus), the plugin's configuration page and its forms. It follows issue
[#663](https://github.com/parime/glpi-iso27001-management/issues/663).

## Compliance status

The **target** is level **AA** of RGAA 4.1 and WCAG 2.2. Compliance is **not established**: no
audit of the 106 RGAA criteria has been carried out, so no rate is claimed.

What follows relies on **automated tests only**. Automated tests detect only part of the
possible defects. A page with no detected violation is not necessarily compliant.

## Test results

Full audit with every axe-core rule for WCAG 2.0, 2.1 and 2.2 A and AA plus best practices, on
every plugin page that opens without a parameter. Super-administrator account, GLPI 12.0,
December 2026:

| Theme | Pages audited | Pages with no detected violation | Failing nodes (contrast) |
|---|---|---|---|
| Light (default palette) | 187 | 157 | 43 |
| Dark (`darker` palette) | 186 | 140 | 104 |

The plugin's own defects found by this audit were then fixed: button contrast, help texts and
check boxes of the forms in the dark theme, heading order, empty table headers. The details by page
and by rule are published in issue #663.

In continuous integration, under GLPI 11 and GLPI 12, in the light and dark themes, on about 120
key pages:

- no serious or critical violation is allowed on the rules already fixed;
- a ratchet blocks any new violation, whatever its severity, of a rule that used to pass on a page.

The violations still allowed are listed in `tests/security/a11y-baseline.json`.

### Existing records and their tabs

The full audit opens the forms in creation mode. A second pass opens an existing record of each
form, then each of its plugin tabs (`A11Y_RECORDS=1`). With the data set of the test instance,
22 records could be opened, that is 104 (record, tab) pairs. Super-administrator account,
GLPI 12.0, December 2026:

| Theme | Pairs with no detected violation, before / after | Failing nodes (contrast), before / after |
|---|---|---|
| Light (default palette) | 30 / 97 | 132 / 6 |
| Dark (`darker` palette) | 29 / 97 | 147 / 0 |

Fixes: record name in the header, tab headings (h2 under the page title), response phases of an
incident, link of the deadline banner, "How is it calculated?" disclosures, "Standards" tab. The
remaining defects come from the GLPI core (see below).

### Later fixes

These fixes came after the measurements above, which have not been repeated on every page:

- section titles, entity badge and read-only fields of the records, under GLPI 11 and 12;
- buttons that are hovered, pressed or reached with the keyboard: at least 4.5:1 with the 18 GLPI
  palettes for the outline and ghost buttons used by the plugin. Measured with the style sheets of
  GLPI 11.0.13 and 12.0.2, outside a running instance;
- coloured texts (red, green, orange, blue, purple): at least 4.5:1, measured in the same way,
  including the tabs added to a GLPI record;
- risk trajectory and risk review curves described in text; table headers, icons and labels
  completed by a common script (`public/js/grcmanager-a11y.js`).

### Keyboard journey

`tests/security/a11y-keyboard.py` goes through the screens of the five key journeys with the
keyboard only (Tab key) and checks, in the plugin content: visible focus, accessible name, no
keyboard trap, main action button reached. This automated check does not replace a test with a
screen reader.

### Fuller data set and limited account

New pass with the security test data set, which is fuller, in the light theme: 221 (record, tab) pairs, of which
184 with no violation detected. The defects found were mostly headings that skip a level and targets under 24 px:
they are fixed by the common script and style sheet. Measured again on a sample of records and pages, they no
longer occur.

**Limited account** (manager of a single entity, light theme): 242 pages, of which 213 with no violation detected. What
was left was headings that skip a level, fixed in the same way, and the GLPI core defects listed below.

### Narrow screens, input errors and tooltips

`tests/security/a11y-reflow.py` measures what the two other checks do not see. On the 268 pages that
open without a parameter (GLPI 12.0.2, super-administrator, security test data set, December 2026),
the first pass found 147 defects. After the fixes 11 were left; the ten pages involved or close to
them were fixed and measured again, with no defect:

- **320 px width**: 53 pages scrolled in both directions. Rows of buttons and filters now wrap, and tables
  scroll inside their own frame. At 720 px (200 % zoom on a 1440 px screen), no page overflowed;
- **scrolling frames**: they can be reached with the keyboard and have a name;
- **input errors**: a field refused by the browser carries `aria-invalid` and a message written below it,
  linked by `aria-describedby`, removed as soon as the value is right;
- **help texts**: 448 of the 521 help texts found are linked to their field, against 7 before. The others
  are about several fields or a list: nothing is guessed;
- **tooltips**: the explanation of a badge or of a header is also shown with the keyboard and closes with
  Escape. The same explanation repeated in a page adds a single Tab stop;
- **charts**: texts and axes follow the GLPI palette, the drawing follows the screen width, and the curve of
  the loss simulation has a table of its values.

### Public pages

The anonymous alert channel, the supplier questionnaire, the report by a supplier and the trust page open
without an account and without a script. Measured with axe-core (all the rules below), including after a refused
sending: no defect, and no horizontal scrolling at 320 px. After a refusal, the page title starts with "Error", the first field involved
gets the focus, its message is linked to it and the summary links to each field. In the questionnaire,
each group of fields carries the text of its question.

## Known defects

### In the plugin

The last point matches the (page, rule) pairs still listed in
`tests/security/a11y-baseline.json`:

- **Errors reported by the server** in the GLPI screens (not the public pages): they are shown in a GLPI
  notification, with no link to the field involved.
- **Additions made by a script**: without JavaScript, the scope of table headers, the name of a
  few icons, the link of help texts, the announced level of headings and the keyboard display of tooltips are missing.
- **Target size** (WCAG 2.5.8): the 20 px mass action check boxes in the lists of ISMS
  requirements, controls, treatment actions and breach exposure. These check boxes are drawn by the
  GLPI core.

### In the GLPI 12 core

These defects cannot be fixed in the plugin. They will be reported to the GLPI developers.
The continuous integration check excludes these core elements (the `CORE` list in
`tests/security/a11y-check.py`) or allows them in the baseline:

- date field created by `fields.dateField` (the visible flatpickr `*_input` field) with no
  associated label: named by the plugin on its own pages;
- section titles of generic forms (`card-subtitle fs-4`) that skip a level: fixed by the plugin
  (`aria-level`) on its own pages;
- ticket form used by security incidents: TinyMCE editor in an iframe with no title, file upload
  field with no label, invalid `aria-controls` attribute on the accordion, two regions with the
  same name;
- notifications (toasts): white text on light blue (#80abe4, 2.4:1) in the "Information" header,
  content placed outside the page landmarks;
- Bootstrap tooltip of the generic form, opened on load and attached to `<body>`, outside the page
  landmarks (GDPR data subject request form);
- labels of the dashboard "big number" cards below the contrast threshold;
- dark `darker` palette: mid-grey links (#888 on #242323) and entity badges;
- 20 px mass action check boxes without enough space around them (WCAG 2.5.8);
- name of the item in the record header (`status` pill) below the contrast threshold, in the light
  and dark themes: fixed by the plugin on its own records only;
- solid main button (`btn-primary`) below 4.5:1 with the automn, classic, clockworkorange, hipster,
  icecream, premiumred and vintage palettes, and when hovered with auror_dark;
- initials of the avatars in the ticket timeline below the contrast threshold;
- "Item not found" page: "Return to previous page" link in blue on a red background (1.5:1).

## Forms opened by the tests (#2035)

`tests/security/forms-tour.py` opens the records of each type, every plugin tab, then the linked pages, and counts the
forms actually displayed: 199 out of 199, against 74 before. The remaining gaps of these pages belong to the GLPI core
(ticket timeline, status icons, page title of the records).

When the server refuses a record, what was typed comes back in the form and the message is tied to its field
(`aria-invalid`, `aria-describedby`) when the missing information is the title or the name. The other refusals are
recalled above the form, without naming a field.

## What has not been checked

- **Manual check with the keyboard only and with a screen reader (NVDA)** on the five key journeys
  of issue #663: report an incident, rate a risk, approve a SoA control, answer an evidence request,
  approve a policy. The Tab key journey is checked automatically (see above); the test with a real
  screen reader needs a person. It is still to be done, with the
  [sheet of the five journeys](ACCESSIBILITY_NVDA.en.md), and will be recorded in the issue.
- **Button states** (hover, press, focus): the scripts below measure pages at rest, with the pointer
  outside the page. A unit test checks the colours chosen by the plugin.
- **Documents produced by the plugin** (PDF reports, presentations, CSV exports): not evaluated.

## Method

- **Tool**: axe-core 4.10.2. The script is downloaded from cdnjs and its SHA-256 fingerprint is
  checked on every run.
- **Browser**: Chromium, in the official Playwright for Python Docker image v1.57.0 (pinned by
  digest), 1440 x 1000 pixel window.
- **Rules**: tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa` and `best-practice`.
- **Excluded elements**, which belong to the GLPI core: header, side menu, list pagination, select2
  drop-down lists, flatpickr date fields, dashboard toolbar.
- **Scripts**:
  - `tests/security/a11y-audit.py`: on-demand full audit, with a JSON and Markdown report by page
    and by rule;
  - `tests/security/a11y-check.py`: check and ratchet in continuous integration, with
    `tests/security/a11y-palette.php` for the dark theme.
  - `tests/security/a11y-reflow.py`: 320 px width, 200 % zoom, scrolling frames, errors and help texts linked to
    their fields, on demand.
- **Environments**: GLPI 12.0 for the full audit; GLPI 11.0 and 12.0 in continuous integration,
  with the security test data set.

## Report a defect

Open an issue on [GitHub](https://github.com/parime/glpi-iso27001-management/issues) with the
`accessibility` label. Give the page, the browser and, if you use one, the assistive technology
(screen reader, magnifier, voice control).
