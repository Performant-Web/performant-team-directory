=== Performant Team Directory ===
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

Team Members → Settings has one checkbox: whether deleting the plugin also deletes your team.

= The Team Directory block =

Add the "Team Directory" block to any page. Settings: layout (grid or list), members per line (1 to 5, grid only), department, order (your own order, by name, or random; a page-cache plugin may show the same random order to every visitor until the cache is cleared), show bio, show contact details, show the department filter, and the heading level for names (2 to 4). The filter is made of plain links and needs no JavaScript. A list shows up to 100 members; administrators see a note when it is cut. The stylesheet loads only on pages that have the block.

= A page for each member =

Team Members → Settings has a checkbox, "Give each member a page of their own". It is off by default. When it is on, each published member has a page at `/team/<name>/`, showing their photo, role, departments, bio and the contact details you chose to show. The Team Directory block and the shortcode have a "link names to the member's page" option (`link_to_page` in the shortcode). The pages are left out of the sitemap and print no `Person` data. Draft, pending, private and password-protected members get a "not found" page for visitors. Switching the setting off hides the pages again and keeps your members.

= Privacy =

A team page shows personal details. Get each person's agreement before you publish their details. To remove a person's data, delete their member post.

== Frequently Asked Questions ==

= What happens to my team when I delete the plugin? =

By default, nothing is lost: deleting the plugin removes only its own settings (the "delete data" setting, the version stamp and cached values). Your members, departments and their details stay in the database, so installing the plugin again brings them back.

If you tick "When the plugin is deleted, also delete the team members, departments and settings" under Team Members → Settings, deleting the plugin also removes every team member (in any status, including drafts and trash), every department, and all members' details. Photos stay in your Media Library either way.

= Can I use it without the block editor? =

Yes. Put `[perfteam_directory]` in a classic editor, a Text widget or a page builder that runs shortcodes. It prints exactly what the block prints. Attributes: `layout` (grid or list), `columns` (1 to 5), `department` (a department's slug), `order_by` (manual, name or random), `show_bio`, `show_contact`, `show_filter` (yes or no) and `heading_level` (2 to 4). Example: `[perfteam_directory layout="list" show_bio="no" order_by="name"]`.

== Changelog ==

= 0.2.0 =
* Team Members → Settings: a checkbox, "Give each member a page of their own" (off by default). The pages themselves come next.

= 0.1.0 =
* A department named `0` lists its members and filters like any other.
* Team Members → Settings: one checkbox, whether deleting the plugin also deletes your team; and a suggested text for your privacy policy.
* The REST API no longer returns a password-protected member to a visitor on the single-item route; it returns the same 404 as a missing member.
* The Team Directory block: grid or list, department filter, no front-end script.
* In development.
* The Details box on the member screen: role, email, phone and links.
* The member list shows a photo, role and order column; order is sortable.
* Lifecycle: version stamp, deactivation that deletes nothing, and uninstall.
