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
 * Edit every copy of one Text block (DECISIONS.md D6).
 *
 * @package    tool_le_block_busteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_le_block_busteur\local\actions;
use tool_le_block_busteur\local\fingerprint;
use tool_le_block_busteur\local\repository;

$fp = required_param('fp', PARAM_ALPHANUM);

admin_externalpage_setup('tool_le_block_busteur_list');
$PAGE->set_url(new moodle_url('/admin/tool/le_block_busteur/edit.php', ['fp' => $fp]));
$listurl = new moodle_url('/admin/tool/le_block_busteur/index.php');

$sample = actions::sample_instance($fp);
if (!$sample || $sample->blockname !== 'html') {
    redirect($listurl, get_string('cannotedit', 'tool_le_block_busteur'), null, \core\output\notification::NOTIFY_WARNING);
}
$totals = (new repository())->totals(['fingerprints' => [$fp]]);
$a = (object) ['copies' => (int) $totals->copies, 'courses' => (int) $totals->courses];
$form = new \tool_le_block_busteur\form\edit_form(null, ['scope' => get_string('editscope', 'tool_le_block_busteur', $a)]);

if ($form->is_cancelled()) {
    redirect($listurl);
}
if ($data = $form->get_data()) {
    $changeid = actions::create_edit($fp, (string) $data->title, $data->text);
    $ran = actions::run_or_queue($changeid);
    $url = new moodle_url('/admin/tool/le_block_busteur/changes.php', ['id' => $changeid]);
    redirect($url, $ran ? '' : get_string('queued', 'tool_le_block_busteur', $a->copies));
}

$config = fingerprint::decode_config($sample->configdata) ?? new stdClass();
$blockcontext = context_block::instance($sample->id);
$draftid = file_get_submitted_draft_itemid('text');
$text = file_prepare_draft_area(
    $draftid,
    $blockcontext->id,
    'block_html',
    'content',
    0,
    actions::editor_options(),
    $config->text ?? ''
);
$form->set_data([
    'fp' => $fp,
    'title' => $config->title ?? '',
    'text' => ['text' => $text, 'format' => $config->format ?? FORMAT_HTML, 'itemid' => $draftid],
]);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('editheading', 'tool_le_block_busteur'));
$form->display();
echo $OUTPUT->footer();
