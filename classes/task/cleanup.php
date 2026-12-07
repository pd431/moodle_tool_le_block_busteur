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

namespace tool_le_block_sorteur\task;

/**
 * Drops changes, and the block copies kept for undo, after 30 days (DECISIONS.md D8).
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    /** Days a change can be undone. */
    public const KEEP_DAYS = 30;

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_cleanup', 'tool_le_block_sorteur');
    }

    /**
     * Remove old changes.
     */
    public function execute() {
        global $DB;
        $cutoff = time() - self::KEEP_DAYS * DAYSECS;
        $changes = $DB->get_records_select(
            'tool_le_block_sorteur_chg',
            "timecreated < :cutoff AND state IN ('done', 'undone')",
            ['cutoff' => $cutoff],
            '',
            'id'
        );
        foreach ($changes as $change) {
            \tool_le_block_sorteur\local\actions::forget((int) $change->id);
        }
        mtrace('Removed ' . count($changes) . ' old block changes.');
    }
}
