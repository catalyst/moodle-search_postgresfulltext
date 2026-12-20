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

namespace search_postgresfulltext;

/**
 * Tests the search engine in context, i.e. searching real Moodle content.
 *
 * @package search_postgresfulltext
 * @copyright 2026 The Open University
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class in_context_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();

        // Set core search to use the postgresfulltext engine.
        set_config('searchengine', 'postgresfulltext');
        set_config('enableglobalsearch', true);
    }

    /**
     * Ensure that contextid restrictions to search work, for admins with manual restriction
     */
    public function test_search_with_context_restrictions_as_admin(): void {
        // Create three activities for searching.
        $generator = self::getDataGenerator();
        $generator->create_module('page', ['course' => SITEID, 'content' => 'First frog']);
        $page2 = $generator->create_module('page', ['course' => SITEID, 'content' => 'Second frog']);
        $generator->create_module('page', ['course' => SITEID, 'content' => 'Only toad']);
        $context2 = \context_module::instance($page2->cmid);

        // Index.
        $manager = \core_search\manager::instance();
        $manager->index();

        $this->setAdminUser();

        // Try with and without a course restriction.
        foreach ([false, true] as $wholesite) {
            // With no context restriction - both results.
            $querydata = new \stdClass();
            $querydata->q = 'frog';
            if (!$wholesite) {
                $querydata->courseids = [SITEID];
            }
            $results = $manager->search($querydata);
            $this->assertCount(2, array_keys($results));

            // With context restriction - only one result (the second frog), highlighted.
            $querydata->contextids = [$context2->id];
            $results = $manager->search($querydata);
            $this->assertCount(1, array_keys($results));
            $this->assertEquals('Second @@HI_S@@frog@@HI_E@@', $results[0]->get('content'));
        }
    }
}
