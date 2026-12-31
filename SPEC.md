# SPEC: Performant Team Directory

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-team-directory` (free on WordPress.org: yes, the API said "Plugin not found" on 2026-12-25; recheck before submission) |
| Status | approved 2026-12-25 |
| Category | business-sites |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-team-directory.md` (figures of 2026-12-25) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfteam_` (options, hooks, post type, taxonomy, meta); namespace `Performant\TeamDirectory`; block `performant/team-directory` |

## 1. One-liner

A fast, accessible team page: staff with photo, role and contact details, in a grid or list, filtered by department. No slider.

(121 characters.)

## 2. The problem and who has it

Nearly every business site has a "Meet the team" page. The owner wants staff listed with a photo, a role and a way to reach them, grouped by department, without a slider library, heavy photos or a page that fails keyboard and screen-reader users. The leading free plugins are alive but thin, and reviewers say so.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Office manager or site owner | Add people, put the team on a page, keep it current as people join and leave | A new person is on the page in two minutes; a leaver comes off by switching them to draft |
| Site visitor | Find the right person or department and how to reach them | Reads on a phone, uses the keyboard, finds the department in one tap |
| Developer | Use the same people in a theme | A documented post type and filters; no template to fight |

## 3. Evidence: the pains we fix

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "Not WCAG compliant" | [Team Members, one- and two-star reviews](https://wordpress.org/support/plugin/team-members/reviews/?filter=1) | Real list markup with headings and links, a filter made of links, alt text from the Media Library, visible focus (F6) |
| P2 | "Very limited possibilities"; "Not even telephone number?" (11 of 53 ratings are 1 or 2 stars, 21%, read 2026-12-25) | [one-star](https://wordpress.org/support/plugin/team-members/reviews/?filter=1), [two-star](https://wordpress.org/support/plugin/team-members/reviews/?filter=2) | Role, department, optional email, phone and up to six links, all free (F1) |
| P3 | "Can't Use Media Library Images" | [Team Members reviews](https://wordpress.org/support/plugin/team-members/reviews/?filter=1) | The photo is the post's featured image, picked from the Media Library (F1) |
| P4 | Blurry photos (one title); the research also lists huge photos as the common weight problem | [Team Members reviews](https://wordpress.org/support/plugin/team-members/reviews/?filter=1) | One sized image with `width`, `height`, `srcset` and `sizes`, lazy-loaded below the fold; no slider script (F3, F8) |
| P5 | Staff emails get harvested by bots (the research's risk; no review quoted) | none; a design rule, see §6 | The address is never in the page as plain text, and is off until the owner turns it on for that person (F5) |

## 4. Competitors and our angle

Figures from the WordPress.org API and plugin pages, read 2026-12-25. Nothing here states what a company intends.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Team Members](https://wordpress.org/plugins/team-members/) | 20,000+ | 2026-12-08 | 84% (53 ratings) | Free version has no stated limit; first and last name, bio, photo and social links; 1 to 5 members per line; default or random order; a shortcode; reorder at any time | Its page lists picture-on-hover, equal heights, import and export, hiding members and an info reveal box as Pro. Reviews: "Not WCAG compliant", "Can't Use Media Library Images" |
| [Team – Team Members Showcase](https://wordpress.org/plugins/tlp-team/) | 10,000+ | 2026-12-22 | 92% (66 ratings) | Grid, slider and filterable layouts; a shortcode and an Elementor widget; JSON and XML import; a custom details page | Its layouts include a slider; its description (read in part) makes no WCAG claim |

**Our angle in one sentence:** the same team page, with no slider, every field free, a filter that needs no script, and markup you can use with a keyboard.

**Parity with the closest competitor's free version** (Team Members, page read 2026-12-25; TLP Team's page read the same day for the layout rows):

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Name, bio, photo, social links | v0.1 | F1 |
| Several teams | v0.1, as departments | F2 |
| Members per line, 1 to 5 | v0.1, 1 to 5 columns (grid) | F3 |
| Default or random order | v0.1 manual order and name; random later | F2, F3 |
| Reorder members at any time | v0.1 (order field on the member) | F2 |
| A shortcode | later; v0.1 is a block only | §7 |
| A colour setting | not doing: the theme's colours and the block's own colour support | F3 |
| Grid layout | v0.1 | F3 |
| List layout (the other leaders' common layouts) | v0.1 | F3 |
| Filterable layout (TLP Team) | v0.1, by department, with no script | F4 |
| Slider layout (TLP Team) | not doing | §7 |
| An Elementor widget (TLP Team) | later; the block works in the block editor only | §7 |
| JSON or XML import (TLP Team) | later; WordPress's own importer and exporter carry the posts | §7 |
| A details page for each person | later | §7 |

**v0.2 parity** (the rows above that say "later", now written; v0.1 rows are unchanged):

| Their free version | Ours | Where |
| --- | --- | --- |
| Default or random order | **v0.2** random order, as a block choice | F9 |
| A shortcode | **v0.2** one shortcode that prints the block's output | F10 |
| A details page for each person | **v0.2** a page for each member, off until the owner turns it on | F11 |
| An Elementor widget (TLP Team) | not doing (Mike decided no on #52); the shortcode of F10 is the way in | F10 |
| JSON or XML import (TLP Team) | not doing (Mike decided no on #52); WordPress's own importer and exporter carry the posts | §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | team directory |
| Tags (up to 5) | team members, staff directory, team page, department, accessible |
| Other phrases for the readme | "team members block", "staff list with photos", "filter team by department", "accessible team page" |

How these were chosen: searchers say "team members" and "staff"; "directory" signals the filter. Volumes were not measured.

## 6. Must never

On top of STANDARDS.md §1. Each has a test in §12.

1. Print an email address as plain text in the page's HTML, in the link text or the link address (F5; the contact email field of F5 only: text the owner types into the long bio is printed as typed, §15 question 6).
2. Show an email address, phone number or link the owner did not switch on for that person.
3. Load a slider library, or any front-end script (v0.1 ships none).
4. Print `Person` structured data of our own. Schema Markup prints it when it does; printing it from both would double it.
5. Track visitors: no cookies, no counters, no outside request from the front end.
6. Show a draft, pending, private or password-protected member to a visitor, in the page or the REST API.
7. Link to a URL that is not `http` or `https`.
8. Make the filter require JavaScript.
9. Delete a member when they leave: the way to remove someone from the page is Draft (F1).

## 7. Scope

All of it free: the free tier does the basic job completely (STANDARDS.md §2). No trialware.

| Capability | In v0.1 |
| --- | --- |
| Team Member post type: name, role, photo, department, short bio, optional email, phone and six links | yes (F1) |
| Departments and manual order | yes (F2) |
| A block with a grid or list layout | yes (F3) |
| A department filter built from links, which works with no script | yes (F4) |
| Contact fields shown only when switched on; the email is hard to harvest | yes (F5) |
| Accessible markup and images of one sized image | yes (F6, F8) |
| One setting: whether uninstall deletes the team | yes (F7) |

**Not doing (v1), and why:**
- A slider: a library for a layout many visitors cannot use well.
- A shortcode, an Elementor widget, a page for each person, random order, import from a file: each is its own piece of work; the WordPress importer and exporter move the posts.
- `Person` markup: Schema Markup's job (§6).
- A contact form or a visitor search: not the basic job.
- Colour and font settings: the theme and the block editor's own controls do that.

**v0.2 scope** (written in the v0.2 spec; these supersede the "Not doing" lines above for the items named, and only those):

| Capability | In v0.2 |
| --- | --- |
| Random order in the block | **v0.2** (F9) |
| A shortcode for classic editors, widgets and page builders that run shortcodes | **v0.2** (F10) |
| A page for each member, opt-in, with the same fields the block shows | **v0.2** (F11) |

**Still not doing in v0.2:** a slider, `Person` markup, a contact form, a visitor search, colour and font settings (as above); an Elementor widget and file import (Mike decided no on #52).

**v0.3 scope** (written in the #105 spec change; the v0.1 scope above is unchanged):

| Capability | In v0.3 |
| --- | --- |
| A longer bio on a member's own page: the member's post content, shown only there | **v0.3** (F1, F11) |

**Still not doing in v0.3:** the same list as v0.2 above.

## 8. User flows and acceptance criteria

Capability for admin screens: `edit_others_posts` to edit members (the post type's own capabilities); the setting of F7 needs `manage_options` (filter `perfteam_capability` for the setting only). v0.1 is done when every box is ticked.

1. **F1: Add and edit a member.** Team Members → Add New. The title is the name; the featured image is the photo; the excerpt is the short bio (300 characters at most). A box "Details" holds: Role (100 characters), Email, "Show the email on the page" (off), Phone (30 characters), "Show the phone on the page" (off), and up to six links, each with a label (40 characters) and a web address. Draft removes the person from the page; the post is kept. From v0.3 the post's content, if filled in, is the member's long bio: the card never shows it; F11 prints it on the member's own page.
   - [ ] Given a new member with a title and a role, when published, then the member appears in the block of F3.
   - [ ] (v0.3) Given a member with a long bio in the post's content, when the block is viewed, then the card shows the excerpt and not the content.
   - [ ] Given a member switched to Draft, when a logged-out visitor loads the page and `GET /wp-json/wp/v2/perfteam_member`, then they appear in neither.
   - [ ] Given a role of 101 characters, when saved, then it is cut to 100. Given a phone of `<b>555</b>`, then the tags are removed.
   - [ ] Given a link `javascript:alert(1)`, when saved, then it is dropped. Given a link with a label and no address, then it is dropped. Given seven links, then the first six are kept.
   - [ ] Given a user without the capability, when they open the screen or post the box, then they are refused.
   - [ ] Given the Details meta, when read through `wp/v2` as an administrator, then email, phone and links are not present (they are not registered for REST; the box is a classic meta box).

2. **F2: Departments and order.** Team Members → Departments (a non-hierarchical taxonomy `perfteam_dept`). A member has any number of departments (none is allowed). Order is the page order field (`menu_order`; lower first); ties by title.
   - [ ] Given members with order 2, 1 and 1 titled "B", "C", "A", when the block lists them in manual order, then the result is A, C, B.
   - [ ] Given a department with no published members, then it does not appear in the filter of F4.
   - [ ] Given a department renamed, when the block is viewed, then the new name shows and the filter link's slug is unchanged.

3. **F3: Show the team.** The block "Team Directory" (server-rendered). Attributes: `layout` (`grid` or `list`, default `grid`), `columns` (1 to 5, default 3, grid only), `department` (a slug, or all), `orderBy` (`manual` or `name`, default `manual`), `showBio` (default on), `showContact` (default on), `showFilter` (default off). The output is one `<ul>`, each member a `<li>` with the name as a heading at the level the block sets (`headingLevel`, 2 to 4, default 3), the photo, the role, the bio, the contact list and the links. The block lists at most 100 members (filter `perfteam_max_members`, 1 to 500). In the editor it is previewed with the same server render.
   - [ ] Given 3 published members and the defaults, when the page is viewed, then the HTML holds one `<ul>` with 3 `<li>`, each with one heading of level 3.
   - [ ] Given `layout` `list`, then the `<ul>` has the class `perfteam--list` and no columns style.
   - [ ] Given `columns` 6 or 0 in a saved block, then 3 is used.
   - [ ] Given `department` set to a slug that does not exist, then the block prints nothing in the page; in the editor it says "No department by that name".
   - [ ] Given no published members, then the block prints nothing on the page and in the editor "No team members yet", with a link to add one.
   - [ ] Given 120 published members, then 100 are listed and, for an administrator only, a note says the list was cut.
   - [ ] Given a member with no photo, then no `<img>` and no empty box is printed.
   - [ ] Given the block placed twice on a page, then both render and ids stay unique.

4. **F4: Filter by department, with no script.** With `showFilter` on, the block prints a `<nav aria-label="Filter by department">` holding a list of links: "All" and each department that has a published member, with its count in brackets. A link is the page's own address with `?perfteam_dept=<slug>`; the current one has `aria-current="page"` and is not a link to itself. The block then lists only that department's members. The parameter applies to every directory block on the page that shows the filter. A request for an unknown slug shows all.
   - [ ] Given three departments and the filter on, when the page is viewed, then the nav holds 4 links ("All" and the three), each with a count, and a visitor with scripts turned off can follow each.
   - [ ] Given `?perfteam_dept=sales`, then only Sales members are listed, the "Sales" item has `aria-current="page"`, and the page's `<title>` is unchanged.
   - [ ] Given `?perfteam_dept=nope`, then all members are listed and no error shows.
   - [ ] Given `?perfteam_dept[]=a`, then it is treated as unknown and all are listed (no PHP warning in `debug.log`).
   - [ ] Given the filter, when tabbing, then each link takes focus in order and shows a visible focus ring (browser test).
   - [ ] Given a page-cache plugin, then each filtered address is a different URL and is cached on its own (no cookie or nonce in the link).

5. **F5: Contact details and email protection.** On the page a member's email shows only when "Show the email" is on and the block's `showContact` is on. It is printed with WordPress's `antispambot()`, in the link text and the link address, so the plain address is not in the HTML. Phone shows as a `tel:` link only when switched on, with the digits and `+` of the stored number in the link and the stored text as the label. Links use `rel="noopener noreferrer"`, and open in the same tab.
   - [ ] Given an email `ana@example.com` switched on, when the page's HTML is fetched, then the string `ana@example.com` does not appear anywhere in it, and the link's text, once the character references are decoded, reads `ana@example.com`.
   - [ ] Given an email stored and "Show" off, then no part of it appears in the page, the REST API, the feed or the sitemap.
   - [ ] Given `showContact` off in the block, then no email, phone or link of any member appears.
   - [ ] Given a phone `+1 (555) 010-0100`, then the link is `tel:+15550100100` and the label reads as typed.
   - [ ] Given an email of `not-an-email`, when saved, then it is stored empty and the box shows "That is not an email address".

6. **F6: Accessibility.** Markup follows WCAG 2.2 AA for what the block prints: a list of items, a heading per member, links whose text says where they go (the link label; for the email and phone the value), a visible focus style, a contrast the theme sets (the block adds no text colours), and no information carried by colour only. Photo alt text is the Media Library's alt text; when empty the image gets `alt=""` because the name sits beside it. The Details box says "Add alt text in the Media Library" under the photo when the photo's alt is empty.
   - [ ] Given the page with 3 members, when checked with axe (browser test), then there are no violations of WCAG 2.2 AA.
   - [ ] Given a photo with alt text "Ana at her desk", then the `<img>` has that alt; given none, then `alt=""`.
   - [ ] Given a social link labelled "LinkedIn", then its accessible name reads "LinkedIn" followed by the member's name (visually hidden), e.g. "LinkedIn, Ana Silva".
   - [ ] Given the page at 320 px wide and 400% zoom, then nothing scrolls sideways and no text is cut (browser test).
   - [ ] Given a keyboard only, then every link in the block can be reached and shows focus.

7. **F7: The one setting, and uninstall.** Team Members → Settings: one checkbox, "When the plugin is deleted, also delete the team members, departments and settings" (off). It is saved with the settings API.
   - [ ] Given it off, when the plugin is deleted, then members, departments and their meta stay and only our option and transients go.
   - [ ] Given it on, when the plugin is deleted, then the members, departments, term links, meta and every option are gone (leftover scan) and the Media Library's images stay.
   - [ ] Given a user without `manage_options`, then the screen and the save are refused.

8. **F8: Photos.** The photo is the featured image, shown at the registered size `perfteam_photo` (480 × 480, hard crop) with `srcset` and `sizes`. The image has `width` and `height`; the first photo on the page may be loaded at once only when the block is the first content (WordPress's own rules, `wp_get_attachment_image()` and `loading` defaults), and the rest are lazy.
   - [ ] Given a 4,000 × 3,000 featured image, then the page loads the 480 × 480 file or a smaller one, never the original (browser test of the requested file).
   - [ ] Given a page with 20 members, then at most the first photo is not `loading="lazy"`.
   - [ ] Given any photo, then the `<img>` has `width` and `height` attributes and the page's layout shift from the block is 0 (recorded nightly).

### v0.2 flows

New features continue the numbering. v0.2 is done when every box below is ticked. v0.2 issues do not wait for a release. The v0.1 boxes above stay as they are; where a v0.2 box widens one (the `orderBy` values, the block-only note), the v0.2 box governs.

9. **F9 (v0.2): Random order.** The block's `orderBy` also accepts `random`. Each page view draws a new order; the filter, the department and the cap of F3 still apply. The default stays `manual`. In the editor the preview shows one random order and the inspector says "A page-cache plugin may show the same order to every visitor until the cache is cleared." Empty state: as F3. Error state: an unknown `orderBy` value falls back to `manual`. Permission: none beyond F3 (the block is placed by anyone who can edit the page).
   - [ ] Given `orderBy` `random` and 10 published members, when the page is viewed 20 times, then at least two different orders are seen and every member appears exactly once each time.
   - [ ] Given `random` with `department` set, then only that department's members are listed, in random order.
   - [ ] Given `random` and `?perfteam_dept=sales`, then only Sales members are listed.
   - [ ] Given `random` with 1 member, then that member is listed; with none, then F3's empty state.
   - [ ] Given `orderBy` `shuffle` in a saved block, then `manual` is used and no PHP warning is logged.
   - [ ] Given `random` and 120 published members, then 100 are listed (F3's cap), drawn from all 120 and not the first 100.
   - [ ] Given `random`, then the page adds no more queries than `manual` does (§10).

10. **F10 (v0.2): The shortcode.** `[perfteam_directory]` prints exactly what the block prints, through `Render\Block`, so the two cannot differ. Attributes, written in lower case with underscores: `layout`, `columns`, `department`, `order_by` (`manual`, `name` or `random`), `show_bio`, `show_contact`, `show_filter`, `heading_level`. Booleans take `1`/`0`, `yes`/`no` or `true`/`false`; everything else is checked against the same lists as F3, and the same defaults apply. The stylesheet loads only on a page where the shortcode ran (still no script). Empty state: prints nothing; for a user who can edit the post, the same hint as the block ("No team members yet") in a `<p>`. Error state: an unknown attribute is ignored; an unknown department prints nothing. Permission: none; whoever may use shortcodes in their content may use it, and it shows only what a visitor may see (§6).
   - [ ] Given `[perfteam_directory]` and 3 published members, then the HTML holds the same `<ul>` as the block with its defaults (compared as strings).
   - [ ] Given `[perfteam_directory layout="list" columns="9" show_bio="no" order_by="name"]`, then the list layout is used, `columns` is ignored as for a list, and no bio is printed.
   - [ ] Given `columns="9"` on a grid, then 3 is used. Given `heading_level="7"`, then 3 is used. Given `show_filter="maybe"`, then the default (off) is used.
   - [ ] Given `show_filter="yes"` and `?perfteam_dept=sales`, then it filters exactly as F4 does.
   - [ ] Given a page without the shortcode or the block, then no stylesheet of ours loads and no query is added (§10).
   - [ ] Given the shortcode twice on a page, then both render, ids stay unique and the stylesheet loads once.
   - [ ] Given a draft, pending, private or protected member, then the shortcode does not show them (§6.6); given an email switched off, then no part of it shows (§6.2); given one switched on, then the plain address is absent (§6.1).
   - [ ] Given the shortcode in a text widget or a classic post on a classic theme, then it renders.

11. **F11 (v0.2): A page for each member.** Team Members → Settings gains one checkbox: "Give each member a page of their own" (off). Off: nothing changes from v0.1 (no page, no archive, no sitemap entry). On: each published member has a page at `/team/<post name>/` (the base `team` is the filter `perfteam_single_base`), shown in the theme's own single template. The page prints the name as the theme's title, then, from `Single`, the photo, role, bio, departments (as plain text, not links), and contact list built by `Contact` exactly as in F5, using the card's markup so the two cannot differ. From v0.3 the bio is the long bio (the post's content) when there is one, else the excerpt as on the card; it is escaped with `wp_kses_post` and goes through the `the_content` filters, and only this page prints it. The block and shortcode gain `linkToPage` (default off; shortcode `link_to_page`): when on, and the setting is on, the name becomes a link to the member's page; when the setting is off the name stays plain text. There is no archive, the page is not added to the WordPress sitemap and the plugin prints no `Person` data (§6.4). Saving the setting asks WordPress to rebuild its rewrite rules once (not on every request). Permission: the setting needs `manage_options` (F7's rule). Empty state: with no published members there are no pages. Error states: a draft, pending, private or password-protected member's address returns the theme's 404 for a visitor; a user who may edit that member and uses WordPress's own preview still sees it.
   - [ ] Given the setting off, when `/team/ana-silva/` is requested, then the response is the theme's 404 and the block's names are not links.
   - [ ] Given the setting on and a published member, when the page is requested, then the response is 200, and the HTML holds the member's name, photo, role and bio, and one `<h1>` (the theme's).
   - [ ] Given the setting on and a member switched to Draft, when a logged-out visitor requests the address, then the response is 404 and no field of the member is in the HTML. The same for Pending, Private and password-protected.
   - [ ] Given the setting on, when the REST API is read as a visitor, then it shows what it showed in v0.1 and, from v0.3, the content of published members as WordPress's own route shows it, and nothing more.
   - [ ] (v0.3) Given a long bio in a published member's content and the setting on, then the page prints it through `wp_kses_post`: a `<script>` in it is not in the HTML, and the block's card shows the excerpt only.
   - [ ] (v0.3) Given a long bio in a draft, pending, private or protected member's content, then the page is 404 as above and the content is not in the REST API as a visitor sees it.
   - [ ] (v0.3) Given no content, then the page shows the excerpt as the bio, as in v0.2.
   - [ ] Given an email stored and "Show" off, then no part of it is on the member's page; given it on, then `ana@example.com` is not in the HTML and the link text, once decoded, reads it (§6.1, §6.2).
   - [ ] Given a link `javascript:alert(1)` that somehow was stored, then it is not printed (§6.7).
   - [ ] Given the setting on, when the sitemap at `/wp-sitemap.xml` is read, then no member address is in it.
   - [ ] Given the page's source, then there is no `application/ld+json` of ours and no `"@type":"Person"` from us (§6.4).
   - [ ] Given `linkToPage` on and the setting on, then each name in the block is a link to the member's page whose text is the name; given `linkToPage` on and the setting off, then the names are plain text.
   - [ ] Given a member renamed, when the post name is unchanged, then the old address still works; given the post name changed, then WordPress's own redirect applies.
   - [ ] Given the setting switched off after being on, then the addresses return 404 again and no member is deleted (§6.9).
   - [ ] Given the page at 320 px wide and axe, then there are no WCAG 2.2 AA violations from our markup (browser test).
   - [ ] Given multisite with network activation, then the setting and the addresses work per site.

## 9. Design

- **Components** (13, one job each; CORE excluded): `PostType` (the post type and taxonomy), `Fields` (register, sanitise and read the member's details), `Admin\DetailsBox` (the meta box), `Admin\Columns` (photo, role and department columns in the list), `Admin\Settings` (F7's checkbox), `Query` (the member query: department, order, cap), `Contact` (email, phone and link building and protection), `Filter` (the department links), `Render\Card` (one member's markup), `Render\Block` (the block's render callback and attribute checks), `assets/editor.js` (the block's editor part, a server-render preview and the inspector controls), `assets/style.css` (front-end styles), `Lifecycle` (activation, upgrade, uninstall).
- **CORE:** C1, C2, C12, C13 (privacy text). The rest of CORE is not needed. How CORE reaches this repo is settled when the repo is created.
- **No front-end script.** One stylesheet (from `assets/block.json`) loads only on pages where the block or the shortcode prints, and on a member's own page (v0.2). Classic themes drop it from every page first (`Render\Block::dequeue_style`), and the render adds it back where it is needed.
- **Post type** `perfteam_member`: `public` false, `show_ui` true, `show_in_rest` true, `publicly_queryable` false (no single page, no archive, no sitemap entry), supports title, excerpt, thumbnail, page-attributes, and editor from v0.3 (the post content is the long bio, printed only by `Single` on a member's own page, F11; editor is off in v0.1 and v0.2). Taxonomy `perfteam_dept`: non-hierarchical, `show_in_rest` true, `public` false.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Members | posts of type `perfteam_member`; excerpt = short bio; thumbnail = photo; `menu_order` = order; post content = long bio (v0.3) | none | only when F7's box is ticked |
| Departments | terms of `perfteam_dept` | none | only when ticked |
| Details | post meta `perfteam_role`, `perfteam_email`, `perfteam_show_email`, `perfteam_phone`, `perfteam_show_phone`, `perfteam_links` (a list of up to six label and address pairs); none registered for REST | empty | only when ticked |
| Delete data on uninstall | option `perfteam_delete_data` (autoload off) | off | yes, always |
| Schema version | option `perfteam_db_version` (autoload on; CORE C12) | set on activation | yes, always |
| Member pages (v0.2) | option `perfteam_single_pages` (autoload on) | off | yes, always |

No custom tables, no scheduled events, no uploads folder. One transient, kept one minute, holds the Details box's errors after a failed save; uninstall clears every `perfteam_` transient.

- **REST:** none of our own. WordPress's own routes for the post type and taxonomy exist, and show published members' title, excerpt and featured image id only. From v0.3 they also show the content (the long bio) of published members, as WordPress's own route shows it for any published post with the editor on; nothing else is added.
- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfteam_capability` (the setting's capability), `perfteam_max_members( int $max )`, `perfteam_query_args( array $args, array $attributes )`, `perfteam_member_fields( array $fields, int $post_id )` (receives only what the page may show: the email is already off unless switched on). Action: `perfteam_before_member( int $post_id )` and `perfteam_after_member( int $post_id )`. Nothing else is promised in v0.1.
- **Admin UI.** The post type's own menu "Team Members" (a post type's menu is its home; the Settings submenu is under it). No dashboard widget, no admin-bar item, no notice outside our own screens (design-guidance 6). Empty list: the WordPress "No members found" with an "Add New" link. The Details box shows the error beside the field.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/PostType.php` | F1, F2 | administrator, editor |
| `src/Fields.php`, `src/Admin/DetailsBox.php` | F1, F5, F6 (alt hint) | administrator, editor, author (refused without capability) |
| `src/Admin/Columns.php` | F1, F2 | administrator |
| `src/Admin/Settings.php`, `src/Lifecycle.php` | F7 | administrator, editor (refused) |
| `src/Query.php` | F2, F3, F4 | logged-out visitor |
| `src/Contact.php` | F5 | logged-out visitor |
| `src/Filter.php` | F4 | logged-out visitor |
| `src/Render/Card.php`, `src/Render/Block.php`, `assets/style.css` | F3, F4, F5, F6, F8 | logged-out visitor |
| `assets/editor.js` | F3 | administrator, editor |

### v0.2 design

- **New components (2):** `Shortcode` (`src/Shortcode.php`: registers `[perfteam_directory]`, turns its attributes into the block's attributes, calls `Render\Block`) and `Single` (`src/Single.php`: the rewrite base, the 404 rules and the content of a member's page; it does nothing while the setting is off). `Admin\Settings`, `Query`, `Render\Card`, `Render\Block`, `Lifecycle`, `assets/editor.js` and `assets/style.css` each gain a small part (the checkbox, `random`, the name link, the new attributes, the upgrade step, the inspector controls, the member page's styles). No new Composer or npm dependency, no new outside request.
- **New settings:** option `perfteam_single_pages` (autoload on, off by default; read on every request so the rewrite and 404 rules know it). Removed on uninstall always, as F7 already says "every option". No new post meta, no new table, no new personal data.
- **Post type in v0.2.** With the setting on, `publicly_queryable` is true and a rewrite rule exists with the base `team`; `public` stays false so the type stays out of the sitemap and out of search. With it off, as v0.1.
- **Hooks added.** Filters: `perfteam_single_base( string $base )`, `perfteam_shortcode_attributes( array $attributes )` (the checked block attributes). Nothing else is promised.
- **Component → flows map (v0.2).**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Shortcode.php` | F10 | logged-out visitor |
| `src/Single.php` | F11 | logged-out visitor; editors for preview |
| `src/Query.php` (random) | F9 | logged-out visitor |
| `src/Admin/Settings.php` (the second checkbox) | F11 | administrator, editor (refused) |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page without the block (active vs inactive) | +0 queries, 0 bytes of our code | PR gate (QUALITY.md §5) |
| Page with the block, 100 members, photos and departments | at most 6 queries added, 0 bytes of script, one stylesheet loaded; the stylesheet's size is recorded at build | a test on that request counting queries and requests |
| Filtered request (`?perfteam_dept=`) | no more queries than the unfiltered page | the same test |
| Photos | no file larger than the 480 × 480 size is requested | browser test (F8) |
| Our admin screens | the list screen adds 0 queries beyond WordPress's own (columns use primed caches); the setting screen 1 option read | a test on the screen |
| Background work | none | no scheduled events (leftover scan) |

**v0.2 budget lines**

| Context | Budget | How measured |
| --- | --- | --- |
| Page with the block set to `random`, 100 members | no more queries than `manual` (at most 6 added) | the same test as v0.1 |
| Page with the shortcode, 100 members | the same as the block; 0 bytes of script | the same test |
| Page with neither block nor shortcode | +0 queries, 0 bytes of our code (the shortcode registers only a callback) | PR gate |
| A member's page (setting on) | at most 3 queries added beyond WordPress's own single-post load; 0 bytes of script; one stylesheet | a test on that request |
| Any front-end page with the setting off | +0 queries beyond the one option read; no rewrite rule | a test on a page |
| Saving the setting | one rewrite flush, not one per request | a test counting flushes |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: Schema Markup (we print no `Person`), the conflict set, page-cache plugins (the filter is a plain URL), Yoast SEO and Rank Math (no single pages, so nothing to index), Elementor and Oxygen (the block shows where their block or shortcode area allows; no widget in v0.1).
- Multisite: supported per site; network activation works, with the setting stored per site.
- Block editor: supported. Classic editor: the post type works; the block does not (no shortcode in v0.1). Widgets: the block works in the widget area of a block theme only.
- WooCommerce: not involved.

**v0.2 compatibility:** the shortcode of F10 is how the team shows where a block cannot be placed: classic editor, text widgets, and page builders that run shortcodes (their own widgets are not part of v0.2). Yoast SEO and Rank Math: with the setting on, a member's page is an ordinary page of the theme; whether it is indexed is Open question 4. Schema Markup: still no `Person` from us. Page-cache plugins: a `random` order is cached with the page; the inspector says so.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F6 | Playwright with axe on a page of 3 members, filter on | no WCAG 2.2 AA violations; the §8 F6 boxes |
| P2, F1, F5 | PHPUnit on `Fields` and `Contact` | length caps, tag removal, link and email checks, each F1 and F5 line |
| P3, F1 | Playwright: add a member, pick a photo from the Media Library | the photo shows on the page |
| P4, F8 | Playwright with request log; PHPUnit on the image markup | 480 px file requested; `width`, `height`, `loading` as F8 |
| P5, §6.1, F5 | PHPUnit on `Contact`; end-to-end fetch of the page HTML | the plain address is absent |
| §6.2, F5 | PHPUnit | switches off hide email, phone, links; `showContact` off hides all |
| §6.3, §6.5 | e2e: the page's requests and cookies | no script from us, no outside request, no cookie |
| §6.4 | PHPUnit and e2e: page source | no `application/ld+json` of ours; no `"@type":"Person"` printed |
| §6.6, F1 | PHPUnit; REST as logged-out | drafts, pending, private, protected not returned or shown |
| §6.7 | PHPUnit | `javascript:`, `data:` links dropped |
| §6.8, F4 | Playwright with JavaScript off | filter links work and filter the list |
| §6.9, F1 | PHPUnit | no code path calls `wp_delete_post` for a member except uninstall of F7 |
| F2 | PHPUnit on `Query` | order and empty-department lines |
| F3 | PHPUnit on `Render\Block` | each F3 line, with the attribute edge cases |
| F4 | PHPUnit on `Filter`; Playwright | each F4 line |
| F7 | PHPUnit: uninstall with the box off and on; leftover scan | the F7 lines; nothing left when on |
| §10 | PHPUnit query count; Playwright request log | the budgets |

**v0.2 tests**

| Flow | Test (type, file) | Passes when |
| --- | --- | --- |
| F9 | PHPUnit on `Query` and `Render\Block` | each F9 line; the random order is made repeatable in the test through a filter or a seeded call |
| F10 | PHPUnit on `Shortcode` (string-equal to the block); Playwright on a classic theme and a text widget | each F10 line |
| F11, §6.1, §6.2, §6.6, §6.7, §6.9 | PHPUnit on `Single`; Playwright as a logged-out visitor | each F11 line, and the 404 for every non-published state |
| F11, §6.4 | e2e: page source and sitemap | no `Person`, no sitemap entry |
| F11, upgrade | PHPUnit on `Lifecycle` from a v0.1 database | the version is bumped; the setting is off; nothing is flushed until it is turned on |
| §10 (v0.2) | PHPUnit query count; Playwright | the v0.2 budgets |

**v0.3 tests** (the long bio, #105)

| Flow | Test (type, file) | Passes when |
| --- | --- | --- |
| F11 (long bio), §6.6 | PHPUnit on `PostType` (editor support on) and `Single`; REST as logged-out | each v0.3 F11 line; a draft's content is not returned or shown |
| F11 (long bio), §13 escaping | PHPUnit on `Single` | `wp_kses_post` applies: a `<script>` in the content is not printed |
| F1 | PHPUnit on `Render\Card` | the card shows the excerpt, never the content |
| §10 (v0.3) | PHPUnit query count | the block and shortcode add no query; a member's page adds no more than the v0.2 budget |

v0.2 edge cases: `random` with one member; a department filter with `random`; the shortcode in a post excerpt or a feed (it must not leak anything the page would not); two members with the same name and so a suffixed post name; a post name that is a number; a member in the trash; a member with no photo; the setting switched on, off, on; a theme with no single template of its own; a block theme and a classic theme.

Edge cases to test: no members; one member; 100 and 101 members; a very long name (200 characters); a name with HTML; a department named `0`; two departments with the same name; a member in two departments (listed once in "All"); a member whose photo was deleted from the Media Library; right-to-left text; a block theme and a classic theme; multisite with network activation; a logged-in editor who can see private posts (the page still lists published only); a page-cache plugin; JavaScript off.

## 13. Privacy, security and outside connections

- **External requests:** none, ever. No telemetry, no fonts, no scripts, no images from outside.
- **Personal data:** the plugin shows names, photos, role, email, phone and links of staff, which the owner types in. Nothing is collected from visitors. Staff are the people the data is about: the owner should have each person's agreement before publishing their details; the readme says so, and the privacy policy suggestion text (CORE C13) says what the plugin shows and that no visitor data is collected. The data lives in ordinary posts, so WordPress's own export and erase tools for a user do not cover it; the readme says how to remove a person (delete the post).
- **Capability and escaping.** Editing uses the post type's own capabilities and nonces; the setting needs `manage_options` and the settings API. Every stored value is sanitised on save (`sanitize_text_field`, `sanitize_email`, `esc_url_raw` with the `http` and `https` protocols only) and escaped at output (`esc_html`, `esc_url`, `esc_attr`, and `antispambot()` for the email). Block attributes are checked against their lists on render; the department slug from the address is run through `sanitize_title()` and compared with existing terms.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** registers the post type and taxonomy and flushes nothing (no rewrite rules are needed while member pages are off). Activation runs the upgrade below: it sets `perfteam_db_version` and, from v0.2, adds `perfteam_single_pages` as off. Creates nothing else.
- **Upgrade:** versioned, idempotent steps (`Lifecycle::steps()`, CORE C12) run when the stored version is older than the plugin's. Each is tested from every released version. The first step is 0.2.0 (see v0.2 below).
- **Deactivate:** nothing is deleted; members stay in the database. The block prints nothing while the plugin is off, and the shortcode is not registered, so `[perfteam_directory]` shows as its own text on the page until the plugin is active again.
- **Uninstall:** as F7. With the box off, only `perfteam_delete_data`, `perfteam_db_version` and any transients go. With it on, the members, departments, term links, details meta and all options go; the Media Library is left alone.

**v0.2:** the upgrade step sets `perfteam_db_version` to the v0.2 value and adds `perfteam_single_pages` as off; it is idempotent, flushes nothing, and is tested from a v0.1 database. Deactivate: the rewrite rule goes with the plugin and nothing is deleted. Uninstall: as F7; `perfteam_single_pages` is one more option that always goes.

**v0.3:** no upgrade step and no new option. Turning on the editor support is a change to the post type's registration; no stored data moves, and the long bio is the post content that already exists.

## 15. Open questions

1. Does the block's stylesheet need a variable for the card gap and the photo's corner radius to fit block themes, or do the block editor's own spacing and border supports cover it? The developer decides in the first style issue after trying two default block themes.
   **Decided (#32):** keep the two variables, `--perfteam-gap` (default 1.5rem) and `--perfteam-radius` (default 0.25rem), and add no spacing `blockGap` or border support to the block. The editor's supports don't reach these: a theme's block gap spaces the children of the block's wrapper (the filter and the list), not the cards inside our list, and a border support styles the wrapper, not each photo. Tried in `tests/e2e/accessibility.spec.ts` on Twenty Twenty-Five (block theme) and Twenty Twenty-One (classic theme): in Twenty Twenty-Five the defaults held (gap 24px, radius 4px), axe reported nothing and nothing scrolled sideways at 320 px; the spec logs the same two values for Twenty Twenty-One on every CI run (see the PR). A theme that wants other values sets the variables.
2. How large is the stylesheet when finished? Recorded at build; the budget in §10 is the count of requests, not the size.
   **Answered (#111):** `assets/style.css` is 1,359 bytes (unminified) on `main` at 95ee1b8. This change touches no CSS, so the PR head has the same size. §10's budget stays the count of requests, which this change does not add to.
3. Does the post type's REST output (title, excerpt, featured image id of published members) need to be hidden for sites that think of it as private? v0.1 follows §6.6 (published only). The developer checks that `show_in_rest` on the post type is still needed by the block editor on WordPress 6.8; if the editor works without it for our screens, it is turned off.
   **Answered (#111):** `show_in_rest` stays on. From v0.3 the member's long bio is the post content (`editor` support, F11). WordPress uses the block editor only for a post type with `show_in_rest` (`use_block_editor_for_post_type()`), so turning it off would move the member screen to the classic editor. The block's department control and preview use the taxonomy's and core's block-renderer routes, which don't depend on this flag. What a visitor gets stays §6.6: published members only, nothing beyond WordPress's own fields. `PostTypeTest` pins `use_block_editor_for_post_type( 'perfteam_member' )` as true and the published-only REST tests cover the visitor side.

4. (v0.2) Should a member's page ask search engines not to index it? The default recommended here: leave it to the owner's SEO plugin, as for any page. The developer does not add a `noindex` unless Mike says so.
5. (v0.2) Is the bio of 300 characters enough for a page of its own? **Decided (#105, Mike accepted the recommendation on #52):** yes for the card, no for the member's page. v0.3 adds the post content as the long bio, shown only on a member's own page (F11); the card keeps the excerpt of 300 characters or fewer.
6. (v0.3) A link or an email typed into the long bio is kept by `wp_kses_post` and printed on the member's own page. §6.1 and §6.2 name the email and link fields, not the bio text. Should the bio strip them? Decision for Mike before the v0.3 build is filed.
   **Answered (#108, Mike, 2026-12-31):** the bio is printed as typed; links and email addresses in it are neither encoded nor stripped. `wp_kses_post` and the `the_content` filters still apply, so a `<script>` is removed. The contact email field of F5 keeps `antispambot()`. The bio's email addresses are the owner's own content (P1), not our output.

## 16. Sources

- [Team Members](https://wordpress.org/plugins/team-members/): page and API, 2026-12-25. Reviews: [one-star](https://wordpress.org/support/plugin/team-members/reviews/?filter=1), [two-star](https://wordpress.org/support/plugin/team-members/reviews/?filter=2), 2026-12-25.
- [Team – Team Members Showcase](https://wordpress.org/plugins/tlp-team/): page and API, 2026-12-25.
- WordPress.org plugin API search results for "team", "team members staff directory", "staff members block", 2026-12-25.
- [antispambot()](https://developer.wordpress.org/reference/functions/antispambot/), [Web Content Accessibility Guidelines 2.2](https://www.w3.org/TR/WCAG22/).
- Factory `research/performant-team-directory.md` (2026-12-25).
