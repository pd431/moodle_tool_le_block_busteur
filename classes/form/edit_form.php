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

namespace tool_le_block_busteur\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Edit every copy of a Text block: the same fields as the Text block's own form.
 *
 * @package    tool_le_block_busteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class edit_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'fp');
        $mform->setType('fp', PARAM_ALPHANUM);
        $mform->addElement('static', 'scope', '', $this->_customdata['scope']);
        $mform->addElement('text', 'title', get_string('configtitle', 'block_html'));
        $mform->setType('title', PARAM_TEXT);
        $mform->addElement(
            'editor',
            'text',
            get_string('configcontent', 'block_html'),
            null,
            \tool_le_block_busteur\local\actions::editor_options()
        );
        $mform->setType('text', PARAM_RAW); // Cleaned on output, as block_html does.
        $this->add_action_buttons(true, get_string('savechanges'));
    }
}
