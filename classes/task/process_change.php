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

use tool_le_block_sorteur\local\actions;

/**
 * Runs a large edit, delete or undo in the background (DECISIONS.md D10, D13).
 *
 * If it stops part way, the task is retried and carries on with the items still pending.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_change extends \core\task\adhoc_task {

    /**
     * Run the change or its undo.
     */
    public function execute() {
        $data = $this->get_custom_data();
        if (!empty($data->undo)) {
            actions::undo((int) $data->changeid);
        } else {
            actions::run((int) $data->changeid);
        }
    }
}
