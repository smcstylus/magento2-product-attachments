<?php
/**
 * SMCstylus_ProductAttachments – Help page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */

declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\Help;

use SMCstylus\MainCore\Block\Adminhtml\AbstractHelp;

class Index extends AbstractHelp
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_ProductAttachments';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-attachment-2';
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_attachments']);
    }

    /**
     * @inheritdoc
     */
    public function getAboutUrl(): ?string
    {
        return $this->getUrl('smcattachments/about/index');
    }

    /**
     * @inheritdoc
     */
    public function getDocSections(): array
    {
        return [
            [
                'id' => 'overview',
                'title' => (string)__('1. Overview'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Product Attachments puts documents (datasheets, manuals, certificates, images) on product pages. Every file is kept outside the public folder and is downloaded only through a private link of the form `/smcfile/get/<token>/<file name>`; nobody can guess or list these links.')],
                    ['type' => 'p', 'text' => (string)__('The menu is Catalog > Product Attachments (SMCstylus Modules): Files, Sections, Icons, Rules, Import / Export, Analytics, Settings, Help and About. Analytics is also under Reports > Products. Each screen is explained below.')],
                ],
            ],
            [
                'id' => 'files',
                'title' => (string)__('2. Files: the list and the form'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('A file is stored once and can be shown on many products. The list shows the code, the label, the type, the size, how many products use it, how many times it was downloaded, who sees it and whether it is active. Search, filters and the mass actions Activate, Deactivate, Assign to products by SKU, Delete, Export CSV and Export ZIP work on the selected rows, or on every row that matches the search when you choose Select All.')],
                    ['type' => 'h3', 'text' => (string)__('Adding and editing a file')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Add file: upload a file from your computer, or enter an external link (a web address). A link is not stored here; the visitor is sent to it after the same checks as a file, and it counts as a download.'),
                        (string)__('Code: a short unique name (the same code is used by the CSV, the widget and the rules). Label: the name visitors see. File name: the name the browser saves it under; empty uses the label.'),
                        (string)__('Mode: Download saves the file; Preview in the browser opens it in the tab, but only for PDF, PNG, JPEG and WebP (every other type is always downloaded).'),
                        (string)__('Section: where the file is listed on the product page (see Sections). Active: an inactive file is hidden and its link answers 404. Needs review: set by the Amasty import for files that need a human look; untick it when you have checked the file.'),
                        (string)__('Replace file: upload a new version. The file gets a new private link and the old link stops working; the label, products and statistics stay.'),
                        (string)__('Customer groups: who may see and download it (Everyone, Logged-in customers only, or chosen groups).'),
                        (string)__('Per store view: label, file name and Visible, each with Use default. Untick Use default to give one store view its own text (for example the German label) or to hide the file there.'),
                        (string)__('Products: search by SKU or name and add them, set the order with the position number, or paste a list of SKUs. The "Open the file" link on an existing file shows it as an administrator (it is not counted and not limited); the public link is shown as text.'),
                        (string)__('Each product row has a store view: All Store Views, or one store view to show the file on that product only there. Pasted SKUs are added for All Store Views.'),
                    ]],
                    ['type' => 'note', 'text' => (string)__('Deleting a file removes it from the server and from every product. This cannot be undone; use Deactivate to hide a file for a while.')],
                    ['type' => 'note', 'text' => (string)__('Deleting a file also deletes its download history, so it disappears from the Analytics totals.')],
                ],
            ],
            [
                'id' => 'allowed',
                'title' => (string)__('3. Allowed files'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Only these file types can be uploaded by default: pdf, doc, docx, xls, xlsx, ppt, pptx, odt, ods, txt, csv, jpg, jpeg, png, webp and zip. The default maximum size is 50 MB per file.')],
                    ['type' => 'p', 'text' => (string)__('The content is checked, not only the name. A file called report.pdf must really be a PDF; Office files must be real Office or OpenDocument files; images must really be that image type; txt and csv files must be plain text without scripts. A renamed file is refused with the reason shown on the form.')],
                    ['type' => 'h3', 'text' => (string)__('Always refused')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Names with a double extension such as x.php.pdf: any part of the name that is php, phtml, phar, html, htm, js, svg, shtml, cgi, pl, py, sh or exe makes the file refused, whatever the last extension is.'),
                        (string)__('SVG, HTML and PHP files, always, even if their type is added to the list.'),
                        (string)__('A file whose content does not match its extension, an empty file, a file above the maximum size, and a txt or csv file that contains script, PHP or HTML tags.'),
                    ]],
                    ['type' => 'p', 'text' => (string)__('To change the list or the size, go to Stores > Configuration > SMCstylus > Product Attachments > Uploads (Allowed Extensions, Maximum File Size). You can remove types from the list at any time. A type can be added only if the module knows how to check its content; any other type, for example mp4 or rtf, is refused even when it is in the list (it fails closed). The PHP and web server upload limits still apply on top of the maximum size.')],
                ],
            ],
            [
                'id' => 'product',
                'title' => (string)__('4. On the product: the SMCstylus Tools – Product Attachments section'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('The product edit page has a SMCstylus Tools – Product Attachments section (for administrators who may edit files). It lists the files of the product with their position, lets you remove one, add an existing file by searching it, or upload a new one. Changes are saved with the product. A file uploaded here exists at once as an active file even if you leave the product without saving; it is then simply not linked to any product.')],
                    ['type' => 'p', 'text' => (string)__('Each row has a store view. All Store Views shows the file on the product in every store view; a store view shows it there only. The same file can have one row per store view, each with its own position; in a store view its own row wins over the All Store Views one.')],
                    ['type' => 'p', 'text' => (string)__('The product grid has an Attachments column with the number of distinct active files of each product (hand-made and from rules). Duplicating a product copies its hand-made file links.')],
                ],
            ],
            [
                'id' => 'sections',
                'title' => (string)__('5. Sections'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Sections group the files in the tab, for example Manuals and Certificates. A section has a code, a position and a title for each store view (Use default keeps the default title). Files without a section are listed first, then the sections by position. Deleting a section keeps its files; they simply become unsectioned.')],
                ],
            ],
            [
                'id' => 'icons',
                'title' => (string)__('6. Icons'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('An icon is the small picture shown before a file in the tab, one per extension (for example pdf). Until you choose another, every extension shows a default Remix Icon (fill variant) in a color that fits the file type. The icon is drawn inside the page, so visitors load no icon font. The setting Show File Icon turns icons off.')],
                    ['type' => 'table', 'head' => [(string)__('Extensions'), (string)__('Default icon'), (string)__('Default color')], 'rows' => [
                        ['pdf', 'file-pdf-2-fill', '#d93a2f'],
                        ['doc, docx, odt', 'file-word-2-fill', '#2b6cb0'],
                        ['xls, xlsx, ods, csv', 'file-excel-2-fill', '#2f855a'],
                        ['ppt, pptx', 'file-ppt-2-fill', '#dd6b20'],
                        ['txt', 'file-text-fill', '#64748b'],
                        ['jpg, jpeg, png, webp', 'file-image-fill', '#805ad5'],
                        ['zip', 'file-zip-fill', '#6b7280'],
                        [(string)__('External links (link)'), 'external-link-fill', '#4b5563'],
                        [(string)__('Any other extension (other)'), 'file-3-fill', '#6b7280'],
                    ]],
                    ['type' => 'p', 'text' => (string)__('To change an icon, open Icons and press Change on its extension (or add an extension). Either choose any Remix icon with the icon browser and pick a color, or upload an image: PNG, JPEG or WebP up to 512 KB and 512 x 512 pixels; SVG and GIF are refused, and the image is re-encoded on the server. In the PNG column, Generate PNG draws the extension\'s Remix icon in its color as a 128 x 128 PNG with a transparent background and uses it from then on (handy where an inline SVG is not wanted); the PNG and the Remix icon are both kept, so Use PNG / Use icon switches between them at any time and Delete PNG removes the picture. Reset to default removes all your choices for the extension.')],
                    ['type' => 'p', 'text' => (string)__('The Amasty icons are not imported: after a migration every extension shows its default icon until you choose another.')],
                ],
            ],
            [
                'id' => 'rules',
                'title' => (string)__('7. Automatic rules'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('A rule adds one file to every product that matches its conditions, so you do not link the same datasheet by hand to hundreds of products. Build the conditions like a catalog price rule: any product attribute, attribute set, product type, SKU or category. A rule needs a name, a file, a priority (the lower number is listed first) and at least one condition; a rule without conditions is refused, it never means every product.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Category means the categories the product is directly assigned to; products of subcategories do not match unless they are also assigned to the category itself. Attribute values are read on the default scope.'),
                        (string)__('Disabled products match too, so the file is already there when the product is switched on.'),
                        (string)__('A file linked by hand to a product always wins over a rule for the same file, including its position. A rule-linked file is not copied when a product is duplicated; rules decide again when the copy is saved.'),
                        (string)__('Matches are kept up to date when a rule is saved or applied, when a product is saved, changed in bulk or imported, and by a nightly rebuild at 03:30. Apply now on the rules list recalculates one rule at once.'),
                    ]],
                ],
            ],
            [
                'id' => 'importexport',
                'title' => (string)__('8. Import / Export (CSV and ZIP)'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Use it to create or change many files in a spreadsheet. Export first (all files from the Import / Export page, or the selected rows of the Files list, as CSV or as ZIP with the files), edit the CSV, then upload it. Files are matched by the `file_code` column: an existing code is updated, a new code is created.')],
                    ['type' => 'table', 'head' => [(string)__('Column'), (string)__('Meaning')], 'rows' => [
                        [(string)__('file_code'), (string)__('Unique code of the file (required).')],
                        [(string)__('type, file, url'), (string)__('file or link; the file name inside the ZIP (`files/...`); the web address of a link. The type of an existing file cannot change.')],
                        [(string)__('mode, section, active'), (string)__('download or inline; a section code; 1 or 0.')],
                        [(string)__('groups, skus'), (string)__('Customer group codes and product SKUs, separated by `|`; a SKU linked for one store view only is `SKU@store_code`, and a SKU can carry its position as `SKU#3` (both: `SKU@de#3`).')],
                        [(string)__('label, filename, visible'), (string)__('Default values; add a store view code in brackets for a store view value, for example `label[de]`. An empty store cell means Use default.')],
                    ]],
                    ['type' => 'ul', 'items' => [
                        (string)__('A column you leave out changes nothing; a column that is present with an empty cell clears that value.'),
                        (string)__('Upload the CSV, or a ZIP that holds one CSV and a `files/` folder. You always get a preview first: each row is shown as Create, Update, No change or Error, with the reasons. Nothing is written until you press Apply; Discard throws the upload away. A bad row is rejected on its own, the others still apply.'),
                        (string)__('An unknown SKU is a warning, not an error: the other SKUs of the row are applied. On an existing file, an unknown SKU leaves that file\'s product links unchanged.'),
                        (string)__('Limits: CSV up to 20 MB and 5000 rows; ZIP up to ten times the maximum file size, 500 entries, one CSV. Unsafe entries (paths with `..`, absolute paths, links) are skipped and reported. A new file needs a ZIP; a CSV alone can only change existing files and links. A new file on an existing code replaces the stored file.'),
                        (string)__('Exporting needs both the Import and Export permission and the Files permission. Cells that start with = + - @ get an apostrophe so a spreadsheet never runs them as a formula.'),
                    ]],
                ],
            ],
            [
                'id' => 'amasty',
                'title' => (string)__('9. Import from Amasty'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('This moves everything from Amasty Product Attachments into this module. Amasty is only read, never changed: its tables and files stay as they are, so you can go back. The import runs from the command line only (it copies many files), the Import / Export page shows the numbers and runs the dry-run report.')],
                    ['type' => 'ol', 'items' => [
                        (string)__('Dry-run first: `bin/magento smcstylus:attachments:import-amasty --dry-run` (or the Run dry-run button on the page). Nothing is written; the report counts the files, products, store values and downloads and lists every problem.'),
                        (string)__('Then the real import: `bin/magento smcstylus:attachments:import-amasty` (optionally `--ids=1,2,3` for some files only). It can be run again safely: files already imported are skipped.'),
                        (string)__('Check the result: the numbers of the report, then the Files list. Files that failed a check are imported inactive with Needs review and the reason in the report.'),
                    ]],
                    ['type' => 'h3', 'text' => (string)__('What is kept')],
                    ['type' => 'p', 'text' => (string)__('The files themselves (byte for byte), labels and file names, the products each file is linked to with their order, the values per store view (a link saved for one store view stays visible in that store view only, as before) and the whole download history with its dates. Category links are not imported (Amasty did not use them). Files with a mixed scope are imported inactive and marked Needs review, with a warning that names the dropped values.')],
                    ['type' => 'warn', 'text' => (string)__('The old Amasty download links are NOT redirected. After the switch they stop working and answer an error; search engines learn the new links over time as they reindex the product pages. Do not expect old bookmarks or old links in emails to keep working.')],
                ],
            ],
            [
                'id' => 'analytics',
                'title' => (string)__('10. Analytics'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Analytics (also under Reports > Products) shows how often files are downloaded: totals, a line chart per day, week or month, the top files, the top products, and the split by store view and by customer group. Pick a period (7, 30 or 90 days, a year, all time or your own dates), a store view or a customer group, and choose whether robots are counted. The current view can be downloaded as a CSV.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Days are UTC calendar days, not the store time zone, so a download just after local midnight may belong to the previous day.'),
                        (string)__('Every download is stored with its time, store view, customer group and kind of visitor (browser, robot, unknown). No IP address is stored. Today is shown from the raw rows; each night (02:40) the finished days are added up into daily totals.'),
                        (string)__('Retention: the daily totals are kept forever. The raw rows are deleted after the number of months in Settings > Analytics (24 by default, 0 keeps them forever), always in whole days that were added up first, so deleting never lowers a total.'),
                        (string)__('Downloads by an administrator who opens a file from the admin are never counted. Command line: `bin/magento smcstylus:attachments:aggregate [--from=YYYY-MM-DD] [--to=YYYY-MM-DD]` recounts the daily totals.'),
                    ]],
                ],
            ],
            [
                'id' => 'visibility',
                'title' => (string)__('11. Who sees a file'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('A visitor sees a file in the tab, and can download it, only when all of this is true:')],
                    ['type' => 'ul', 'items' => [
                        (string)__('The module is enabled (Settings > General), and the file is active.'),
                        (string)__('The file is Visible for the store view the visitor is in (a store view value wins over the default).'),
                        (string)__('On a product page: the file is linked to the product for All Store Views or for the store view the visitor is in, or a rule adds it.'),
                        (string)__('The customer group of the visitor is among the groups of the file (no group chosen means everyone) and among the groups that see the tab (Settings > Product Page Tab; nothing selected means all groups).'),
                        (string)__('If the customer download limit is on, the customer has not used it up (see Download Protection).'),
                    ]],
                    ['type' => 'p', 'text' => (string)__('A link that fails any of these answers the same plain "Not found" page as a link that never existed, so nobody can find out which files exist. The files of a disabled product are still served at their link.')],
                ],
            ],
            [
                'id' => 'placement',
                'title' => (string)__('12. How files appear on the site'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('The files are shown in the product page under a tab. On this store the theme tab manager (TabManager) decides which tabs exist, so the files are shown inside the existing tab "Detalii tehnice" (technical details). The tab content contains this directive, written for each store view:')],
                    ['type' => 'code', 'text' => '{{block class="SMCstylus\\ProductAttachments\\Block\\Product\\Attachments" heading="Download the product documentation:"}}'],
                    ['type' => 'ul', 'items' => [
                        (string)__('Edit the heading text there (Content in TabManager > the tab "date-produs", one value per store view). The heading is shown only when the product has files.'),
                        (string)__('Alternative, a tab of its own: in TabManager add a tab of type Theme with the child `smcstylus_attachments`, and then take the directive out of "Detalii tehnice". Do not use both, or the files appear twice.'),
                        (string)__('Without a tab manager the module adds its own tab. Its title, position (After the description or Last tab), the groups that see it, and whether icons and sizes show are in Settings > Product Page Tab. These are ignored when the tab manager controls the tabs.'),
                        (string)__('Orders: the files of the ordered products can be listed on the customer order page and, as links only (nothing is attached), in order emails (Settings > Orders and Emails).'),
                    ]],
                    ['type' => 'h3', 'text' => (string)__('The widget')],
                    ['type' => 'p', 'text' => (string)__('Content > Widgets (or Insert Widget in a CMS page or block) has the widget "Attachments list". It lists files anywhere: give a heading, a list of file codes (in that order), a section code, or both (listed codes first, then the other files of the section). The same visibility rules apply. At most 100 codes.')],
                    ['type' => 'warn', 'text' => (string)__('Do not set a cache lifetime on a CMS block that holds the widget. The page cache is cleaned when files change, but a block cache lifetime would keep showing the old list.')],
                ],
            ],
            [
                'id' => 'protection',
                'title' => (string)__('13. Download protection'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Download protection keeps robots and download tools from hammering the server. Settings are in Stores > Configuration > SMCstylus > Product Attachments > Download Protection.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Simultaneous Downloads per Visitor (default 3): how many files one visitor can have downloading at the same moment. A visitor is a logged-in customer or, for a guest, the browser (a random cookie). The next download is refused with "Too many downloads at once" until one finishes. 0 means no limit; the highest value is 50.'),
                        (string)__('Simultaneous Downloads per Network (default 10): the same for everyone behind one internet address, which also catches clients that refuse cookies. Verified robots are limited by this too. The address is hashed and never stored. 0 means no limit; the highest value is 50.'),
                        (string)__('Require Cookies to Download (default Yes): a visitor whose browser refuses cookies sees "Enable cookies to download this file" instead of the file. The cookie `smcatt_dev` is a random code, signed, kept until the browser closes and linked to nothing. Links to other websites are not affected.'),
                        (string)__('Let Verified Indexing Robots Download Without Cookies (default Yes): keeps your files searchable. A robot is accepted only when its user-agent matches a row of the Indexing Robots table AND its address is proven. A verified robot needs no cookie and skips the per-visitor limit, but stays under the per-network limit.'),
                        (string)__('Administrators are never limited and never counted: opening a file with the admin "Open the file" link bypasses the limits, the cookie rule and the statistics.'),
                        (string)__('Download Limit for logged-in customers (Settings > Download Limit, off by default): a customer may download the same file only a set number of times in a set number of days (every served download counts, whatever the browser says). The next one is refused with the same "Not found" page as any other refusal. Guests are never limited by this.'),
                    ]],
                    ['type' => 'h3', 'text' => (string)__('The Indexing Robots table')],
                    ['type' => 'p', 'text' => (string)__('The table is editable and comes filled with the known search engines and crawlers. Each row has a name, the text its user-agent contains, and the ways to prove the address, then an Active switch. A robot is verified when the user-agent matches AND the address is proven by any one of the methods below. An active row needs at least one method.')],
                    ['type' => 'table', 'head' => [(string)__('Method'), (string)__('How the address is proven')], 'rows' => [
                        [(string)__('Host ends in'), (string)__('Reverse DNS of the address ends with a listed domain and a forward lookup returns the same address (for example googlebot.com).')],
                        [(string)__('IP ranges'), (string)__('The address is inside a listed range (IPv4 or IPv6, CIDR form such as 66.249.64.0/19, or single addresses).')],
                        [(string)__('Official IP list URL'), (string)__('An https address of the list the robot\'s operator publishes (JSON). It is downloaded every day at 04:10; if a download fails the previous list is kept.')],
                    ]],
                    ['type' => 'ul', 'items' => [
                        (string)__('A robot whose operator publishes nothing that can be checked is kept as an inactive row (a reminder). Do not activate it without adding a method: a user-agent alone proves nothing, anyone can write it.'),
                        (string)__('Results are remembered for 24 hours (5 minutes when not found). At most one reverse DNS lookup is made per request, and ranges wider than /8 (IPv4) or /16 (IPv6) are refused.'),
                        (string)__('A download refused because of a limit shows a plain page (429, "Too many downloads at once", try again in a few seconds). Links to other websites, HEAD requests and "not modified" answers do not use a slot.'),
                    ]],
                ],
            ],
            [
                'id' => 'settings',
                'title' => (string)__('14. Settings'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Stores > Configuration > SMCstylus > Product Attachments. The groups are:')],
                    ['type' => 'table', 'head' => [(string)__('Group'), (string)__('What it sets')], 'rows' => [
                        [(string)__('General'), (string)__('Enable Attachments (off hides the tab and answers 404 for every download) and the default mode of a new file.')],
                        [(string)__('Product Page Tab'), (string)__('Groups that see the tab, its title, position, and whether icons and sizes show.')],
                        [(string)__('Uploads'), (string)__('Allowed Extensions and Maximum File Size (see Allowed files).')],
                        [(string)__('Orders and Emails'), (string)__('Show on the order page (yes by default) and in order emails (no by default, links only).')],
                        [(string)__('Analytics'), (string)__('Months of raw downloads to keep (24; 0 forever) and whether robots are counted (no by default).')],
                        [(string)__('Download Limit'), (string)__('The per-customer limit for logged-in customers.')],
                        [(string)__('Download Protection'), (string)__('Simultaneous limits, the cookie rule and the Indexing Robots table.')],
                    ]],
                    ['type' => 'note', 'text' => (string)__('Saving the settings cleans the product page cache, so the change shows at once.')],
                ],
            ],
            [
                'id' => 'security',
                'title' => (string)__('15. Security notes'),
                'blocks' => [
                    ['type' => 'ul', 'items' => [
                        (string)__('Files are stored outside the public folder, under a random name, and are served by the module only through the private link. The link is never cached by the page cache or the CDN.'),
                        (string)__('Every file is sent with its fixed type, a no-sniff header and a restrictive content policy, and is a download unless it is a PDF or an image shown in the browser, so a hidden script in an upload cannot run on your site.'),
                        (string)__('A refused link, a hidden file, a missing file and a wrong token all give the same answer. IP addresses are never stored; the network limit uses a hash that lives only while the download runs.'),
                        (string)__('External links open in a new tab with `noopener noreferrer nofollow` and are marked with an arrow. Only web addresses starting with http or https are accepted.'),
                        (string)__('If the shop sits behind a country redirect (GeoIP), exclude the path `/smcfile/`, or robots and visitors are sent to another address instead of the file.'),
                    ]],
                ],
            ],
            [
                'id' => 'permissions',
                'title' => (string)__('16. Permissions'),
                'blocks' => [
                    ['type' => 'table', 'head' => [(string)__('Permission'), (string)__('Allows')], 'rows' => [
                        [(string)__('View and Edit Files'), (string)__('The files list and form, the product\'s SMCstylus Tools – Product Attachments section and the Help page.')],
                        [(string)__('Delete Files and Mass Actions'), (string)__('Delete files and run the mass actions.')],
                        [(string)__('Sections, Icons, Automatic Rules'), (string)__('Each screen has its own permission.')],
                        [(string)__('Import and Export'), (string)__('The Import / Export page; exporting also needs the Files permission.')],
                        [(string)__('Download Analytics'), (string)__('The Analytics page.')],
                        [(string)__('Configuration'), (string)__('The settings page.')],
                    ]],
                ],
            ],
        ];
    }
}
