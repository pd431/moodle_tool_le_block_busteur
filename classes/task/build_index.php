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
 * Nightly rebuild of the block list (DECISIONS.md D9).
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class build_index extends \core\task\scheduled_task {

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_build_index', 'tool_le_block_sorteur');
    }

    /**
     * Rebuild every row: hiding a block on its page doesn't change the block's time modified, so an
     * incremental run would miss it.
     */
    public function execute() {
        $count = (new \tool_le_block_sorteur\local\indexer())->build(true);
        mtrace("Indexed $count blocks.");
    }
}
