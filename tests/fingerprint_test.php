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

use tool_le_block_sorteur\local\fingerprint;

/**
 * What makes two blocks the same (DECISIONS.md D2, D3, D18).
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_le_block_sorteur\local\fingerprint
 */
final class fingerprint_test extends \advanced_testcase {
    /**
     * Encode settings as core does.
     *
     * @param array $config
     * @return string
     */
    private function enc(array $config): string {
        return base64_encode(serialize((object) $config));
    }

    public function test_same_settings_in_any_key_order_match(): void {
        $a = fingerprint::compute('html', $this->enc(['title' => 'Support', 'format' => 1, 'text' => '<p>x</p>']), []);
        $b = fingerprint::compute('html', $this->enc(['text' => '<p>x</p>', 'title' => 'Support', 'format' => 1]), []);
        $this->assertSame($a, $b);
    }

    public function test_one_space_is_a_different_block(): void {
        $a = fingerprint::compute('html', $this->enc(['title' => 'S', 'text' => '<p>Ring x5555</p>']), []);
        $b = fingerprint::compute('html', $this->enc(['title' => 'S', 'text' => '<p>Ring  x5555</p>']), []);
        $this->assertNotSame($a, $b);
    }

    public function test_title_counts(): void {
        $a = fingerprint::compute('html', $this->enc(['title' => 'A', 'text' => 'x']), []);
        $b = fingerprint::compute('html', $this->enc(['title' => 'B', 'text' => 'x']), []);
        $this->assertNotSame($a, $b);
    }

    public function test_block_type_counts(): void {
        $this->assertNotSame(fingerprint::compute('calendar_month', null, []), fingerprint::compute('calendar_upcoming', null, []));
    }

    public function test_no_settings_and_empty_settings_match(): void {
        $this->assertSame(
            fingerprint::compute('news_items', null, []),
            fingerprint::compute('news_items', base64_encode(serialize(new \stdClass())), [])
        );
        $this->assertSame(fingerprint::compute('news_items', null, []), fingerprint::compute('news_items', '', []));
    }

    public function test_file_content_counts_and_order_does_not(): void {
        $config = $this->enc(['text' => '<img src="@@PLUGINFILE@@/logo.jpg">']);
        $a = fingerprint::compute('html', $config, ['content/0/logo.jpg:aaa', 'content/0/b.png:bbb']);
        $b = fingerprint::compute('html', $config, ['content/0/b.png:bbb', 'content/0/logo.jpg:aaa']);
        $c = fingerprint::compute('html', $config, ['content/0/logo.jpg:ccc', 'content/0/b.png:bbb']);
        $this->assertSame($a, $b);
        $this->assertNotSame($a, $c);
    }

    public function test_files_for_contexts_skips_directories_and_other_components(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_le_block_sorteur');
        $block = $generator->create_html_block(['parentcontextid' => \context_course::instance($course->id)->id,
            'files' => ['logo.jpg' => 'LOGO']]);
        $context = \context_block::instance($block->id);
        get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'user',
            'filearea' => 'draft', 'itemid' => 1, 'filepath' => '/', 'filename' => 'x.txt'], 'X');
        $files = fingerprint::files_for_contexts([$context->id]);
        $this->assertSame(['content/0/logo.jpg:' . sha1('LOGO')], $files[$context->id]);
    }

    public function test_decode_never_builds_other_classes(): void {
        $config = fingerprint::decode_config(base64_encode('O:8:"DateTime":0:{}'));
        $this->assertInstanceOf(\stdClass::class, $config);
        $this->assertNull(fingerprint::decode_config('not base64 !!'));
    }
}
