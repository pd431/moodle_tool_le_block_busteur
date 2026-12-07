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

namespace tool_le_block_sorteur;

/**
 * Who can use the block list (DECISIONS.md D11).
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class access_test extends \advanced_testcase {

    public function test_only_admins_until_granted(): void {
        global $DB;
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $managerrole = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerrole, $manager->id, \context_system::instance());
        $system = \context_system::instance();
        $this->assertFalse(has_capability('tool/le_block_sorteur:manage', $system, $manager));
        $this->assertTrue(has_capability('tool/le_block_sorteur:manage', $system, get_admin()));
        assign_capability('tool/le_block_sorteur:manage', CAP_ALLOW, $managerrole, $system);
        $this->assertTrue(has_capability('tool/le_block_sorteur:manage', $system, $manager));
    }
}
