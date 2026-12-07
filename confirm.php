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
 * Confirm, then delete every copy of the selected blocks (DECISIONS.md D7, D14, D15).
 *
 * @package    tool_le_block_busteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_le_block_busteur\local\actions;
use tool_le_block_busteur\local\repository;

$fingerprints = optional_param_array('fingerprints', [], PARAM_ALPHANUM);
$allmatching = optional_param('allmatching', 0, PARAM_BOOL);
$blockname = optional_param('blockname', '', PARAM_PLUGIN);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

admin_externalpage_setup('tool_le_block_busteur_list');
$PAGE->set_url(new moodle_url('/admin/tool/le_block_busteur/confirm.php'));
$listurl = new moodle_url('/admin/tool/le_block_busteur/index.php', ['blockname' => $blockname]);

$selection = $allmatching ? ['blockname' => $blockname] : ['fingerprints' => $fingerprints];
$totals = (new repository())->totals($selection);
if ((int) $totals->copies === 0) {
    redirect(
        $listurl,
        get_string('nothingselected', 'tool_le_block_busteur'),
        null,
        \core\output\notification::NOTIFY_WARNING
    );
}

if ($confirm && confirm_sesskey()) {
    $a = (object) ['copies' => (int) $totals->copies, 'courses' => (int) $totals->courses];
    $changeid = actions::create_delete($selection, get_string('description_delete', 'tool_le_block_busteur', $a));
    $ran = actions::run_or_queue($changeid);
    $url = new moodle_url('/admin/tool/le_block_busteur/changes.php', ['id' => $changeid]);
    if ($ran) {
        redirect($url);
    }
    redirect($url, get_string('queued', 'tool_le_block_busteur', $a->copies), null, \core\output\notification::NOTIFY_INFO);
}

// Whole block type: say so plainly (D14).
$wholetypes = [];
if ($fingerprints && !$allmatching) {
    [$insql, $params] = $DB->get_in_or_equal($fingerprints, SQL_PARAMS_NAMED);
    $names = $DB->get_fieldset_sql(
        "SELECT DISTINCT blockname FROM {tool_le_block_busteur_idx} WHERE fingerprint $insql",
        $params
    );
    foreach ($names as $name) {
        $others = $DB->count_records_sql("SELECT COUNT(1) FROM {tool_le_block_busteur_idx}
                                          WHERE blockname = :name AND NOT fingerprint $insql", $params + ['name' => $name]);
        if ($others === 0) {
            $wholetypes[] = repository::type_name($name);
        }
    }
} else if ($allmatching) {
    $wholetypes = $blockname === '' ? [] : [repository::type_name($blockname)];
}

$courses = array_values(array_map(fn($name) => ['name' => format_string($name)], $totals->courselist));
$hidden = [['name' => 'confirm', 'value' => 1], ['name' => 'sesskey', 'value' => sesskey()],
    ['name' => 'allmatching', 'value' => $allmatching ? 1 : 0], ['name' => 'blockname', 'value' => $blockname]];
if (!$allmatching) {
    foreach ($fingerprints as $fp) {
        $hidden[] = ['name' => 'fingerprints[]', 'value' => $fp];
    }
}
$a = (object) ['copies' => (int) $totals->copies, 'courses' => (int) $totals->courses];
$context = [
    'question' => get_string('confirmdelete', 'tool_le_block_busteur', $a),
    'wholetypes' => $allmatching && $blockname === '' ? [['message' => get_string('wholesite', 'tool_le_block_busteur')]] :
        array_map(fn($t) => ['message' => get_string('wholetype', 'tool_le_block_busteur', $t)], $wholetypes),
    'courses' => $courses,
    'more' => max(0, (int) $totals->direct - count($courses)),
    'undonote' => get_string('undonote', 'tool_le_block_busteur'),
    'backgroundnote' => $totals->copies > actions::INLINE_LIMIT,
    'action' => $PAGE->url->out(false),
    'hidden' => $hidden,
    'cancelurl' => $listurl->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('deleteheading', 'tool_le_block_busteur'));
echo $OUTPUT->render_from_template('tool_le_block_busteur/confirm', $context);
echo $OUTPUT->footer();
