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
 * Unit tests for the question management listing's status label/action logic.
 *
 * @package    mod_playerpuzzle
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpuzzle\local;

/**
 * Tests for question_list_service.
 *
 * @covers \mod_playerpuzzle\local\question_list_service
 */
final class question_list_service_test extends \advanced_testcase {
    /**
     * Creates a real course module context and instance, needed by build_list_context()
     * for the AI-availability check and the paging bar URL.
     *
     * @param array $settings Settings of the instance, on top of the generator's (a Campaign of one level).
     * @return array{0: \stdClass, 1: \context_module}
     */
    private function make_instance_and_context(array $settings = []): array {
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->get_plugin_generator('mod_playerpuzzle')
            ->create_instance(['course' => $course->id] + $settings);
        $cm = get_coursemodule_from_instance('playerpuzzle', $instance->id);

        return [$instance, \context_module::instance($cm->id)];
    }

    /**
     * Tests that an AI-generated question awaiting review shows the pending label, gets the
     * warning badge class, and offers a working approve link — the one case a teacher is
     * actually meant to act on from this screen.
     *
     * @return void
     */
    public function test_ai_sourced_unapproved_question_is_labelled_pending_with_approve_link(): void {
        global $PAGE;

        $this->resetAfterTest();
        [$instance, $context] = $this->make_instance_and_context();

        questions_repository::add_question(
            (int) $instance->id,
            'multichoice',
            'Generated question?',
            '',
            [
                ['text' => 'A', 'iscorrect' => true],
                ['text' => 'B', 'iscorrect' => false],
            ],
            2,
            'ai',
            false
        );

        $listcontext = question_list_service::build_list_context(
            $instance,
            (int) get_coursemodule_from_instance('playerpuzzle', $instance->id)->id,
            $PAGE->get_renderer('core'),
            $context
        );

        $row = $listcontext['questions'][0];
        $this->assertSame(get_string('pendingstatus', 'mod_playerpuzzle'), $row['statuslabel']);
        $this->assertSame('bg-warning text-dark', $row['statusbadgeclass']);
        $this->assertTrue($row['canapprove']);
        $this->assertSame(get_string('approvequestion', 'mod_playerpuzzle'), $row['approvelabel']);
        $this->assertNotSame('', $row['approveurl']);
    }

    /**
     * Tests that a bank-sourced question disabled by the sync (orphaned from its source
     * category) shows the disabled label, gets the secondary badge class, and offers a
     * "Reactivate" link (not "Approve") — the wording tells the teacher why it was off,
     * even though the underlying action (approve_question()) is the same either way.
     *
     * @return void
     */
    public function test_bank_sourced_unapproved_question_is_labelled_disabled_with_reactivate_link(): void {
        global $PAGE;

        $this->resetAfterTest();
        [$instance, $context] = $this->make_instance_and_context();

        questions_repository::add_question(
            (int) $instance->id,
            'multichoice',
            'Orphaned bank question?',
            '',
            [
                ['text' => 'A', 'iscorrect' => true],
                ['text' => 'B', 'iscorrect' => false],
            ],
            0,
            'bank',
            false,
            FORMAT_PLAIN,
            123
        );

        $listcontext = question_list_service::build_list_context(
            $instance,
            (int) get_coursemodule_from_instance('playerpuzzle', $instance->id)->id,
            $PAGE->get_renderer('core'),
            $context
        );

        $row = $listcontext['questions'][0];
        $this->assertSame(get_string('disabledstatus', 'mod_playerpuzzle'), $row['statuslabel']);
        $this->assertSame('bg-secondary pp-status-disabled', $row['statusbadgeclass']);
        $this->assertTrue($row['canapprove']);
        $this->assertSame(get_string('reactivatequestion', 'mod_playerpuzzle'), $row['approvelabel']);
        $this->assertNotSame('', $row['approveurl']);
    }

    /**
     * Tests that an approved question, regardless of source, shows the approved label and
     * the success badge class.
     *
     * @return void
     */
    public function test_approved_question_is_labelled_approved(): void {
        global $PAGE;

        $this->resetAfterTest();
        [$instance, $context] = $this->make_instance_and_context();

        questions_repository::add_question(
            (int) $instance->id,
            'multichoice',
            'Approved question?',
            '',
            [
                ['text' => 'A', 'iscorrect' => true],
                ['text' => 'B', 'iscorrect' => false],
            ],
            2
        );

        $listcontext = question_list_service::build_list_context(
            $instance,
            (int) get_coursemodule_from_instance('playerpuzzle', $instance->id)->id,
            $PAGE->get_renderer('core'),
            $context
        );

        $row = $listcontext['questions'][0];
        $this->assertSame(get_string('approvedstatus', 'mod_playerpuzzle'), $row['statuslabel']);
        $this->assertSame('bg-success', $row['statusbadgeclass']);
        $this->assertFalse($row['canapprove']);
        $this->assertSame('', $row['approveurl']);
    }

    /**
     * Tests that each row names the phase its question is meant for, and that the bulk picker offers any
     * phase and each phase of a level.
     *
     * @return void
     */
    public function test_rows_show_the_phase_and_the_bulk_picker_lists_every_phase(): void {
        global $PAGE;

        $this->resetAfterTest();
        [$instance, $context] = $this->make_instance_and_context();
        $answers = [['text' => 'A', 'iscorrect' => true], ['text' => 'B', 'iscorrect' => false]];
        questions_repository::add_question(
            (int) $instance->id,
            'multichoice',
            'Phased?',
            '',
            $answers,
            2,
            'manual',
            true,
            FORMAT_PLAIN,
            null,
            3
        );
        questions_repository::add_question((int) $instance->id, 'multichoice', 'Unphased?', '', $answers, 2);

        $listcontext = question_list_service::build_list_context(
            $instance,
            (int) get_coursemodule_from_instance('playerpuzzle', $instance->id)->id,
            $PAGE->get_renderer('core'),
            $context
        );

        $labels = [];
        foreach ($listcontext['questions'] as $row) {
            $labels[$row['questiontext']] = $row['phaselabel'];
        }
        $this->assertSame(get_string('questionphase_n', 'mod_playerpuzzle', 3), $labels['Phased?']);
        $this->assertSame(get_string('questionplacement_any', 'mod_playerpuzzle'), $labels['Unphased?']);
        $this->assertSame(range(0, 10), array_column($listcontext['bulkphaseoptions'], 'value'));
    }

    /**
     * Tests that a Campaign's listing names each question's level and phase, offers its levels to filter by and to
     * set in bulk, and warns about the questions meant for a level it does not have; and that a Single Match's has
     * none of it.
     *
     * @return void
     */
    public function test_a_campaign_lists_filters_and_sets_the_level(): void {
        global $PAGE;

        $this->resetAfterTest();
        [$instance, $context] = $this->make_instance_and_context(['maxlevels' => 3]);
        $answers = [['text' => 'A', 'iscorrect' => true], ['text' => 'B', 'iscorrect' => false]];
        $add = fn(\stdClass $instance, string $text, int $level, int $phase) => questions_repository::add_question(
            (int) $instance->id,
            'multichoice',
            $text,
            '',
            $answers,
            2,
            'manual',
            true,
            FORMAT_PLAIN,
            null,
            $phase,
            $level
        );
        $add($instance, 'Both?', 2, 3);
        $add($instance, 'Level only?', 2, 0);
        $add($instance, 'Too far?', 5, 0);
        $cmid = (int) get_coursemodule_from_instance('playerpuzzle', $instance->id)->id;

        $listcontext = question_list_service::build_list_context($instance, $cmid, $PAGE->get_renderer('core'), $context);

        $labels = array_column($listcontext['questions'], 'phaselabel', 'questiontext');
        $level = fn(int $n) => get_string('questionlevel_n', 'mod_playerpuzzle', $n);
        $this->assertSame($level(2) . ' · ' . get_string('questionphase_n', 'mod_playerpuzzle', 3), $labels['Both?']);
        $this->assertSame($level(2), $labels['Level only?']);
        $this->assertTrue($listcontext['haslevels']);
        $this->assertSame(get_string('questionplacement', 'mod_playerpuzzle'), $listcontext['phasecolumnlabel']);
        $this->assertSame(['', 'none', '1', '2', '3'], array_column($listcontext['levelfilteroptions'], 'value'));
        $this->assertSame([0, 1, 2, 3], array_column($listcontext['bulkleveloptions'], 'value'));
        $this->assertSame(get_string('questionsbeyondlevels', 'mod_playerpuzzle', 1), $listcontext['beyondlevelstext']);

        $filtered = question_list_service::build_list_context(
            $instance,
            $cmid,
            $PAGE->get_renderer('core'),
            $context,
            'id',
            'DESC',
            0,
            ['id' => $cmid, 'level' => '2'],
            '',
            null,
            null,
            2
        );
        $this->assertCount(2, $filtered['questions']);
        $this->assertTrue($filtered['filtersactive']);

        [$single, $singlecontext] = $this->make_instance_and_context(['gamemode' => 'single']);
        $add($single, 'Single?', 2, 3);
        $singlecmid = (int) get_coursemodule_from_instance('playerpuzzle', $single->id)->id;
        $singlelist = question_list_service::build_list_context(
            $single,
            $singlecmid,
            $PAGE->get_renderer('core'),
            $singlecontext,
            'id',
            'DESC',
            0,
            [],
            '',
            null,
            null,
            2
        );
        $this->assertFalse($singlelist['haslevels']);
        $this->assertSame('', $singlelist['beyondlevelstext']);
        $this->assertCount(1, $singlelist['questions'], 'the level filter does not apply');
        $this->assertSame(get_string('questionphase_n', 'mod_playerpuzzle', 3), $singlelist['questions'][0]['phaselabel']);
    }

    /**
     * Tests that the listing's links and forms carry the view along (filters and sort), that the filter selects
     * mark what is applied, and that the count says how many of the instance's questions are shown.
     *
     * @return void
     */
    public function test_the_view_travels_with_every_link_and_the_filters_mark_what_is_applied(): void {
        global $PAGE;

        $this->resetAfterTest();
        [$instance, $context] = $this->make_instance_and_context();
        $answers = [['text' => 'A', 'iscorrect' => true], ['text' => 'B', 'iscorrect' => false]];
        questions_repository::add_question(
            (int) $instance->id,
            'multichoice',
            'Third?',
            '',
            $answers,
            2,
            'manual',
            true,
            FORMAT_PLAIN,
            null,
            3
        );
        questions_repository::add_question((int) $instance->id, 'multichoice', 'Any?', '', $answers, 2);
        $cmid = (int) get_coursemodule_from_instance('playerpuzzle', $instance->id)->id;

        $listcontext = question_list_service::build_list_context(
            $instance,
            $cmid,
            $PAGE->get_renderer('core'),
            $context,
            'phase',
            'ASC',
            0,
            ['id' => $cmid, 'phase' => '3', 'sort' => 'phase', 'dir' => 'ASC'],
            '<p>import</p>',
            3,
            null
        );

        $this->assertCount(1, $listcontext['questions']);
        $this->assertTrue($listcontext['hasrows']);
        $this->assertStringContainsString('phase=3', $listcontext['questions'][0]['editurl']);
        $this->assertStringContainsString('sort=phase', $listcontext['questions'][0]['editurl']);
        $this->assertStringContainsString('phase=3', $listcontext['sort_status_url']);
        $this->assertStringContainsString('sort=status', $listcontext['sort_status_url']);
        $this->assertSame('ascending', $listcontext['sort_phase_aria']);
        $this->assertSame('none', $listcontext['sort_drawn_aria']);
        $this->assertContains(['name' => 'phase', 'value' => '3'], $listcontext['bulkhidden']);
        $this->assertTrue($listcontext['filtersactive']);
        $this->assertStringNotContainsString('phase=', $listcontext['clearfiltersurl']);
        $this->assertStringContainsString('sort=phase', $listcontext['clearfiltersurl']);
        $this->assertSame(
            get_string('showingcount', 'mod_playerpuzzle', (object) ['shown' => 1, 'total' => 2]),
            $listcontext['showingcount']
        );
        $this->assertSame('<p>import</p>', $listcontext['importhtml']);

        $isselected = static fn(array $option): bool => $option['selected'];
        $selected = array_values(array_filter($listcontext['phasefilteroptions'], $isselected));
        $this->assertSame('3', $selected[0]['value']);
        $this->assertCount(12, $listcontext['phasefilteroptions']);
        $sorted = array_values(array_filter($listcontext['sortoptions'], $isselected));
        $this->assertSame('phase', $sorted[0]['value']);
    }

    /**
     * Tests that a filter matching nothing still shows the listing, saying so and offering to clear, instead of
     * the "no questions yet" state.
     *
     * @return void
     */
    public function test_a_filter_with_no_match_is_not_the_empty_state(): void {
        global $PAGE;

        $this->resetAfterTest();
        [$instance, $context] = $this->make_instance_and_context();
        questions_repository::add_question(
            (int) $instance->id,
            'multichoice',
            'Any?',
            '',
            [['text' => 'A', 'iscorrect' => true], ['text' => 'B', 'iscorrect' => false]],
            2
        );

        $listcontext = question_list_service::build_list_context(
            $instance,
            (int) get_coursemodule_from_instance('playerpuzzle', $instance->id)->id,
            $PAGE->get_renderer('core'),
            $context,
            'id',
            'DESC',
            0,
            [],
            '',
            7,
            null
        );

        $this->assertTrue($listcontext['hasquestions']);
        $this->assertFalse($listcontext['hasrows']);
        $this->assertSame([], $listcontext['questions']);
    }

    /**
     * Tests that the listing marks the questions a Demo asks and explains the rule for the activity's mode: the
     * oldest approved ones, in a Campaign those meant for level 1, phase 1, so the teacher knows which answers any
     * student, or a course visitor, can see before playing.
     *
     * @return void
     */
    public function test_the_questions_a_demo_asks_are_marked_and_explained(): void {
        global $PAGE;

        $this->resetAfterTest();
        foreach ([constants::GAMEMODE_CAMPAIGN, constants::GAMEMODE_SINGLE] as $gamemode) {
            [$instance, $context] = $this->make_instance_and_context(['gamemode' => $gamemode]);
            $ids = [];
            foreach ([[1, 2], [0, 0], [1, 1], [0, 0], [0, 0]] as [$level, $phase]) {
                $ids[] = questions_repository::add_question(
                    (int) $instance->id,
                    'truefalse',
                    "Level $level, phase $phase?",
                    '',
                    [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
                    2,
                    'manual',
                    true,
                    FORMAT_PLAIN,
                    null,
                    $phase,
                    $level
                );
            }

            $listcontext = question_list_service::build_list_context(
                $instance,
                (int) get_coursemodule_from_instance('playerpuzzle', $instance->id)->id,
                $PAGE->get_renderer('core'),
                $context
            );

            $marked = array_column(array_filter($listcontext['questions'], fn(array $row): bool => $row['isdemo']), 'id');
            sort($marked);
            $iscampaign = $gamemode === constants::GAMEMODE_CAMPAIGN;
            $this->assertSame($iscampaign ? [$ids[1], $ids[2], $ids[3]] : [$ids[0], $ids[1], $ids[2]], $marked);
            $this->assertSame(get_string('demoquestion', 'mod_playerpuzzle'), $listcontext['demobadgelabel']);
            $this->assertSame(
                get_string($iscampaign ? 'demoquestionsnotice_campaign' : 'demoquestionsnotice_single', 'mod_playerpuzzle', 3),
                $listcontext['demonotice']
            );
        }
    }
}
