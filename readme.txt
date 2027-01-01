=== Performant Team Directory ===
Contributors: performantweb
Tags: team members, staff directory, team page, department, accessible
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A fast, accessible team page: staff with photo, role and contact details, in a grid or list, filtered by department. No slider.

== Description ==

Performant Team Directory is in development and not yet released.

Team Members → Settings has two checkboxes: whether deleting the plugin also deletes your team, and whether each member gets a page of their own (off by default).

= The Team Directory block =

Add the "Team Directory" block to any page. Settings: layout (grid or list), members per line (1 to 5, grid only), department, order (your own order, by name, or random; a page-cache plugin may show the same random order to every visitor until the cache is cleared), show bio, show contact details, show the department filter, and the heading level for names (2 to 4). The filter is made of plain links and needs no JavaScript. A list shows up to 100 members; administrators see a note when it is cut. The stylesheet loads only on pages that have the block.

= A page for each member =

Team Members → Settings has a checkbox, "Give each member a page of their own". It is off by default. When it is on, each published member has a page at `/team/<name>/`, showing their photo, role, departments, bio and the contact details you chose to show. The Team Directory block and the shortcode have a "Link names to member pages" option (`link_to_page` in the shortcode); names are plain text while the setting is off. The pages are left out of the sitemap and print no `Person` data. Draft, pending, private and password-protected members get a "not found" page for visitors. Switching the setting off hides the pages again and keeps your members.

Each member also has the editor, for a longer bio. When there is one, the member's page shows it in place of the short bio; the cards in the block and the shortcode always show the short bio (the Excerpt box), never the longer one. With no longer bio, the page shows the short bio as before.

= Privacy =

A team page shows personal details. Get each person's agreement before you publish their details. To take a person off the page but keep their details, set them to Draft. To remove their data, delete their member post; the photo stays in the Media Library, so delete it there too.

The longer bio is printed as you typed it, like any post content; only the contact email field is encoded. The longer bio of a published member is also given by the site's REST API.

== Frequently Asked Questions ==

= What happens to my team when I delete the plugin? =

By default, nothing is lost: deleting the plugin removes only its own settings (the "delete data" setting, the member-pages setting, the version stamp and cached values). Your members, departments and their details stay in the database, so installing the plugin again brings them back.

If you tick "When the plugin is deleted, also delete the team members, departments and settings" under Team Members → Settings, deleting the plugin also removes every team member (in any status, including drafts and trash), every department, and all members' details. Photos stay in your Media Library either way.

= Can I use it without the block editor? =

Yes. Put `[perfteam_directory]` in a classic editor, a Text widget or a page builder that runs shortcodes. It prints exactly what the block prints. Attributes: `layout` (grid or list), `columns` (1 to 5), `department` (a department's slug), `order_by` (manual, name or random), `show_bio`, `show_contact`, `show_filter` (yes or no), `heading_level` (2 to 4) and `link_to_page` (yes or no; it links names only when member pages are on). Example: `[perfteam_directory layout="list" show_bio="no" order_by="name"]`.

== Changelog ==

= 0.3.0 =
* New: a longer bio for each member, written in the editor. It shows on the member's own page in place of the short bio; the cards in the block and the shortcode keep the short bio.
* Member pages: when a member's name changes, the old `/team/<name>/` address redirects to the new one. A draft, pending, private or password-protected member's old address shows "not found" and does not redirect.
= 0.2.0 =
* New: a page for each member, at `/team/<name>/`. Off by default; turn it on under Team Members → Settings. It shows the photo, role, departments, bio and the contact details you chose to show. Drafts, pending, private and password-protected members get a "not found" page, and member pages are not added to your sitemap.
* New: "Link names to member pages" on the Team Directory block and on the shortcode.
* New: order the team at random in the block and the shortcode. A page-cache plugin may show the same random order to every visitor until its cache is cleared.
* New: the `[perfteam_directory]` shortcode, for classic editors, text widgets and page builders that run shortcodes. It shows the same team page as the block.

= 0.1.0 =
* The Team Directory block: a grid or a list, filtered by department with plain links that need no JavaScript. No slider and no front-end script.
* Team Members: each person's name, role, photo, department, short bio, and optional email, phone and up to six links. Contact details show only when you switch them on for that person.
* Team Members → Settings: a checkbox for whether deleting the plugin also deletes your team, and suggested text for your privacy policy.
* The Team Members list shows photo, role and order columns; order can be sorted.
* Deactivating the plugin deletes nothing. Deleting it removes only its own settings, unless you chose to delete the team too.
