<div align="center">

# Product Attachments

**Datasheets and other documents on Magento 2 product pages, served by secure private links, with rules, CSV, per-store labels, group visibility, download protection and download analytics, and an import from Amasty Product Attachments.**

[![Magento](https://img.shields.io/badge/Magento-2.4.6%20–%202.4.6--p15%20tested-EE672F?logo=magento&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.1%20–%208.4-777BB4?logo=php&logoColor=white)](#requirements)
[![License: MIT](https://img.shields.io/badge/License-MIT-2ea44f)](LICENSE)
![Languages](https://img.shields.io/badge/i18n-en%20·%20ro%20·%20fr%20·%20de%20·%20it-0a7bbb)

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Features](#features) · [Configuration](#configuration)

<a href="media/readme/product-tab.png"><img src="media/readme/product-tab.png" alt="The documents of a product on its page, with file icons and sizes" width="900"></a>

<sub>The documents of a product on its page: sections, file icons, sizes and an external link.</sub>

</div>

---

## Why

A product page needs its datasheets, manuals and certificates, but a plain file in `pub/media` can be listed, guessed, hot-linked and downloaded a thousand times by a robot. Product Attachments keeps every file outside the public folder, hands it out only through a private link after checking the store view and the customer group, refuses anything that is not what its name says, limits how many downloads one visitor can run at once, and tells you what is downloaded.

## What it does

| | |
| --- | --- |
| **Documents on the product page** | Files per product, in sections, with a label, icon and size for each store view. Shown in a tab, inside an existing tab through a content directive, on the order page and (as links) in order emails. |
| **Secure downloads** | Files are stored outside the web root and served at `/smcfile/get/<token>/<name>`. The content of every upload is checked, double extensions and SVG, HTML and PHP are refused, and every refusal looks the same. |
| **Rules and bulk work** | Automatic rules attach a file to every product that matches conditions; CSV and ZIP import and export with a preview; mass actions. |
| **Download protection** | Limits on simultaneous downloads per visitor and per network, a cookie requirement, and an editable, verified list of search engine robots so the files stay indexable. |
| **Analytics** | Downloads per file, product, store view and customer group, daily totals kept forever, CSV export. No IP address is stored. |
| **Migration** | `smcstylus:attachments:import-amasty` copies Amasty files, labels, product links (on the same store views) and the whole download history. Amasty is only read. |

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6 or later (tested up to 2.4.6-p15)
- PHP 8.1 – 8.4 (tested on 8.1)
- [SMCstylus_MainCore](https://github.com/smcstylus/magento2-main-core) 1.30.5 or later
- Magento's catalog, customer and rule modules, which ship with Magento
- No other module is required. Amasty Product Attachments is optional and is never modified.

## Install

```bash
composer require smcstylus/module-product-attachments
bin/magento module:enable SMCstylus_ProductAttachments
bin/magento setup:upgrade
bin/magento setup:di:compile   # production mode
bin/magento setup:static-content:deploy <your admin locales>   # production mode
bin/magento cache:flush
```

Then:

1. **Catalog → Product Attachments → Files → Add file**, or **Stores → Configuration → SMCstylus → Product Attachments** first.
2. If the theme has a tab manager, add the content directive to the tab that should hold the files (see [Where the files appear](#where-the-files-appear)).
3. If the store redirects visitors by country (GeoIP), exclude the path `/smcfile/` from that redirect.
4. If a CDN or proxy sits in front, bypass its cache for `/smcfile/*`. The answers are per visitor and must never be cached.
5. Coming from Amasty Product Attachments: `bin/magento smcstylus:attachments:import-amasty --dry-run`, read the report, then run it without `--dry-run`.

Update: `composer update smcstylus/module-product-attachments`, then `setup:upgrade`, `setup:di:compile`, `cache:flush`.

## Features

### Files

A file is stored once and shown on any number of products. Upload a file or enter an external link (served as a redirect after the same checks, counted as a download). Each file has a code, a mode (download, or preview in the browser for PDF and images), a section, customer groups (everyone, logged-in only, or chosen groups), and a label, file name and visibility per store view with "use default". Replacing the file gives it a new private link. The list has search, filters and mass actions (activate, deactivate, assign by SKU, delete, export).

<a href="media/readme/files-grid.png"><img src="media/readme/files-grid.png" alt="The files list with filters and mass actions" width="900"></a>

<sub>The files list: products, downloads, groups and state of each file.</sub>

<a href="media/readme/file-form.png"><img src="media/readme/file-form.png" alt="The file form with per store values and the products picker" width="900"></a>

<sub>The file form: per store view values, customer groups and the products picker.</sub>

On the product edit page a **SMCstylus Tools – Product Attachments** section lists the files of the product, lets you add an existing file by search or upload a new one, and sets their order. Each link is for **All Store Views** or for one store view, so a German declaration of performance can show on the German store view only; the same file can have one row per store view, each with its own position. The products of the file form have the same store view choice.

<a href="media/readme/product-admin-section.png"><img src="media/readme/product-admin-section.png" alt="The SMCstylus Tools – Product Attachments section on the product edit page" width="900"></a>

<sub>The SMCstylus Tools – Product Attachments section of a product.</sub>

### Allowed files

By default: pdf, doc, docx, xls, xlsx, ppt, pptx, odt, ods, txt, csv, jpg, jpeg, png, webp and zip, up to 50 MB. The content is checked against the type, not only the extension. Always refused: double extensions such as `x.php.pdf`, SVG, HTML and PHP, files whose content does not match, empty or oversized files, and text files holding scripts. The list is editable in the settings; a type the module cannot check is refused even when listed (fail closed).

### Sections and icons

Sections group files in the tab (code, position, title per store view). Every file extension has an icon: by default a Remix Icon (fill variant) in a color that fits the type (pdf red, Word blue, Excel green, PowerPoint orange, images purple, and so on), drawn inline in the page so visitors load no icon font. On the Icons page you can pick any other Remix icon and color for an extension, or upload an image (validated and re-encoded). "Generate PNG" turns an icon into a 128 x 128 PNG in its current color; the PNG and the Remix icon are both kept and "Use PNG" / "Use icon" switches between them. The icon field, the image checks and the icon markup are Main Core's shared icon kit (Main Core 1.20.0 or newer).

<a href="media/readme/icons-admin.png"><img src="media/readme/icons-admin.png" alt="The Icons page with the default icon and color of every extension" width="900"></a>

<sub>Icons: the icon visitors see, the Remix icon and color, an optional PNG and one line of actions per extension.</sub>

<a href="media/readme/sections.png"><img src="media/readme/sections.png" alt="Sections with titles per store view" width="900"></a>

<sub>Sections with a title for each store view.</sub>

### Automatic rules

A rule attaches one file to every product that matches conditions on any attribute, attribute set, type, SKU or category (directly assigned categories; disabled products match too). Matches are kept current on product save, mass update, import and by a nightly job; a hand-made link always wins over a rule.

<a href="media/readme/rules.png"><img src="media/readme/rules.png" alt="The rule editor with the condition builder" width="900"></a>

<sub>An automatic rule and its conditions.</sub>

### Import and export

CSV or ZIP (CSV plus a `files/` folder), matched by `file_code`, with a row-by-row preview (create, update, no change, error) before anything is written. In the `skus` column a SKU linked for one store view only is written `SKU@store_code`, a position `SKU#3` (both: `SKU@de#3`). Export everything or the selected rows. Unsafe ZIP entries are skipped, spreadsheet formulas are neutralised.

<a href="media/readme/import-export.png"><img src="media/readme/import-export.png" alt="The Import and Export page with a preview" width="900"></a>

<sub>CSV and ZIP preview before the import is applied.</sub>

### Download protection

Simultaneous downloads per visitor (default 3) and per network (default 10, 0 = no limit, at most 50), an optional "cookies required" rule, a per-customer download limit for logged-in customers, and a table of search engine robots (32 rows, editable) verified by reverse DNS, IP ranges or the operator's published list, refreshed daily. Administrators are never limited or counted.

<a href="media/readme/download-protection.png"><img src="media/readme/download-protection.png" alt="The Download Protection settings with the robots table" width="900"></a>

<sub>Download Protection settings and the indexing robots table.</sub>

### Analytics

Reports → Products → Attachments Analytics: period, store view, customer group, robots on or off, a chart per day, week or month, top files and products, and a CSV export. Days are UTC days.

<a href="media/readme/analytics.png"><img src="media/readme/analytics.png" alt="The analytics page with a chart and top files" width="900"></a>

<sub>Downloads per day with the top files and products.</sub>

### Where the files appear

With a plain theme the module adds a tab (title and position in the settings). With a tab manager, put the directive in the tab content instead:

```
{{block class="SMCstylus\ProductAttachments\Block\Product\Attachments" heading="Download the documentation:"}}
```

A CMS widget "Attachments list" shows files by code or section anywhere; do not set a cache lifetime on a CMS block that holds it.

## Configuration

Stores → Configuration → SMCstylus → Product Attachments.

| Setting | Default |
| --- | --- |
| Enable Attachments / Default Mode | Yes / Download |
| Tab: groups, title, position, icons, sizes | all groups / Documents / after the description / Yes / Yes |
| Allowed Extensions | pdf, doc, docx, xls, xlsx, ppt, pptx, odt, ods, txt, csv, jpg, jpeg, png, webp, zip |
| Maximum File Size (MB) | 50 |
| Show on the order page / in order emails | Yes / No (links only) |
| Keep Raw Downloads (months) / Count Robots | 24 (0 = forever) / No |
| Customer download limit (enabled, count, days) | No / 0 / 30 |
| Simultaneous Downloads per Visitor / per Network | 3 / 10 (0 = no limit) |
| Require Cookies to Download | Yes |
| Let Verified Indexing Robots Download Without Cookies | Yes |

## Command line

```bash
bin/magento smcstylus:attachments:import-amasty [--dry-run] [--ids=1,2,3]
bin/magento smcstylus:attachments:import-amasty --restore-link-stores [--dry-run]
bin/magento smcstylus:attachments:aggregate [--from=YYYY-MM-DD] [--to=YYYY-MM-DD]
```

`--restore-link-stores` is for files imported before 1.4.0: it puts their product links back on the Amasty store views and their visibility back to Amasty's, leaving everything else as it is.

## What it does not do

It does not redirect the old Amasty download links: after the switch they stop working and search engines learn the new links as they reindex. It does not attach files to emails (links only), does not store IP addresses, and does not serve a file whose content it cannot check.

## Uninstall

```bash
bin/magento module:disable SMCstylus_ProductAttachments
composer remove smcstylus/module-product-attachments
bin/magento setup:upgrade
```

Left behind: the tables `smcstylus_attachment*`, the settings under `smc_attachments/*`, the files in `var/smcstylus/attachments/` and the icons in `pub/media/smcstylus/attachments/icons/`. All download links stop working.

## Where things are

- **Catalog → Product Attachments** — Files, Sections, Icons, Rules, Import / Export, Analytics, Settings, Help, About
- **Reports → Products → Attachments Analytics**
- **Stores → Configuration → SMCstylus → Product Attachments**
- Log: `var/log/smcstylus_productattachments.log`
- Files: `var/smcstylus/attachments/`
- Cron: aggregation 02:40, rule rebuild 03:30, robot list refresh 04:10

## Links

- Repository: <https://github.com/smcstylus/magento2-product-attachments>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-product-attachments/issues>

## License

MIT. See [LICENSE](LICENSE).

© Mihai Calin Simion · [simion.mihai.calin@gmail.com](mailto:simion.mihai.calin@gmail.com) · [smcstylus.com](https://smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
