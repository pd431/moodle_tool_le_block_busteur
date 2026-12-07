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

namespace tool_le_block_sorteur\event;

/**
 * A block was restored from the block list. Logged against the page the block is on (DECISIONS.md D11).
 *
 * @property-read array $other {
 *      - int changeid: the change it is part of
 *      - string blockname: block type
 * }
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_restored extends \core\event\base {

    /**
     * Init.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'block_instances';
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_block_restored', 'tool_le_block_sorteur');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' restored the '{$this->other['blockname']}' block with id '$this->objectid' " .
            "(change {$this->other['changeid']}).";
    }

    /**
     * Where to see it.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/le_block_sorteur/changes.php', ['id' => $this->other['changeid']]);
    }

    /**
     * Validate.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['changeid']) || !isset($this->other['blockname'])) {
            throw new \coding_exception('changeid and blockname must be set in other.');
        }
    }

    /**
     * Object id mapping for restore: none, blocks are not restored by id.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'block_instances', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Other mapping for restore.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
