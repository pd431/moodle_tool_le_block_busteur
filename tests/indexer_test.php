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

use tool_le_block_sorteur\local\indexer;
use tool_le_block_sorteur\local\repository;

/**
 * The block list: grouping and counting (DECISIONS.md D4, D9, D16).
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_le_block_sorteur\local\indexer
 * @covers     \tool_le_block_sorteur\local\repository
 * @covers     \tool_le_block_sorteur\local\scope
 */
final class indexer_test extends \advanced_testcase {
    /** @var \tool_le_block_sorteur_generator */
    private $gen;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->gen = $this->getDataGenerator()->get_plugin_generator('tool_le_block_sorteur');
    }

    /**
     * A Text block on a context.
     *
     * @param \context $context
     * @param string $text
     * @param array $extra
     * @return \stdClass
     */
    private function block(\context $context, string $text, array $extra = []): \stdClass {
        return $this->gen->create_html_block(['parentcontextid' => $context->id, 'title' => 'T', 'text' => $text] + $extra);
    }

    /**
     * The list's rows keyed by preview text.
     *
     * @param string $sort
     * @return array
     */
    private function rows(string $sort = 'copies'): array {
        $rows = (new repository())->page('', $sort, false, 0, 100);
        return $rows;
    }

    /**
     * The one list row whose sample block has this text.
     *
     * @param string $text
     * @return \stdClass
     */
    private function row_for(string $text): \stdClass {
        global $DB;
        foreach ($this->rows() as $row) {
            $config = local\fingerprint::decode_config($DB->get_field('block_instances', 'configdata', ['id' => $row->sampleid]));
            if ($config && ($config->text ?? null) === $text) {
                return $row;
            }
        }
        $this->fail("No row for $text");
    }

    /**
     * Text of a block instance.
     *
     * @param int $id
     * @return string|null
     */
    private function text_of($id): ?string {
        global $DB;
        $config = local\fingerprint::decode_config($DB->get_field('block_instances', 'configdata', ['id' => $id]));
        return $config->text ?? null;
    }

    public function test_copies_group_and_courses_count_activity_pages_once(): void {
        $c1 = $this->getDataGenerator()->create_course();
        $c2 = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $c1->id]);
        $this->block(\context_course::instance($c1->id), '<p>Ring</p>');
        $this->block(\context_course::instance($c1->id), '<p>Ring</p>');
        $this->block(\context_module::instance($assign->cmid), '<p>Ring</p>');
        $this->block(\context_course::instance($c2->id), '<p>Ring</p>');
        $this->block(\context_course::instance($c2->id), '<p>Ring </p>');
        (new indexer())->build();

        $row = $this->row_for('<p>Ring</p>');
        $this->assertEquals(4, $row->copies);
        $this->assertEquals(2, $row->courses);
        $this->assertEquals(0, $row->viacategory);
        $this->assertEquals(1, $this->row_for('<p>Ring </p>')->copies);
        $this->assertEquals('<p>Ring</p>', $this->text_of($this->rows()[0]->sampleid), 'Most copies first');
    }

    public function test_category_block_counts_courses_it_reaches(): void {
        $cat = $this->getDataGenerator()->create_category();
        $sub = $this->getDataGenerator()->create_category(['parent' => $cat->id]);
        $this->getDataGenerator()->create_course(['category' => $cat->id]);
        $this->getDataGenerator()->create_course(['category' => $sub->id]);
        $this->getDataGenerator()->create_course();
        $this->block(
            \context_coursecat::instance($cat->id),
            '<p>Closed</p>',
            ['showinsubcontexts' => 1, 'pagetypepattern' => 'course-view-*']
        );
        $this->block(
            \context_coursecat::instance($cat->id),
            '<p>Category page only</p>',
            ['showinsubcontexts' => 1, 'pagetypepattern' => 'course-index-category']
        );
        (new indexer())->build();

        $row = $this->row_for('<p>Closed</p>');
        $this->assertEquals(1, $row->copies);
        $this->assertEquals(2, $row->viacategory);
        $this->assertEquals(2, $row->courses);
        $this->assertEquals(0, $this->row_for('<p>Category page only</p>')->viacategory);
        $this->assertEquals('<p>Closed</p>', $this->text_of($this->rows('viacategory')[0]->sampleid), 'Sort by Via category');
    }

    public function test_hidden_copy_is_a_copy_but_not_a_course(): void {
        $c1 = $this->getDataGenerator()->create_course();
        $c2 = $this->getDataGenerator()->create_course();
        $this->block(\context_course::instance($c1->id), '<p>x</p>');
        $this->block(\context_course::instance($c2->id), '<p>x</p>', ['hidden' => 1]);
        (new indexer())->build();
        $row = $this->row_for('<p>x</p>');
        $this->assertEquals(2, $row->copies);
        $this->assertEquals(1, $row->courses);
    }

    public function test_dashboard_blocks_are_not_listed(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->block(\context_user::instance($user->id), '<p>Private</p>');
        (new indexer())->build();
        foreach ($this->rows() as $row) {
            $this->assertNotEquals('<p>Private</p>', $this->text_of($row->sampleid));
        }
    }

    public function test_blocks_without_settings_are_one_row_per_type(): void {
        global $DB;
        $DB->delete_records('block_instances', ['blockname' => 'calendar_month']);
        $c1 = $this->getDataGenerator()->create_course();
        $c2 = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_block('calendar_month', ['parentcontextid' => \context_course::instance($c1->id)->id]);
        $this->getDataGenerator()->create_block('calendar_month', ['parentcontextid' => \context_course::instance($c2->id)->id]);
        (new indexer())->build();
        $rows = (new repository())->page('calendar_month', 'copies', false, 0, 10);
        $this->assertCount(1, $rows);
        $this->assertEquals(2, $rows[0]->copies);
        $this->assertEquals(1, (new repository())->count('calendar_month'));
    }

    public function test_rebuild_drops_deleted_blocks_and_picks_up_edits(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $a = $this->block(\context_course::instance($course->id), '<p>a</p>');
        $b = $this->block(\context_course::instance($course->id), '<p>a</p>');
        (new indexer())->build();
        blocks_delete_instance($a);
        $config = (object) ['title' => 'T', 'format' => 1, 'text' => '<p>b</p>'];
        $DB->update_record('block_instances', (object) ['id' => $b->id, 'configdata' => base64_encode(serialize($config)),
            'timemodified' => time() + 1]);
        $this->waitForSecond();
        (new indexer())->build();
        $this->assertEquals(1, $DB->count_records('tool_le_block_sorteur_idx', ['blockname' => 'html']));
        $this->assertEquals(1, $this->row_for('<p>b</p>')->copies);
        $this->assertNotEmpty(get_config('tool_le_block_sorteur', 'lastbuilt'));
    }
}
