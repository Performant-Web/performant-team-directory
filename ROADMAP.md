# Roadmap

**Now: v0.1, then v0.2.**

**v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. The privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**v0.2** (SPEC §8 F9 to F11, from the parity rows that said "later"): random order, the shortcode, and a page for each member. v0.2 issues do not wait for a release. Build order after the v0.1 milestones: (1) F9, random order in `Query` and the block, the smallest and with no new data; (2) F10, `Shortcode`, which reuses `Render\Block`, so it follows F9 and `order_by` can take `random`; (3) F11, the setting in `Admin\Settings`, then `Single` with its 404 rules, then the `linkToPage` attribute, then the `Lifecycle` upgrade step, last because it touches rewrite rules and the most Must-never lines. Each step carries its tests (SPEC §12, v0.2 tests). An Elementor widget and file import are not doing (Mike decided no on #52).

**v0.3** (SPEC §8 F1 and F11, from #105; `priority:3`, banked until there is time): a longer bio on a member's own page. The post content is the long bio; only `Single` prints it, and only while the member-page setting is on. The card keeps the excerpt. Built after v0.2 (F11 ships first). The planner files the build issue once the SPEC change merges. Expected files: `src/PostType.php`, `src/Single.php`, `tests/phpunit/SingleTest.php` and `readme.txt`. Open for Mike before the build is filed: whether the long bio strips links and emails (SPEC §15 Q6).

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
