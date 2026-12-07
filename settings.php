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

/**
 * Admin pages.
 *
 * @package    tool_le_block_busteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig || has_capability('tool/le_block_busteur:manage', context_system::instance())) {
    $ADMIN->add('reports', new admin_externalpage(
        'tool_le_block_busteur_list',
        new lang_string('blocklist', 'tool_le_block_busteur'),
        new moodle_url('/admin/tool/le_block_busteur/index.php'),
        'tool/le_block_busteur:manage'
    ));
    $ADMIN->add('reports', new admin_externalpage(
        'tool_le_block_busteur_changes',
        new lang_string('recentchanges', 'tool_le_block_busteur'),
        new moodle_url('/admin/tool/le_block_busteur/changes.php'),
        'tool/le_block_busteur:manage'
    ));
}
