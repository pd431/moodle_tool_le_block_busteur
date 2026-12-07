<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_le_block_sorteur\local;

/**
 * Builds the fingerprint index the block list reads (DECISIONS.md D9).
 *
 * Decoding every block's settings on page load would be too slow on a large site, and the database
 * can't group the raw configdata reliably, so a task writes one index row per block instance.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class indexer {
    /** Instances read per batch. */
    public const BATCH = 2000;

    /** @var scope */
    private scope $scope;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->scope = new scope();
    }

    /**
     * Index every block on the site.
     *
     * Rows are recomputed when the block changed since it was indexed, or always when $full is set.
     * Category and site blocks are always recomputed, since courses may have been added below them.
     * Rows of blocks that no longer exist or are out of scope are removed.
     *
     * @param bool $full recompute every row
     * @param \core\progress\base|null $progress
     * @return int number of rows written
     */
    public function build(bool $full = false, ?\core\progress\base $progress = null): int {
        global $DB;
        $now = time();
        $written = 0;
        $lastid = 0;
        while (true) {
            $rows = $DB->get_records_sql(
                scope::instances_sql('bi.id > :lastid') . ' ORDER BY bi.id',
                ['lastid' => $lastid],
                0,
                self::BATCH
            );
            if (!$rows) {
                break;
            }
            $lastid = max(array_keys($rows));
            $written += $this->write_rows($rows, $full, $now);
            if ($progress) {
                $progress->progress();
            }
        }
        // Anything not seen in this run is gone, or now out of scope (a user page).
        $DB->delete_records_select('tool_le_block_sorteur_idx', 'timeindexed < :now', ['now' => $now]);
        set_config('lastbuilt', $now, 'tool_le_block_sorteur');
        return $written;
    }

    /**
     * Re-index some instances now, after an edit, delete or undo. Missing ones lose their row.
     *
     * @param int[] $instanceids
     */
    public function refresh(array $instanceids): void {
        global $DB;
        if (!$instanceids) {
            return;
        }
        foreach (array_chunk($instanceids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $rows = $DB->get_records_sql(scope::instances_sql("bi.id $insql"), $params);
            $this->write_rows($rows, true, time());
            $gone = array_diff($chunk, array_keys($rows));
            if ($gone) {
                $DB->delete_records_list('tool_le_block_sorteur_idx', 'blockinstanceid', $gone);
            }
        }
    }

    /**
     * Write index rows for a batch of instances.
     *
     * @param \stdClass[] $rows from scope::instances_sql(), keyed by instance id
     * @param bool $full recompute even unchanged rows
     * @param int $now
     * @return int rows written
     */
    private function write_rows(array $rows, bool $full, int $now): int {
        global $DB;
        if (!$rows) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
        $existing = $DB->get_records_select(
            'tool_le_block_sorteur_idx',
            "blockinstanceid $insql",
            $params,
            '',
            'blockinstanceid, id, blockmodified'
        );

        $todo = [];
        foreach ($rows as $row) {
            $old = $existing[$row->id] ?? null;
            $wide = (int) $row->ctxlevel === CONTEXT_COURSECAT || (int) $row->ctxlevel === CONTEXT_SYSTEM;
            if ($full || !$old || (int) $old->blockmodified !== (int) $row->timemodified || $wide) {
                $todo[$row->id] = $row;
            }
        }
        // Rows that need no recompute are still seen in this run.
        $untouched = array_diff(array_keys($existing), array_keys($todo));
        foreach (array_chunk($untouched, 1000) as $chunk) {
            [$usql, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $DB->set_field_select('tool_le_block_sorteur_idx', 'timeindexed', $now, "blockinstanceid $usql", $uparams);
        }
        if (!$todo) {
            return 0;
        }

        // Block contexts and their files in one query each.
        [$csql, $cparams] = $DB->get_in_or_equal(array_keys($todo), SQL_PARAMS_NAMED);
        $cparams['level'] = CONTEXT_BLOCK;
        $contexts = $DB->get_records_select_menu(
            'context',
            "contextlevel = :level AND instanceid $csql",
            $cparams,
            '',
            'instanceid, id'
        );
        $files = fingerprint::files_for_contexts(array_values($contexts));

        foreach ($todo as $row) {
            $contextid = $contexts[$row->id] ?? 0;
            $config = fingerprint::decode_config($row->configdata);
            $title = isset($config->title) && is_string($config->title) ? \core_text::substr(trim($config->title), 0, 255) : null;
            $record = (object) [
                'blockinstanceid' => $row->id,
                'blockname' => $row->blockname,
                'fingerprint' => fingerprint::compute($row->blockname, $row->configdata, $files[$contextid] ?? []),
                'parentcontextid' => $row->parentcontextid,
                'courseid' => scope::course_of($row),
                'visible' => empty($row->hidden) ? 1 : 0,
                'reach' => $this->scope->reach_of($row),
                'title' => $title,
                'blockmodified' => (int) $row->timemodified,
                'timeindexed' => $now,
            ];
            if (isset($existing[$row->id])) {
                $record->id = $existing[$row->id]->id;
                $DB->update_record('tool_le_block_sorteur_idx', $record);
            } else {
                $DB->insert_record('tool_le_block_sorteur_idx', $record);
            }
        }
        return count($todo);
    }
}
