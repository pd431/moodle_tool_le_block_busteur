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

use tool_le_block_sorteur\local\actions;
use tool_le_block_sorteur\local\fingerprint;
use tool_le_block_sorteur\local\indexer;

/**
 * Delete, edit and undo (DECISIONS.md D6 to D10, D13).
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_le_block_sorteur\local\actions
 * @covers     \tool_le_block_sorteur\local\snapshot
 */
final class actions_test extends \advanced_testcase {
    /** @var \tool_le_block_sorteur_generator */
    private $gen;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->gen = $this->getDataGenerator()->get_plugin_generator('tool_le_block_sorteur');
    }

    /**
     * A Text block on a course page.
     *
     * @param \stdClass $course
     * @param string $text
     * @param array $extra
     * @return \stdClass
     */
    private function block(\stdClass $course, string $text, array $extra = []): \stdClass {
        return $this->gen->create_html_block($extra + ['parentcontextid' => \context_course::instance($course->id)->id,
            'title' => 'Support', 'text' => $text]);
    }

    /**
     * Fingerprint of a live block.
     *
     * @param int $id
     * @return string
     */
    private function fp(int $id): string {
        global $DB;
        return fingerprint::for_instance($DB->get_record('block_instances', ['id' => $id]));
    }

    public function test_delete_removes_every_copy_and_undo_puts_them_back(): void {
        global $DB;
        $c1 = $this->getDataGenerator()->create_course();
        $c2 = $this->getDataGenerator()->create_course();
        $a = $this->block($c1, '<p><img src="@@PLUGINFILE@@/logo.jpg"></p>', ['files' => ['logo.jpg' => 'LOGO'],
            'hidden' => 1, 'defaultweight' => 3]);
        $b = $this->block($c2, '<p><img src="@@PLUGINFILE@@/logo.jpg"></p>', ['files' => ['logo.jpg' => 'LOGO']]);
        $keep = $this->block($c2, '<p>Keep</p>');
        (new indexer())->build();
        $fp = $this->fp($a->id);
        $this->assertSame($fp, $this->fp($b->id));

        $sink = $this->redirectEvents();
        $changeid = actions::create_delete(['fingerprints' => [$fp]], 'test');
        $this->assertTrue(actions::run_or_queue($changeid));
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\block_deleted);
        $sink->close();

        $this->assertFalse($DB->record_exists('block_instances', ['id' => $a->id]));
        $this->assertFalse($DB->record_exists('block_instances', ['id' => $b->id]));
        $this->assertTrue($DB->record_exists('block_instances', ['id' => $keep->id]));
        $this->assertEquals(2, actions::counts($changeid)[actions::DONE]);
        $this->assertCount(2, $events);
        $this->assertEquals(\context_course::instance($c1->id)->id, reset($events)->contextid, 'Logged on the course');
        $this->assertEquals(0, $DB->count_records('tool_le_block_sorteur_idx', ['fingerprint' => $fp]));

        actions::run_or_queue($changeid, true);
        $restored = $DB->get_records('block_instances', ['blockname' => 'html', 'parentcontextid' =>
            \context_course::instance($c1->id)->id]);
        $this->assertCount(1, $restored);
        $restored = reset($restored);
        $this->assertSame($fp, $this->fp($restored->id), 'Same settings and files');
        $this->assertEquals(3, $restored->defaultweight);
        $this->assertEquals(
            0,
            $DB->get_field('block_positions', 'visible', ['blockinstanceid' => $restored->id]),
            'Still hidden on its page'
        );
        $this->assertEquals(2, $DB->count_records('tool_le_block_sorteur_idx', ['fingerprint' => $fp]));
        $this->assertEquals('undone', $DB->get_field('tool_le_block_sorteur_chg', 'state', ['id' => $changeid]));
    }

    public function test_block_changed_after_the_list_was_built_is_skipped(): void {
        global $DB;
        $c1 = $this->getDataGenerator()->create_course();
        $a = $this->block($c1, '<p>x</p>');
        $b = $this->block($c1, '<p>x</p>');
        (new indexer())->build();
        $fp = $this->fp($a->id);
        $DB->set_field(
            'block_instances',
            'configdata',
            base64_encode(serialize((object) ['text' => 'changed'])),
            ['id' => $b->id]
        );
        $changeid = actions::create_delete(['fingerprints' => [$fp]], 'test');
        actions::run($changeid);
        $this->assertTrue($DB->record_exists('block_instances', ['id' => $b->id]));
        $counts = actions::counts($changeid);
        $this->assertEquals(1, $counts[actions::DONE]);
        $this->assertEquals(1, $counts[actions::SKIPPED]);
        $this->assertEquals('reason_changed', $DB->get_field(
            'tool_le_block_sorteur_item',
            'reason',
            ['changeid' => $changeid, 'blockinstanceid' => $b->id]
        ));
    }

    public function test_delete_whole_type_by_filter(): void {
        global $DB;
        $c1 = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_block('calendar_month', ['parentcontextid' => \context_course::instance($c1->id)->id]);
        $this->getDataGenerator()->create_block('calendar_month', ['parentcontextid' => \context_course::instance($c1->id)->id]);
        $text = $this->block($c1, '<p>x</p>');
        (new indexer())->build();
        $changeid = actions::create_delete(['blockname' => 'calendar_month'], 'test');
        actions::run($changeid);
        $this->assertEquals(0, $DB->count_records('block_instances', ['blockname' => 'calendar_month']));
        $this->assertTrue($DB->record_exists('block_instances', ['id' => $text->id]));
    }

    public function test_large_change_runs_in_background_and_resumes(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        for ($i = 0; $i < actions::INLINE_LIMIT + 5; $i++) {
            $last = $this->block($course, '<p>Banner</p>');
        }
        (new indexer())->build();
        $changeid = actions::create_delete(['fingerprints' => [$this->fp($last->id)]], 'test');
        // A run that stopped part way: some items done, the rest pending.
        $first = $DB->get_records('tool_le_block_sorteur_item', ['changeid' => $changeid], 'id', 'id, blockinstanceid', 0, 10);
        foreach ($first as $item) {
            blocks_delete_instance($DB->get_record('block_instances', ['id' => $item->blockinstanceid]));
            $DB->set_field('tool_le_block_sorteur_item', 'state', actions::DONE, ['id' => $item->id]);
        }
        $this->assertFalse(actions::run_or_queue($changeid));
        $this->assertEquals('queued', $DB->get_field('tool_le_block_sorteur_chg', 'state', ['id' => $changeid]));
        $this->runAdhocTasks(task\process_change::class);
        $this->assertEquals(0, $DB->count_records('block_instances', ['blockname' => 'html']));
        $counts = actions::counts($changeid);
        $this->assertEquals(actions::INLINE_LIMIT + 5, $counts[actions::DONE]);
        $this->assertEquals(0, $counts[actions::SKIPPED]);
        $this->assertEquals('done', $DB->get_field('tool_le_block_sorteur_chg', 'state', ['id' => $changeid]));
    }

    public function test_edit_changes_every_copy_files_included_and_undo_reverts(): void {
        global $DB, $USER;
        $c1 = $this->getDataGenerator()->create_course();
        $c2 = $this->getDataGenerator()->create_course();
        $a = $this->block($c1, '<p>Ring x5555</p>', ['files' => ['old.png' => 'OLD']]);
        $b = $this->block($c2, '<p>Ring x5555</p>', ['files' => ['old.png' => 'OLD']]);
        $other = $this->block($c2, '<p>Ring x5555.</p>');
        $target = $this->block($c1, '<p>Ring x7777</p>', ['title' => 'New title', 'files' => ['new.png' => 'NEW']]);
        (new indexer())->build();
        $fp = $this->fp($a->id);

        // The form's draft area, holding the new file.
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/', 'filename' => 'new.png'], 'NEW');
        $text = ['text' => '<p>Ring x7777</p>', 'format' => FORMAT_HTML, 'itemid' => $draftid];
        $changeid = actions::create_edit($fp, 'New title', $text);
        actions::run_or_queue($changeid);

        $this->assertSame($this->fp($target->id), $this->fp($a->id), 'Now the same block as the target');
        $this->assertSame($this->fp($target->id), $this->fp($b->id));
        $this->assertNotSame($this->fp($target->id), $this->fp($other->id), 'Other blocks untouched');
        $this->assertEquals(
            3,
            $DB->count_records('tool_le_block_sorteur_idx', ['fingerprint' => $this->fp($target->id)]),
            'Rows merge'
        );

        actions::undo($changeid);
        $this->assertSame($fp, $this->fp($a->id));
        $this->assertSame($fp, $this->fp($b->id));
    }

    public function test_only_text_blocks_can_be_edited(): void {
        $c1 = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_block('calendar_month', ['parentcontextid' => \context_course::instance($c1->id)->id]);
        (new indexer())->build();
        $fp = fingerprint::compute('calendar_month', null, []);
        $this->expectException(\moodle_exception::class);
        actions::create_edit($fp, 'x', ['text' => 'x', 'format' => 1, 'itemid' => 0]);
    }

    public function test_cleanup_forgets_changes_after_30_days(): void {
        global $DB;
        $c1 = $this->getDataGenerator()->create_course();
        $a = $this->block($c1, '<p>x</p>', ['files' => ['f.txt' => 'F']]);
        (new indexer())->build();
        $changeid = actions::create_delete(['fingerprints' => [$this->fp($a->id)]], 'test');
        actions::run($changeid);
        $system = \context_system::instance();
        $fs = get_file_storage();
        $this->assertNotEmpty($fs->get_area_files($system->id, 'tool_le_block_sorteur', 'snapshot', false, 'id', false));
        $DB->set_field('tool_le_block_sorteur_chg', 'timecreated', time() - 31 * DAYSECS, ['id' => $changeid]);
        $this->expectOutputRegex('/Removed 1/');
        (new task\cleanup())->execute();
        $this->assertFalse($DB->record_exists('tool_le_block_sorteur_chg', ['id' => $changeid]));
        $this->assertEmpty($fs->get_area_files($system->id, 'tool_le_block_sorteur', 'snapshot', false, 'id', false));
    }
}
