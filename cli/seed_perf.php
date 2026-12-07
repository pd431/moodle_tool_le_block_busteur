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
 * Test sites only: add many Text blocks to existing courses, then time the index build and the list query.
 *
 * Refuses to run unless $CFG->tool_le_block_sorteur_allow_seed is true in config.php.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['blocks' => 0, 'variants' => 500, 'help' => false], ['h' => 'help']);
if ($options['help'] || empty($CFG->tool_le_block_sorteur_allow_seed)) {
    cli_writeln("Test sites only. Set \$CFG->tool_le_block_sorteur_allow_seed = true, then:
php seed_perf.php --blocks=100000 [--variants=500]   add Text blocks (0 = only time the build and the list)");
    exit(0);
}

$contexts = $DB->get_fieldset_select('context', 'id', 'contextlevel = ?', [CONTEXT_COURSE]);
$now = time();
$batch = [];
for ($i = 0; $i < (int) $options['blocks']; $i++) {
    $variant = $i % max(1, (int) $options['variants']);
    $config = (object) ['title' => "Seed $variant", 'format' => 1, 'text' => "<p>Seed block text number $variant</p>"];
    $batch[] = (object) [
        'blockname' => 'html', 'parentcontextid' => $contexts[$i % count($contexts)], 'showinsubcontexts' => 0,
        'requiredbytheme' => 0, 'pagetypepattern' => 'course-view-*', 'subpagepattern' => null,
        'defaultregion' => 'side-pre', 'defaultweight' => 0,
        'configdata' => base64_encode(serialize($config)), 'timecreated' => $now, 'timemodified' => $now,
    ];
    if (count($batch) === 1000) {
        $DB->insert_records('block_instances', $batch);
        $batch = [];
    }
}
if ($batch) {
    $DB->insert_records('block_instances', $batch);
}
// Block contexts for the new instances.
context_helper::create_instances(CONTEXT_BLOCK);
cli_writeln('Blocks on the site: ' . $DB->count_records('block_instances'));

$start = microtime(true);
$count = (new \tool_le_block_sorteur\local\indexer())->build(true);
cli_writeln(sprintf('Index build: %d blocks in %.1f s', $count, microtime(true) - $start));

$repository = new \tool_le_block_sorteur\local\repository();
foreach (['copies', 'viacategory', 'courses'] as $sort) {
    $start = microtime(true);
    $repository->page('', $sort, false, 0, 50);
    $total = $repository->count('');
    cli_writeln(sprintf('List page sorted by %s: %.2f s (%d rows)', $sort, microtime(true) - $start, $total));
}
