# Rolling back Performant Team Directory

This note is for site owners and the people who run their sites. It says how to go back to an earlier zip, what the plugin leaves in the database, and what deactivating and deleting it do. Each claim is checked against the code named in brackets.

## Before you update or roll back

**Check the delete setting first.** Go to Team Members → Settings. If "When the plugin is deleted, also delete the team members, departments and settings" is ticked, deleting the plugin deletes your whole team. It cannot be undone. [`uninstall.php`, `src/Lifecycle.php`]

Keep a copy of the zip of the version you are running, and export your team with Tools → Export → All content (WordPress's own exporter carries members, their photos' references and departments). [`src/PostType.php`, `src/Lifecycle.php`]

## Going back to an earlier zip

1. Go to Plugins → Add New Plugin → Upload Plugin, choose the earlier zip, and click **Replace current with uploaded**. WordPress keeps your settings and members in the database.
2. **Do not use Delete on the Plugins screen, then install the old zip.** Delete runs the uninstall described below. With the delete setting ticked, your team goes first.
3. Check Team Members → Settings and the team on a page.

Versions before 0.2.0 have no member pages. After you go back to one, `/team/` addresses stop working, and the `perfteam_single_pages` option stays in the database, unused. It does no harm. [`src/Lifecycle.php` upgrade step 0.2.0; SPEC §14]

## What the plugin stores

| Item | Where | Made when | Removed when |
| --- | --- | --- | --- |
| Members | posts of type `perfteam_member`, with photo (featured image), short bio (excerpt) and order (`menu_order`) | an editor adds one | the delete setting is ticked and the plugin is deleted, or an editor deletes the member |
| Departments | terms of `perfteam_dept` | an editor adds one | the same as members |
| Details | post meta `perfteam_role`, `perfteam_email`, `perfteam_show_email`, `perfteam_phone`, `perfteam_show_phone`, `perfteam_links` | an editor fills in a member's Details box | the same as members; deleting a member removes its details |
| Delete setting | option `perfteam_delete_data` | first save of the setting | always, on delete |
| Member pages setting (0.2.0) | option `perfteam_single_pages` | activation, or the first save of the setting | always, on delete |
| Version stamp | option `perfteam_db_version` | activation | always, on delete |
| Errors from a failed Details save | transient `perfteam_errors_…` | a failed save | after one minute, or on delete |
| Rewrite rules | WordPress's `rewrite_rules` option, while member pages are on | saving the member pages setting | rebuilt by WordPress; cleared on deactivate |

The plugin creates no tables, no scheduled events and no folder in the uploads. Photos are ordinary Media Library images, and the plugin never deletes them. [SPEC §9 data table; `src/Admin/DetailsBox.php`; `src/Lifecycle.php`]

## What deactivating does

Deactivating deletes **nothing**. Members, departments, details and the settings stay in the database, and deactivating then reactivating brings everything back. [`src/Lifecycle.php::deactivate`]

While the plugin is off:

- **The block** is not registered, so it prints nothing on the page. The editor shows it as an unavailable block.
- **The shortcode** is not registered, so `[perfteam_directory]` shows as its own text on the page. Take it out of your content before you deactivate. [`src/Shortcode.php`]
- **Member pages** stop: the `/team/` addresses go to the 404 page. The stored rewrite rules are cleared when member pages are on, so the `team/` rule leaves with the plugin. [`src/Lifecycle.php::deactivate`]

## What deleting the plugin does

Deleting runs `uninstall.php`, one site at a time on a multisite network, using each site's own delete setting.

**Always, whatever the setting:** the options `perfteam_delete_data`, `perfteam_single_pages` and `perfteam_db_version`, and every `perfteam_` transient go. [`src/Lifecycle.php::uninstall_site`]

**Only when "also delete the team members, departments and settings" is ticked:**

- every member, in any status (published, draft, pending, private, trash), with its meta;
- every department and its links to members;
- the details meta listed above.

The Media Library's photos stay. [`src/Lifecycle.php::delete_members`, `delete_departments`]

This cannot be undone. Export first (see above), or keep the zip and the database backup you rely on.
