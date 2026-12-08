# Block busteur (tool_le_block_busteur)

One list of every distinct block on a Moodle site, to clean up blocks that course imports and rollovers have
copied everywhere.

Site administration > Reports > **Block list** shows one row per distinct block, sorted by most copies:

| Column | Meaning |
|---|---|
| Block type | The block plugin, e.g. Text, Calendar |
| Preview | Text blocks are rendered (200px high, Show more for longer ones). Scripts are not run, so a Twitter timeline shows as its fallback link. Other blocks show their title, or "No settings" |
| Copies | Block instances with exactly these settings and files |
| Via category | Courses reached through category or site blocks shown on sub-pages |
| Courses | Courses with a visible copy, plus Via category |

Copies, Via category and Courses sort when you click their header.

- **Select rows** with the usual behaviour: click a checkbox to toggle it, Shift+click for a range, click a row to
  select only it, Ctrl/Cmd+click a row to add or remove it, Esc to clear. The header checkbox selects the page, then
  offers every row matching the filter. Filter by block type first, select all, untick the blocks to keep, then
  **Delete selected**.
- **Delete** removes every copy of a row after one confirmation page that lists the courses.
- **Edit** (Text blocks) opens the Text block form; saving changes every copy, files included.
- **Recent block changes** shows each edit or delete, with skipped copies and why, and an **Undo** button for 30 days.

Two blocks are the same only if they match exactly: block type, title, text and attached files (by content). One
extra space makes a new row.

## Requirements

- Moodle 4.5 LTS to 5.3. One codebase; CI runs 4.5 and 5.3 on PostgreSQL and MariaDB.
- Cron must run: the list is rebuilt nightly (02:30) by a scheduled task, or on demand with **Rebuild now**.
- Capability `tool/le_block_busteur:manage` (system context). No role has it by default: site admins only until
  granted.

## Install

Unzip into `admin/tool/le_block_busteur` (on 5.1 and later, `public/admin/tool/le_block_busteur`), visit
Site administration > Notifications, then press **Rebuild now** on the Block list and wait for cron.

## Before deleting at scale

- Removing every copy of a block type? Uninstalling the block plugin (Plugins > Blocks) is faster, and disabling it
  first shows the site without it. This tool is for when some copies of a type stay.
- New courses get Moodle's default blocks, and restoring old backups brings old blocks back. Check the default
  blocks setting so the blocks don't return.
- Changes over 100 copies run in the background in batches of 1,000; a stopped run carries on where it stopped.
- Undo keeps a copy of every changed block (settings, positions, files) for 30 days.

## For developers

- `ARCHITECTURE.md`: which file owns which rule, and the test that guards it.
- `DECISIONS.md`: the reasons behind the rules, cited in code comments as D1, D2...

## Releases

Each build merged to `main` is tagged `v<release>` from `version.php` (e.g. `v1.0.0-beta1`) once CI passes on it
(`.github/workflows/tag.yml`). Tags never move: a new build needs a new release in `version.php`.
