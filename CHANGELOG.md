# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.1.1] - 2026-10-31

### Fixed

- The attachments heading and list now keep the theme's 40px section spacing when they follow other content in the same product tab (for example the data sheet tables); before, they sat tight against the table above.

## [1.1.0] - 2026-10-31

Remix Icon file icons, drawn inline.

### Added

- Default file icons: a Remix Icon fill variant in a color per type (pdf red, doc/docx/odt blue, xls/xlsx/ods/csv green, ppt/pptx orange, txt grey-blue, jpg/jpeg/png/webp purple, zip grey, external links and every other extension grey). They are inline SVG read from SMCstylus MainCore (`RemixSvg`, 1.15.0), so visitors load no icon font and the page adds no request; the SVG is hidden from assistive technology and the extension is kept as visually hidden text.
- Icons page: every default extension is listed with its icon and color; per extension, either choose any Remix icon with MainCore's icon browser and a color, or upload an image (as before). An uploaded image wins over a chosen icon, which wins over the default; "Reset to default" removes the choice. New columns `remix`, `color` and `svg` in `smcstylus_attachment_icon` (`path` is now optional); names are checked against the sprite, colors against `#rrggbb`, and stored values are never printed as they are (the SVG shape, color and image path are re-checked on every render).
- Requires SMCstylus MainCore 1.15.0 or newer.

### Changed

- The colored text badges are gone; the external-link arrow is replaced by the link icon.

## [1.0.0] - 2026-10-31

First public release, under the MIT licence. Needs SMCstylus Main Core 1.14.0 or later.
