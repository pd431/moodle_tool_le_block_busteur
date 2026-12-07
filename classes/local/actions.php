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
 * Edit every copy, delete every copy, and undo either (DECISIONS.md D6 to D10, D13).
 *
 * A change is created with one pending item per block instance, then run: each item is checked
 * again (it must still exist and still have the fingerprint the list showed, D9), copied (snapshot),
 * then changed, in its own transaction. Items left pending by a stopped run are picked up by the next
 * run, so a large change survives a cron restart.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class actions {
    /** Item states. */
    public const PENDING = 0;
    /** Item changed. */
    public const DONE = 1;
    /** Item left alone: gone or changed since the list was built. */
    public const SKIPPED = 2;
    /** Item failed with an error. */
    public const FAILED = 3;
    /** Item put back by undo. */
    public const UNDONE = 4;
    /** Undo of the item failed or was skipped. */
    public const UNDOFAILED = 5;

    /** Changes with more copies than this run in the background (D10). */
    public const INLINE_LIMIT = 100;

    /** Items read per batch (D13). */
    public const BATCH = 1000;

    /**
     * Start a delete of every copy of the selected blocks.
     *
     * @param array $selection ['fingerprints' => string[]] or ['blockname' => string] (all matching)
     * @param string $description shown on Recent changes
     * @return int change id
     */
    public static function create_delete(array $selection, string $description): int {
        return self::create('delete', $selection, $description, null);
    }

    /**
     * Start an edit of every copy of one Text block.
     *
     * @param string $fingerprint the row being edited
     * @param string $title new title
     * @param array $text editor value: text, format, itemid (draft area)
     * @return int change id
     */
    public static function create_edit(string $fingerprint, string $title, array $text): int {
        global $DB;
        $sample = self::sample_instance($fingerprint);
        if (!$sample || $sample->blockname !== 'html') {
            throw new \moodle_exception('cannotedit', 'tool_le_block_sorteur');
        }
        $config = fingerprint::decode_config($sample->configdata) ?? new \stdClass();
        $config->title = $title;
        $config->format = (int) $text['format'];
        $changeid = self::create(
            'edit',
            ['fingerprints' => [$fingerprint]],
            get_string('description_edit', 'tool_le_block_sorteur', format_string($title)),
            null
        );
        // Stage the new files once in the plugin's own area; each copy gets them from there.
        $config->text = file_save_draft_area_files(
            (int) $text['itemid'],
            \context_system::instance()->id,
            snapshot::COMPONENT,
            'edit',
            $changeid,
            self::editor_options(),
            $text['text']
        );
        $DB->set_field('tool_le_block_sorteur_chg', 'newconfig', fingerprint::encode_config($config), ['id' => $changeid]);
        return $changeid;
    }

    /**
     * Editor options for the Text block edit form, as block_html uses them.
     *
     * @return array
     */
    public static function editor_options(): array {
        return ['maxfiles' => EDITOR_UNLIMITED_FILES, 'noclean' => true, 'subdirs' => true,
            'context' => \context_system::instance()];
    }

    /**
     * One live instance of a row, to prefill the edit form and render the preview.
     *
     * @param string $fingerprint
     * @return \stdClass|null block_instances row
     */
    public static function sample_instance(string $fingerprint): ?\stdClass {
        global $DB;
        $id = $DB->get_field_sql(
            'SELECT MIN(blockinstanceid) FROM {tool_le_block_sorteur_idx} WHERE fingerprint = ?',
            [$fingerprint]
        );
        return $id ? ($DB->get_record('block_instances', ['id' => $id]) ?: null) : null;
    }

    /**
     * Run a change now if it is small, otherwise queue it (D10).
     *
     * @param int $changeid
     * @param bool $undo run the undo rather than the change
     * @return bool true when it ran now, false when queued
     */
    public static function run_or_queue(int $changeid, bool $undo = false): bool {
        global $DB;
        $change = $DB->get_record('tool_le_block_sorteur_chg', ['id' => $changeid], '*', MUST_EXIST);
        if ($change->total <= self::INLINE_LIMIT) {
            $undo ? self::undo($changeid) : self::run($changeid);
            return true;
        }
        $DB->set_field('tool_le_block_sorteur_chg', 'state', $undo ? 'undoing' : 'queued', ['id' => $changeid]);
        $task = new \tool_le_block_sorteur\task\process_change();
        $task->set_custom_data(['changeid' => $changeid, 'undo' => $undo]);
        $task->set_userid((int) $change->userid);
        \core\task\manager::queue_adhoc_task($task, true);
        return false;
    }

    /**
     * Apply a change to every pending item.
     *
     * @param int $changeid
     */
    public static function run(int $changeid): void {
        global $DB;
        $lock = self::lock($changeid);
        try {
            $change = $DB->get_record('tool_le_block_sorteur_chg', ['id' => $changeid], '*', MUST_EXIST);
            if (in_array($change->state, ['done', 'undoing', 'undone'])) {
                return;
            }
            self::set_state($changeid, 'running');
            $indexer = new indexer();
            while (
                $items = $DB->get_records(
                    'tool_le_block_sorteur_item',
                    ['changeid' => $changeid, 'state' => self::PENDING],
                    'id',
                    '*',
                    0,
                    self::BATCH
                )
            ) {
                $touched = [];
                foreach ($items as $item) {
                    self::apply_item($change, $item);
                    $touched[] = (int) $item->blockinstanceid;
                }
                $indexer->refresh($touched);
                $DB->set_field('tool_le_block_sorteur_chg', 'timemodified', time(), ['id' => $changeid]);
            }
            self::set_state($changeid, 'done');
        } finally {
            $lock->release();
        }
    }

    /**
     * Undo every done item of a change.
     *
     * @param int $changeid
     */
    public static function undo(int $changeid): void {
        global $DB;
        $lock = self::lock($changeid);
        try {
            $change = $DB->get_record('tool_le_block_sorteur_chg', ['id' => $changeid], '*', MUST_EXIST);
            if ($change->state === 'undone') {
                return;
            }
            self::set_state($changeid, 'undoing');
            $indexer = new indexer();
            while (
                $items = $DB->get_records(
                    'tool_le_block_sorteur_item',
                    ['changeid' => $changeid, 'state' => self::DONE],
                    'id',
                    '*',
                    0,
                    self::BATCH
                )
            ) {
                $touched = [];
                foreach ($items as $item) {
                    $touched[] = self::undo_item($change, $item);
                }
                $indexer->refresh(array_filter($touched));
            }
            self::set_state($changeid, 'undone');
        } finally {
            $lock->release();
        }
    }

    /**
     * Delete a change, its items and every file kept for it. It can no longer be undone.
     *
     * @param int $changeid
     */
    public static function forget(int $changeid): void {
        global $DB;
        $system = \context_system::instance();
        $fs = get_file_storage();
        $rs = $DB->get_recordset('tool_le_block_sorteur_item', ['changeid' => $changeid], '', 'id');
        foreach ($rs as $item) {
            $fs->delete_area_files($system->id, snapshot::COMPONENT, 'snapshot', $item->id);
        }
        $rs->close();
        $fs->delete_area_files($system->id, snapshot::COMPONENT, 'edit', $changeid);
        $DB->delete_records('tool_le_block_sorteur_item', ['changeid' => $changeid]);
        $DB->delete_records('tool_le_block_sorteur_chg', ['id' => $changeid]);
    }

    /**
     * Counts of a change's items by state.
     *
     * @param int $changeid
     * @return int[] state => count, every state present
     */
    public static function counts(int $changeid): array {
        global $DB;
        $counts = array_fill_keys([self::PENDING, self::DONE, self::SKIPPED, self::FAILED, self::UNDONE, self::UNDOFAILED], 0);
        $rows = $DB->get_records_sql('SELECT state, COUNT(1) AS n FROM {tool_le_block_sorteur_item}
                                       WHERE changeid = ? GROUP BY state', [$changeid]);
        foreach ($rows as $row) {
            $counts[(int) $row->state] = (int) $row->n;
        }
        return $counts;
    }

    /**
     * Create a change and its pending items in one statement.
     *
     * @param string $action delete or edit
     * @param array $selection see create_delete()
     * @param string $description
     * @param string|null $newconfig
     * @return int change id
     */
    private static function create(string $action, array $selection, string $description, ?string $newconfig): int {
        global $DB, $USER;
        $now = time();
        $changeid = $DB->insert_record('tool_le_block_sorteur_chg', (object) [
            'userid' => $USER->id,
            'action' => $action,
            'state' => 'queued',
            'description' => \core_text::substr($description, 0, 255),
            'newconfig' => $newconfig,
            'total' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        [$where, $params] = repository::selection_sql($selection);
        $params['changeid'] = $changeid;
        $params['pending'] = self::PENDING;
        $DB->execute("INSERT INTO {tool_le_block_sorteur_item} (changeid, blockinstanceid, fingerprint, state, courseid,
                             blockname, parentcontextid)
                      SELECT :changeid, i.blockinstanceid, i.fingerprint, :pending, i.courseid, i.blockname, i.parentcontextid
                        FROM {tool_le_block_sorteur_idx} i
                       WHERE $where", $params);
        $total = $DB->count_records('tool_le_block_sorteur_item', ['changeid' => $changeid]);
        $DB->set_field('tool_le_block_sorteur_chg', 'total', $total, ['id' => $changeid]);
        return $changeid;
    }

    /**
     * Check, copy and change one block.
     *
     * @param \stdClass $change
     * @param \stdClass $item
     */
    private static function apply_item(\stdClass $change, \stdClass $item): void {
        global $DB;
        $instance = $DB->get_record('block_instances', ['id' => $item->blockinstanceid]);
        if (!$instance) {
            self::finish_item($item, self::SKIPPED, 'reason_gone');
            return;
        }
        if (fingerprint::for_instance($instance) !== $item->fingerprint) {
            self::finish_item($item, self::SKIPPED, 'reason_changed');
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            snapshot::take($item, $instance);
            if ($change->action === 'delete') {
                blocks_delete_instance($instance);
                $event = \tool_le_block_sorteur\event\block_deleted::class;
            } else {
                self::write_edit($change, $instance);
                $event = \tool_le_block_sorteur\event\block_edited::class;
            }
            self::finish_item($item, self::DONE, null);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback_if_active($e);
            self::finish_item($item, self::FAILED, \core_text::substr($e->getMessage(), 0, 255));
            snapshot::discard([$item->id]);
            return;
        }
        self::trigger($event, $item, $change, (int) $instance->id);
    }

    /**
     * Write an edit's new settings and files onto one block.
     *
     * @param \stdClass $change
     * @param \stdClass $instance
     */
    private static function write_edit(\stdClass $change, \stdClass $instance): void {
        global $DB;
        $DB->update_record('block_instances', (object) [
            'id' => $instance->id,
            'configdata' => $change->newconfig,
            'timemodified' => time(),
        ]);
        $context = \context_block::instance($instance->id);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'block_html');
        $system = \context_system::instance();
        foreach ($fs->get_area_files($system->id, snapshot::COMPONENT, 'edit', $change->id, 'id', false) as $file) {
            $fs->create_file_from_storedfile([
                'contextid' => $context->id,
                'component' => 'block_html',
                'filearea' => 'content',
                'itemid' => 0,
            ], $file);
        }
    }

    /**
     * Undo one item.
     *
     * @param \stdClass $change
     * @param \stdClass $item
     * @return int the block instance id now holding the block, 0 when undo failed
     */
    private static function undo_item(\stdClass $change, \stdClass $item): int {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        try {
            if ($change->action === 'delete') {
                $id = snapshot::restore_deleted($item);
                $item->newinstanceid = $id;
            } else {
                $instance = $DB->get_record('block_instances', ['id' => $item->blockinstanceid]);
                if (!$instance) {
                    throw new \moodle_exception('reason_gone', 'tool_le_block_sorteur');
                }
                if ($instance->configdata !== $change->newconfig) {
                    throw new \moodle_exception('reason_changedsinceedit', 'tool_le_block_sorteur');
                }
                snapshot::restore_edited($item, $instance);
                $id = (int) $instance->id;
            }
            self::finish_item($item, self::UNDONE, null);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback_if_active($e);
            self::finish_item($item, self::UNDOFAILED, \core_text::substr($e->getMessage(), 0, 255));
            return 0;
        }
        self::trigger(\tool_le_block_sorteur\event\block_restored::class, $item, $change, $id);
        return $id;
    }

    /**
     * Record an item's outcome.
     *
     * @param \stdClass $item
     * @param int $state
     * @param string|null $reason a string key, or an error message
     */
    private static function finish_item(\stdClass $item, int $state, ?string $reason): void {
        global $DB;
        $item->state = $state;
        $item->reason = $reason;
        $DB->update_record('tool_le_block_sorteur_item', (object) [
            'id' => $item->id, 'state' => $state, 'reason' => $reason, 'newinstanceid' => (int) ($item->newinstanceid ?? 0),
        ]);
    }

    /**
     * Log one block's change against the page it is on.
     *
     * @param string $class event class
     * @param \stdClass $item
     * @param \stdClass $change
     * @param int $instanceid
     */
    private static function trigger(string $class, \stdClass $item, \stdClass $change, int $instanceid): void {
        $context = \context::instance_by_id($item->parentcontextid, IGNORE_MISSING) ?: \context_system::instance();
        $class::create([
            'context' => $context,
            'objectid' => $instanceid,
            'other' => ['changeid' => (int) $change->id, 'blockname' => $item->blockname],
        ])->trigger();
    }

    /**
     * Set a change's state.
     *
     * @param int $changeid
     * @param string $state
     */
    private static function set_state(int $changeid, string $state): void {
        global $DB;
        $DB->update_record('tool_le_block_sorteur_chg', (object) ['id' => $changeid, 'state' => $state, 'timemodified' => time()]);
    }

    /**
     * One runner per change at a time: the page and the background task can't both work on it.
     *
     * @param int $changeid
     * @return \core\lock\lock
     */
    private static function lock(int $changeid): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('tool_le_block_sorteur');
        $lock = $factory->get_lock('change' . $changeid, 5);
        if (!$lock) {
            throw new \moodle_exception('changebusy', 'tool_le_block_sorteur');
        }
        return $lock;
    }
}
