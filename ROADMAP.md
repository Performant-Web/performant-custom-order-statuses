# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Status\Repository`, `Status\KeyMaker`, `Status\Validator` with PHPUnit. Milestone 2: `Status\Registrar` (classic and HPOS) and `Admin\StatusScreen` (add and edit). Milestone 3: `Display\ListColours`, `Display\StatusFilters`, `Bulk\Actions`. Milestone 4: `Email\StatusEmail` and `Email\Guard`, with the tests that the core emails are untouched. Milestone 5: `Delete\Mover` and the delete form. Milestone 6: `Admin\Notices`, `Lifecycle\Uninstall`, Site Health, Copy diagnostics, the multisite and uninstall suites (§14).

**Next:** feedback from the first users, then v0.3's per-status switches for paid, stock and reports (free, each off by default; SPEC §7, decided in #115), then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
