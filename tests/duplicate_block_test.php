<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_mastermind_assistant;

/**
 * Two copies of the block on one page: only the first shows.
 *
 * @package    block_mastermind_assistant
 * @covers     \block_mastermind_assistant
 * @copyright  2026 The Namers <info@mastermindassistant.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class duplicate_block_test extends \advanced_testcase {
    /**
     * A course page with the site-wide block (created at install) plus a copy added in the course.
     *
     * @return array [moodle_page, block_mastermind_assistant[]]
     */
    private function page_with_two_copies(): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/blocks/moodleblock.class.php');
        require_once($CFG->dirroot . '/blocks/mastermind_assistant/block_mastermind_assistant.php');
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->assertTrue($DB->record_exists(
            'block_instances',
            ['blockname' => 'mastermind_assistant', 'parentcontextid' => SYSCONTEXTID, 'showinsubcontexts' => 1]
        ));
        $DB->insert_record('block_instances', (object) [
            'blockname' => 'mastermind_assistant', 'parentcontextid' => $context->id, 'showinsubcontexts' => 0,
            'pagetypepattern' => 'course-view-*', 'subpagepattern' => null, 'defaultregion' => 'side-pre',
            'defaultweight' => 1, 'configdata' => '', 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_pagetype('course-view-topics');
        $page->set_url(new \moodle_url('/course/view.php', ['id' => $course->id]));
        $page->blocks->add_regions(['side-pre'], false);
        $page->blocks->set_default_region('side-pre');
        $page->blocks->load_blocks();
        $blocks = array_values(array_filter(
            $page->blocks->get_blocks_for_region('side-pre'),
            static fn($b) => $b instanceof \block_mastermind_assistant
        ));
        return [$page, $blocks];
    }

    public function test_only_the_first_copy_on_a_page_shows(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $blocks] = $this->page_with_two_copies();
        $this->assertCount(2, $blocks);
        $shown = array_filter($blocks, static fn($b) => !$b->is_empty());
        $this->assertCount(1, $shown, 'Two copies share element ids and JavaScript; only one may render.');
        $this->assertSame($blocks[0], reset($shown));
    }

    public function test_the_extra_copy_explains_itself_while_editing(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $USER->editing = 1;
        [, $blocks] = $this->page_with_two_copies();
        // Moodle asks the blocks of a region for content in page order.
        $this->assertStringNotContainsString(
            get_string('duplicateblock', 'block_mastermind_assistant'),
            $blocks[0]->get_content()->text
        );
        $this->assertStringContainsString(
            get_string('duplicateblock', 'block_mastermind_assistant'),
            $blocks[1]->get_content()->text
        );
        $this->assertFalse($blocks[1]->is_empty(), 'While editing, the extra copy stays visible so it can be deleted.');
    }
}
