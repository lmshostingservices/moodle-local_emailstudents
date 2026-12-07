# Changelog

## 1.0.3 - 2026-12-07

- Release housekeeping for the lms-labs.com store checks: README now opens with Summary and Description sections, and one JSON parameter carries the store's standard review note. No change to what teachers or students see.

## 1.0.2 - 2026-12-05

- Moodle's code checker now passes with no errors or warnings: formatting tidied, long lines wrapped and language strings sorted into the order Moodle expects (no text changed). No change to what teachers or students see.
- Moodle's JavaScript and CSS checks now pass: the recipient summary no longer nests promises, and the few CSS rules that must override Moodle's own utility classes are marked as deliberate. No visual change.
- Moodle Plugin CI on GitHub now runs on Moodle 4.5, 5.2 and 5.3 with PostgreSQL and MariaDB.
- Nothing to do after upgrading.

## 1.0.1 - 2026-10-31

- Prepare the initial Email Students release for distribution, with GPL licensing, third-party-library declaration and release metadata.
- Apply Moodle coding-style whitespace corrections without changing email functionality.
- Clean rich-text input as HTML and use text validation for form-button values; preserve JSON recipient filters for decoding and normalisation.
- Includes the supplied personalised compose workflow, recipient filters, reusable templates, attachments, background delivery, delivery reports, history and privacy support.

## 1.0.0 - 2026-10-31

- Initial supplied plugin for Moodle 4.4–5.3.
