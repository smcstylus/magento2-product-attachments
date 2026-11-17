# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.5.1] - 2026-11-17

### Changed

- The attachments block inside a theme's "datasheet.tab" is now declared by this module's own layout, not by the theme, so a theme no longer needs the module's class and the product page works with the module off.

## [1.5.0] - 2026-11-14

### Added

- Admin: a tab bar at the top of every page of the module, with the same entries as its menu and in the same order (also on its Settings page in Stores > Configuration). The current page is marked, and an admin only sees the tabs of the pages their role may open.
- Requires SMCstylus_MainCore 1.30.5 or later (the tab bar, with the page buttons on the same row).

## [1.4.0] - 2026-11-01

### Added

- Product links per store view: each link is for All Store Views or for one store view, chosen in the product section and in the products of the file form (new Store View column). The same file can be linked once per store view, each link with its own position; in a store view its own link wins over the All Store Views one.
- CSV import and export: `SKU@store_code` in the `skus` column for a link of one store view (with a position: `SKU@store_code#3`).
- `smcstylus:attachments:import-amasty --restore-link-stores [--dry-run]` puts the links of files imported before 1.4.0 back on their Amasty store views and their visibility back to Amasty's.

### Changed

- The Amasty import keeps the store view of every product link, as Amasty shows it, instead of folding it into the file visibility; a file with different store views on different products is no longer imported inactive for review.
- The Products count of the files grid counts each product once.

## [1.3.0] - 2026-11-01

On the shared MainCore 1.20.0 icon kit and admin autocomplete; nothing changes for visitors.

### Changed

- The form on the Icons page is Main Core's icon field (library icon or image, with its own Generate PNG); the row actions, the table and the storefront markup are unchanged.
- Image checks, re-encoding and storage of icon images go through Main Core's `IconImageStore`, and the icon markup through `IconMarkup` (same folder, same file names, byte-identical HTML).
- The product search on the file form and the file search in the product form use Main Core's autocomplete (arrow keys, Enter to pick, Esc to close); `%` and `_` typed in a search match literally (`LikeEscape`).
- The product form section is titled "SMCstylus Tools – Product Attachments"; the Help page and README use the new name.
- Visible admin texts: an empty search now says "No matches" (was "No product found." on the file form and "No matching files." in the product form); the icon form offers "Library icon / Image" (was "Remix icon / Uploaded image") and has its own Generate PNG button; under the field the hints say that an image is used instead of the Remix icon until Use icon is pressed in the list, and that each extension's default color is shown in the list.
- Requires SMCstylus_MainCore 1.20.0 or later.

## [1.2.0] - 2026-10-31

Icons page: PNG icons next to the Remix icons.

### Added

- Per extension, a PNG column on the Icons page. "Generate PNG" draws the extension's Remix icon in its color on a 128 x 128 transparent canvas in the browser and stores it through the same checks as an uploaded image (magic bytes, image parser, at most 512 KB and 512 x 512 pixels, re-encoded on the server); visitors then get the PNG instead of the inline SVG, which helps where an inline SVG is not wanted. The Remix choice and the PNG are both kept: "Use PNG" and "Use icon" switch between them at any time, "Delete PNG" removes the file and falls back to the Remix icon. A new column `use_image` in `smcstylus_attachment_icon` says which one the storefront prints (existing rows keep using their image).
- Row feedback: the clicked action shows a spinner and "Generating..." / "Working..." while the other actions of the row are disabled; a drawing error shows next to the link.

### Changed

- The Icons table is a clean grid: extension, the icon visitors see now, the Remix icon with its color and a Default pill, the PNG thumbnail, and one line of text actions (Change, Generate PNG, Use PNG / Use icon, Delete PNG, Reset). The Updated column is gone (the date is the tooltip of the thumbnail).
- Picking an icon no longer deletes the stored image, and uploading an image no longer clears the picked icon.
- An icon and color that equal the type default are not stored (no copy of the default); a leftover copy is shown as the default.

### Fixed

- After "Reset to default" the form on the Icons page opened empty (grey placeholder icon); it now opens on the extension with its own default icon and color. Form fields are no longer restored by the browser from an earlier visit.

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
