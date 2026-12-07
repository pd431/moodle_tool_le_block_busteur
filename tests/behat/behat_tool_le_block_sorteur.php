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
 * Behat steps for the block list.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Behat steps for the block list.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_le_block_sorteur extends behat_base {

    /**
     * Build the block list now, as the nightly task does.
     *
     * @Given /^the block list is up to date$/
     */
    public function the_block_list_is_up_to_date(): void {
        (new \tool_le_block_sorteur\local\indexer())->build(true);
    }

    /**
     * Change a Text block's text directly, without rebuilding the list.
     *
     * @Given /^the "(?P<title_string>(?:[^"]|\\")*)" html block in course "(?P<course_string>(?:[^"]|\\")*)" text is changed to "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $title
     * @param string $shortname
     * @param string $text
     */
    public function html_block_text_is_changed(string $title, string $shortname, string $text): void {
        global $DB;
        $course = $DB->get_record('course', ['shortname' => $shortname], '*', MUST_EXIST);
        $context = context_course::instance($course->id);
        foreach ($DB->get_records('block_instances', ['blockname' => 'html', 'parentcontextid' => $context->id]) as $block) {
            $config = \tool_le_block_sorteur\local\fingerprint::decode_config($block->configdata);
            if ($config && ($config->title ?? '') === $title) {
                $config->text = $text;
                $DB->set_field('block_instances', 'configdata', base64_encode(serialize($config)), ['id' => $block->id]);
                return;
            }
        }
        throw new \Behat\Mink\Exception\ExpectationException("No '$title' Text block in $shortname", $this->getSession());
    }

    /**
     * Many copies of a block type, one per new course, without going through the UI.
     *
     * @Given /^(?P<count_number>\d+) "(?P<blockname_string>(?:[^"]|\\")*)" blocks exist across new courses$/
     * @param int $count
     * @param string $blockname
     */
    public function blocks_exist_across_new_courses(int $count, string $blockname): void {
        $generator = testing_util::get_data_generator();
        for ($i = 0; $i < $count; $i++) {
            $course = $generator->create_course(['shortname' => "bulk$blockname$i", 'fullname' => "Bulk $i"]);
            $generator->create_block($blockname, ['parentcontextid' => context_course::instance($course->id)->id,
                'pagetypepattern' => 'course-view-*']);
        }
    }

    /**
     * Click with Shift held, as a person extending a selection.
     *
     * @When /^I shift-click on "(?P<element_string>(?:[^"]|\\")*)" "(?P<selector_string>[^"]*)" in the "(?P<container_string>(?:[^"]|\\")*)" "(?P<containerselector_string>[^"]*)"$/
     * @param string $element
     * @param string $selector
     * @param string $container
     * @param string $containerselector
     */
    public function i_shift_click_on_in_the(string $element, string $selector, string $container, string $containerselector): void {
        $this->click_with_key('shiftKey', $element, $selector, $container, $containerselector);
    }

    /**
     * Click with Ctrl held, as a person adding one row to a selection.
     *
     * @When /^I ctrl-click on "(?P<element_string>(?:[^"]|\\")*)" "(?P<selector_string>[^"]*)" in the "(?P<container_string>(?:[^"]|\\")*)" "(?P<containerselector_string>[^"]*)"$/
     * @param string $element
     * @param string $selector
     * @param string $container
     * @param string $containerselector
     */
    public function i_ctrl_click_on_in_the(string $element, string $selector, string $container, string $containerselector): void {
        $this->click_with_key('ctrlKey', $element, $selector, $container, $containerselector);
    }

    /**
     * Dispatch a click with a modifier key held.
     *
     * @param string $key shiftKey or ctrlKey
     * @param string $element
     * @param string $selector
     * @param string $container
     * @param string $containerselector
     */
    private function click_with_key(string $key, string $element, string $selector, string $container,
            string $containerselector): void {
        $this->require_javascript();
        $node = $this->get_node_in_container($selector, $element, $containerselector, $container);
        $xpath = json_encode($node->getXpath());
        $this->execute_script("(function() {
            var el = document.evaluate($xpath, document, null, XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue;
            var opts = {bubbles: true, cancelable: true, view: window, $key: true};
            el.dispatchEvent(new MouseEvent('mousedown', opts));
            el.dispatchEvent(new MouseEvent('click', opts));
        })();");
        $this->wait_for_pending_js();
    }
}
