# Decisions

Code comments cite these codes. Source: the v1 scope (`block-audit/scopes/v1-block-duplication-report.feature`
in the project folder), approved by Pierre on 2026-12-07.

- **D1** An admin tool under Site administration > Reports, not a block.
- **D2** Two blocks are the same when type, saved settings and attached files (by name and content) match exactly.
  No "similar" matching: Pierre asked for a plain list of distinct blocks.
- **D3** Blocks with no settings (or an empty settings object) are one row per type. They have no Edit button.
- **D4** Copies = instances. Courses = distinct courses with a visible copy (a block on an activity page counts for
  its course) + courses reached via category. Personal dashboard (user context) blocks are not listed.
- **D5** Previews are cleaned: scripts don't run, so live embeds show as their fallback link. Rendering hundreds of
  third-party scripts on an admin page is slow and runs them with admin rights.
- **D6** Edit is for Text blocks only, with the Text block's own fields. Other types each have their own form.
- **D7** Delete asks once, listing the courses (up to 50).
- **D8** Moodle has no undo for blocks (no recycle bin, no core event), so each change keeps a copy of every block
  it touches, and can be undone for 30 days.
- **D9** The list reads an index built by a task. configdata is a base64 text column that the database can't group
  reliably (MySQL compares only the first 1024 bytes when grouping), and decoding every block on page load is too
  slow for a large site. Each block is checked again just before it is changed; one that changed since the index
  was built is skipped and reported.
- **D10** Changes over 100 copies run in the background.
- **D11** Capability `tool/le_block_sorteur:manage`, no archetype. One event per block changed, logged against the
  page the block is on.
- **D13** Background changes work in batches of 1,000, one transaction per block; a stopped run resumes.
- **D14** A delete that removes every block of a type says so on the confirm page.
- **D15** Multi-select with the usual Shift and Ctrl/Cmd behaviour (Pierre, 2026-12-07), and "select all matching"
  across pages.
- **D16** "Via category" counts courses reached by category or site blocks shown in sub-contexts on course or
  activity pages (Pierre, 2026-12-07). A course with both a copy and a category block is counted twice in Courses;
  rare, and not worth a per-course join on a large site.
- **D18** Directory entries are left out of the file comparison: every file area has one.
