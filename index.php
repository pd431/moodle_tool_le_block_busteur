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
 * The block list: one row per distinct block on the site.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_le_block_sorteur\local\actions;
use tool_le_block_sorteur\local\repository;
use tool_le_block_sorteur\output\preview;

$blockname = optional_param('blockname', '', PARAM_PLUGIN);
$sort = optional_param('sort', 'copies', PARAM_ALPHA);
$dir = optional_param('dir', 'desc', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;
if (!array_key_exists($sort, repository::SORTS)) {
    $sort = 'copies';
}
$asc = $dir === 'asc';

admin_externalpage_setup('tool_le_block_sorteur_list');
$baseurl = new moodle_url('/admin/tool/le_block_sorteur/index.php', ['blockname' => $blockname, 'sort' => $sort,
    'dir' => $asc ? 'asc' : 'desc']);
$PAGE->set_url($baseurl, ['page' => $page]);

if (optional_param('rebuild', false, PARAM_BOOL) && confirm_sesskey()) {
    \core\task\manager::queue_adhoc_task(new \tool_le_block_sorteur\task\rebuild_index(), true);
    redirect($baseurl, get_string('rebuildqueued', 'tool_le_block_sorteur'), null, \core\output\notification::NOTIFY_INFO);
}

$repository = new repository();
$lastbuilt = get_config('tool_le_block_sorteur', 'lastbuilt');
$total = $repository->count($blockname);
$rows = [];
foreach ($repository->page($blockname, $sort, $asc, $page, $perpage) as $group) {
    $instance = $DB->get_record('block_instances', ['id' => $group->sampleid]);
    $preview = preview::of($instance ?: null);
    $rows[] = [
        'fingerprint' => $group->fingerprint,
        'typename' => repository::type_name($group->blockname),
        'title' => $preview['title'],
        'previewhtml' => $preview['html'],
        'long' => $preview['long'],
        'nosettings' => !$preview['hassettings'],
        'copies' => (int) $group->copies,
        'viacategory' => (int) $group->viacategory,
        'courses' => (int) $group->courses,
        'canedit' => $group->blockname === 'html' && $instance,
        'editurl' => (new moodle_url('/admin/tool/le_block_sorteur/edit.php', ['fp' => $group->fingerprint]))->out(false),
        'deleteurl' => (new moodle_url(
            '/admin/tool/le_block_sorteur/confirm.php',
            ['fingerprints[]' => $group->fingerprint]
        ))->out(false),
        'label' => get_string(
            'selectrow',
            'tool_le_block_sorteur',
            $preview['title'] !== '' ? $preview['title'] : repository::type_name($group->blockname)
        ),
    ];
}

$columns = [];
foreach (['copies', 'viacategory', 'courses'] as $key) {
    $issorted = $key === $sort;
    $nextdir = ($issorted && !$asc) ? 'asc' : 'desc';
    $columns[] = [
        'url' => (new moodle_url($baseurl, ['sort' => $key, 'dir' => $nextdir]))->out(false),
        'label' => get_string('col_' . $key, 'tool_le_block_sorteur'),
        'sorted' => $issorted,
        'asc' => $issorted && $asc,
        'desc' => $issorted && !$asc,
    ];
}

$types = [];
foreach ($repository->block_types() as $name => $label) {
    $types[] = ['value' => $name, 'label' => $label, 'selected' => $name === $blockname];
}

$context = [
    'lastbuilt' => $lastbuilt ? userdate($lastbuilt) : false,
    'sesskey' => sesskey(),
    'rebuildurl' => (new moodle_url('/admin/tool/le_block_sorteur/index.php'))->out(false),
    'filterurl' => (new moodle_url('/admin/tool/le_block_sorteur/index.php'))->out(false),
    'confirmurl' => (new moodle_url('/admin/tool/le_block_sorteur/confirm.php'))->out(false),
    'types' => $types,
    'blockname' => $blockname,
    'sort' => $sort,
    'dir' => $asc ? 'asc' : 'desc',
    'rows' => $rows,
    'hasrows' => !empty($rows),
    'total' => $total,
    'sortcols' => $columns,
    'pagingbar' => $OUTPUT->paging_bar($total, $page, $perpage, $baseurl),
];

$PAGE->requires->js_call_amd('tool_le_block_sorteur/selection', 'init', ['#tool-le-block-sorteur-form', $total]);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('blocklist', 'tool_le_block_sorteur'));
echo $OUTPUT->render_from_template('tool_le_block_sorteur/block_list', $context);
echo $OUTPUT->footer();
