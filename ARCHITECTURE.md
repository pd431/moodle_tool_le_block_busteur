# Architecture

Each rule has one owner. Change a rule in its owner; callers stay as they are.

| Concern | Owner | Guard test |
|---|---|---|
| What makes two blocks the same (settings decoded, key order ignored, files by content, directories ignored) | `classes/local/fingerprint.php` | `tests/fingerprint_test.php` |
| Which blocks are listed (no user-context blocks), which course a block is on, what a category block reaches | `classes/local/scope.php` | `tests/indexer_test.php` |
| Building and refreshing the index the list reads | `classes/local/indexer.php`, `classes/task/build_index.php`, `classes/task/rebuild_index.php` | `tests/indexer_test.php` |
| The list's rows, counts, sorting, filters, selection totals | `classes/local/repository.php` | `tests/indexer_test.php`, `tests/behat/block_list.feature` |
| What a block looks like in the list | `classes/output/preview.php` | `tests/behat/block_list.feature` |
| Delete, edit, undo: re-check before acting, one transaction per block, batches, background over 100 | `classes/local/actions.php`, `classes/task/process_change.php` | `tests/actions_test.php`, `tests/behat/delete_blocks.feature`, `tests/behat/edit_blocks.feature` |
| The copy kept for undo, and putting it back | `classes/local/snapshot.php` | `tests/actions_test.php` |
| Removing changes after 30 days | `classes/task/cleanup.php` (calls `actions::forget`) | `tests/actions_test.php` |
| Multi-select (Shift, Ctrl/Cmd, keyboard, select all matching) | `amd/src/selection.js` | `tests/behat/delete_blocks.feature` (@javascript) |
| Who can use it | `db/access.php` | `tests/access_test.php` |
| Logging | `classes/event/block_*.php` | `tests/actions_test.php` |
| Privacy | `classes/privacy/provider.php` | |

Pages (`index.php`, `confirm.php`, `edit.php`, `changes.php`) only read parameters, call the owners and render
templates.

## Tables

- `tool_le_block_sorteur_idx`: one row per block instance (fingerprint, course, visible, reach). Rebuilt nightly in
  full; refreshed for the blocks a change touches.
- `tool_le_block_sorteur_chg`: one row per edit or delete.
- `tool_le_block_sorteur_item`: one row per block a change touches, holding the block as it was. Its files are in
  the plugin's `snapshot` file area (system context, item id = item row id, path `/<filearea>/<itemid><path>`).
  An edit's new files are staged once in the `edit` file area (item id = change id).
