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
 * Unit tests for report_service.
 *
 * @package    mod_playerpuzzle
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpuzzle\local;

/**
 * Tests for report_service — requires database.
 *
 * @covers \mod_playerpuzzle\local\report_service
 */
final class report_service_test extends \advanced_testcase {
    /** @var \stdClass Course used by the tests. */
    private \stdClass $course;

    /** @var \stdClass Activity instance used by the tests, with ->cmid and ->id. */
    private \stdClass $instance;

    /** @var \stdClass Real course_modules record for the instance. */
    private \stdClass $cm;

    /** @var \context_module Module context for the instance. */
    private \context_module $context;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/playerpuzzle/lib.php');

        $this->course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpuzzle');
        $this->instance = $generator->create_instance([
            'course'      => $this->course->id,
            'basebosshp'  => 1000,
            'maxlevels'   => 1,
        ]);
        $this->cm = get_coursemodule_from_instance(
            'playerpuzzle',
            $this->instance->id,
            $this->course->id,
            false,
            MUST_EXIST
        );
        $this->context = \context_module::instance($this->cm->id);
    }

    /**
     * Enrols a user as a student.
     *
     * @param \stdClass $user User to enrol.
     * @return void
     */
    private function enrol_student(\stdClass $user): void {
        $this->getDataGenerator()->enrol_user($user->id, $this->course->id, 'student');
    }

    /**
     * Inserts one attempt record.
     *
     * @param \stdClass $user Attempt owner.
     * @param array $overrides Fields to override on top of the defaults.
     * @return int New attempt id.
     */
    private function make_attempt(\stdClass $user, array $overrides = []): int {
        global $DB;

        $record = array_merge([
            'playerpuzzleid'    => $this->instance->id,
            'userid'            => $user->id,
            'token'             => bin2hex(random_bytes(32)),
            'currentlevel'      => 1,
            'currentphase'      => 1,
            'difficulty'        => 'normal',
            'bosshp_remaining'  => 0,
            'questions_correct' => 0,
            'questions_total'   => 0,
            'score'             => 0,
            'status'            => 'inprogress',
            'timecreated'       => time(),
            'timefinished'      => 0,
        ], $overrides);

        return $DB->insert_record('playerpuzzle_attempts', (object) $record);
    }

    /**
     * A course with no enrolled students yields an empty report.
     *
     * @return void
     */
    public function test_get_student_rows_is_empty_without_students(): void {
        $rows = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0);

        $this->assertSame([], $rows);
    }

    /**
     * A student with zero attempts still gets a row, showing they have not engaged yet.
     *
     * @return void
     */
    public function test_get_student_rows_includes_a_student_with_no_attempts(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);

        $rows = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0);

        $this->assertCount(1, $rows);
        $this->assertSame(fullname($student), $rows[0]['fullname']);
        $this->assertFalse($rows[0]['hasgrade']);
        $this->assertSame('-', $rows[0]['grade']);
        $this->assertSame(0, $rows[0]['attemptsused']);
        $this->assertSame('-', $rows[0]['lastmatch']);
    }

    /**
     * Pages follow the name order, hold the asked number of rows, and only the page's students are scored: a student
     * on page 2 keeps the attempts that belong to them.
     *
     * @return void
     */
    public function test_get_student_rows_pages_the_students_in_name_order(): void {
        $students = [];
        foreach (['Dora', 'Alice', 'Carlos', 'Bruno', 'Eva'] as $firstname) {
            $student = $this->getDataGenerator()->create_user(['firstname' => $firstname, 'lastname' => 'Souza']);
            $this->enrol_student($student);
            $students[$firstname] = $student;
        }
        $this->make_attempt($students['Eva'], ['status' => 'lost', 'timefinished' => time(), 'questions_total' => 4]);

        $names = static fn(array $rows): array => array_column($rows, 'fullname');
        $first = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0, 0, 2);
        $second = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0, 1, 2);
        $third = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0, 2, 2);

        $this->assertSame(['Alice Souza', 'Bruno Souza'], $names($first));
        $this->assertSame(['Carlos Souza', 'Dora Souza'], $names($second));
        $this->assertSame(['Eva Souza'], $names($third));
        $this->assertSame(1, $third[0]['attemptsused']);
        $this->assertSame(0, $first[0]['attemptsused']);
    }

    /**
     * A page past the last one is empty instead of failing, and no page size means every student.
     *
     * @return void
     */
    public function test_get_student_rows_past_the_last_page_is_empty(): void {
        foreach (range(1, 3) as $unused) {
            $this->enrol_student($this->getDataGenerator()->create_user());
        }

        $this->assertSame([], report_service::get_student_rows($this->instance, $this->cm, $this->context, 0, 5, 2));
        $this->assertCount(3, report_service::get_student_rows($this->instance, $this->cm, $this->context, 0));
    }

    /**
     * A student who won the whole Campaign (all configured phases) gets the maximum
     * grade and a computed average boss-damage percentage.
     *
     * @return void
     */
    public function test_get_student_rows_computes_grade_and_damage_for_a_won_campaign(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);

        $this->make_attempt($student, [
            'currentlevel'      => 1,
            'currentphase'      => 10,
            'status'            => 'won',
            'bosshp_remaining'  => 0,
            'questions_correct' => 4,
            'questions_total'   => 5,
            'timefinished'      => 1788000000,
        ]);

        $rows = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0);

        $this->assertCount(1, $rows);
        $this->assertTrue($rows[0]['hasgrade']);
        $this->assertSame(format_float(100.0, 2), $rows[0]['grade']);
        $this->assertSame(1, $rows[0]['attemptsused']);
        $this->assertTrue($rows[0]['hasattempts']);
        // Boss HP fully depleted (bosshp_remaining = 0) means 100% damage dealt.
        $this->assertSame(format_float(100.0, 1), $rows[0]['avgdamagepercent']);
        $this->assertSame(format_float(4.0, 1), $rows[0]['avgcorrect']);
        $this->assertSame(format_float(5.0, 1), $rows[0]['avgtotal']);
        // The short format of the language: the long one of some packs puts an AM/PM marker after a 24-hour time.
        $this->assertSame(
            userdate(1788000000, get_string('strftimedatetimeshort', 'langconfig')),
            $rows[0]['lastmatch']
        );
    }

    /**
     * Regression test: the grade shown in the report is the gradebook's. A Campaign is scored against the
     * level count its attempts were played with, so changing the activity's level count afterwards must
     * leave the grade of a Campaign already played alone, in the report as in the gradebook.
     *
     * @return void
     */
    public function test_get_student_rows_scores_a_campaign_against_its_frozen_level_count(): void {
        global $DB;

        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        // Nine of the twenty phases of a two-level Campaign won, then the teacher shortens the activity.
        $this->make_attempt($student, [
            'currentlevel'    => 1,
            'currentphase'    => 10,
            'status'          => 'lost',
            'frozenmaxlevels' => 2,
            'timefinished'    => time(),
        ]);
        $DB->set_field('playerpuzzle', 'maxlevels', 1, ['id' => $this->instance->id]);
        $instance = $DB->get_record('playerpuzzle', ['id' => $this->instance->id], '*', MUST_EXIST);

        $rows = report_service::get_student_rows($instance, $this->cm, $this->context, 0);

        playerpuzzle_update_grades($instance, (int) $student->id);
        $gradebook = grade_get_grades($this->course->id, 'mod', 'playerpuzzle', $instance->id, $student->id);
        $gradebookgrade = (float) $gradebook->items[0]->grades[$student->id]->grade;
        $this->assertEqualsWithDelta(45.0, $gradebookgrade, 0.001);
        $this->assertSame(format_float($gradebookgrade, 2), $rows[0]['grade']);
    }

    /**
     * Regression test: the average damage is worked out against the boss HP the phase was
     * fought at, not the activity's current base HP, so a later teacher edit does not
     * rewrite the damage of matches already played.
     *
     * @return void
     */
    public function test_get_student_rows_uses_the_frozen_boss_hp_for_damage(): void {
        global $DB;

        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        // Level 1 phase 1 scales by 1, so 1000 of base HP with 800 left means 20% damage.
        $this->make_attempt($student, [
            'status'           => 'lost',
            'bosshp_remaining' => 800,
            'frozenbasebosshp' => 1000,
            'timefinished'     => time(),
        ]);
        $DB->set_field('playerpuzzle', 'basebosshp', 500, ['id' => $this->instance->id]);
        $instance = $DB->get_record('playerpuzzle', ['id' => $this->instance->id], '*', MUST_EXIST);

        $rows = report_service::get_student_rows($instance, $this->cm, $this->context, 0);

        $this->assertSame(format_float(20.0, 1), $rows[0]['avgdamagepercent']);
    }

    /**
     * An attempt still 'inprogress' is not counted towards attemptsused or the damage/
     * question averages — only finished attempts represent something the student
     * actually completed.
     *
     * @return void
     */
    public function test_get_student_rows_ignores_inprogress_attempts(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $this->make_attempt($student, ['status' => 'inprogress']);

        $rows = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(0, $rows[0]['attemptsused']);
        $this->assertFalse($rows[0]['hasattempts']);
        $this->assertSame('-', $rows[0]['avgdamagepercent']);
    }

    /**
     * A finished Demo attempt never appears in the teacher report — it is a
     * disposable practice fight, not a real submission.
     *
     * @return void
     */
    public function test_get_student_rows_excludes_demo_attempts(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $this->make_attempt($student, [
            'status'       => 'won',
            'timefinished' => time(),
            'isdemo'       => 1,
        ]);

        $rows = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(0, $rows[0]['attemptsused']);
        $this->assertFalse($rows[0]['hasgrade']);
        $this->assertSame('-', $rows[0]['lastmatch']);
    }

    /**
     * A teacher (holder of the viewreport capability) is never listed as a student in
     * their own report, even if they happen to have attempts of their own.
     *
     * @return void
     */
    public function test_get_student_rows_excludes_report_viewers(): void {
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $this->course->id, 'editingteacher');
        $this->make_attempt($teacher, ['status' => 'won', 'timefinished' => time()]);

        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);

        $rows = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0);

        $this->assertCount(1, $rows);
        $this->assertSame(fullname($student), $rows[0]['fullname']);
    }

    /**
     * With SEPARATEGROUPS, the report only includes members of the current viewer's
     * own group, never students from a different group.
     *
     * @return void
     */
    public function test_get_student_rows_separategroups_filters_by_group_membership(): void {
        global $DB;

        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->cm->id]);
        $this->cm = get_coursemodule_from_instance(
            'playerpuzzle',
            $this->instance->id,
            $this->course->id,
            false,
            MUST_EXIST
        );

        $groupa = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);

        // The viewer is a plain enrolled student, deliberately not a teacher/manager —
        // those archetypes hold moodle/site:accessallgroups by default in this
        // environment's role config, which would bypass the SEPARATEGROUPS filter this
        // test exists to exercise. resolve_group_filter() itself does not care who is
        // asking beyond that capability; report.php is what actually gates the page on
        // mod/playerpuzzle:viewreport.
        $viewer = $this->getDataGenerator()->create_user(['firstname' => 'Viewer', 'lastname' => 'Student']);
        $samegroup = $this->getDataGenerator()->create_user(['firstname' => 'Same', 'lastname' => 'Group']);
        $othergroup = $this->getDataGenerator()->create_user(['firstname' => 'Other', 'lastname' => 'Group']);

        $this->enrol_student($viewer);
        $this->enrol_student($samegroup);
        $this->enrol_student($othergroup);

        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $viewer->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $samegroup->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupb->id, 'userid' => $othergroup->id]);

        $rows = report_service::get_student_rows($this->instance, $this->cm, $this->context, (int) $viewer->id);

        $seennames = array_column($rows, 'fullname');
        $this->assertCount(2, $rows);
        $this->assertContains(fullname($viewer), $seennames);
        $this->assertContains(fullname($samegroup), $seennames);
        $this->assertNotContains(fullname($othergroup), $seennames);
    }

    /**
     * No logged questions yields an empty list.
     *
     * @return void
     */
    public function test_get_most_missed_questions_is_empty_without_questions(): void {
        $rows = report_service::get_most_missed_questions($this->instance, $this->cm, $this->context, 0);

        $this->assertSame([], $rows);
    }

    /**
     * Questions are ordered by error rate, most missed first.
     *
     * @return void
     */
    public function test_get_most_missed_questions_orders_by_error_rate_desc(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $attemptid = $this->make_attempt($student);

        // Question 1: 1 of 2 wrong (50%).
        $this->log_question($attemptid, 1, 'Easy question', 1);
        $this->log_question($attemptid, 1, 'Easy question', 0);
        // Question 2: 2 of 2 wrong (100%).
        $this->log_question($attemptid, 2, 'Hard question', 0);
        $this->log_question($attemptid, 2, 'Hard question', 0);

        $rows = report_service::get_most_missed_questions($this->instance, $this->cm, $this->context, 0);

        $this->assertCount(2, $rows);
        $this->assertSame('Hard question', $rows[0]['questiontext']);
        $this->assertEqualsWithDelta(100.0, $rows[0]['errorrate'], 0.01);
        $this->assertSame('Easy question', $rows[1]['questiontext']);
        $this->assertEqualsWithDelta(50.0, $rows[1]['errorrate'], 0.01);
    }

    /**
     * Regression test: the logged question text is already formatted HTML, and the template
     * escapes it once more, so entities used to show up as literal text ("2 &lt; 3",
     * "O&nbsp;valor").
     *
     * @return void
     */
    public function test_get_most_missed_questions_returns_plain_text_for_the_template(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $attemptid = $this->make_attempt($student);
        $this->log_question($attemptid, 1, '<p>How much is 2 &lt; 3 &amp; the&nbsp;rest?</p>', 0);

        $rows = report_service::get_most_missed_questions($this->instance, $this->cm, $this->context, 0);

        $this->assertSame("How much is 2 < 3 & the\u{00A0}rest?", $rows[0]['questiontext']);
    }

    /**
     * With SEPARATEGROUPS, a viewer restricted to one group must never see error
     * statistics aggregated over a question only the other group answered.
     *
     * @return void
     */
    public function test_get_most_missed_questions_separategroups_filters_by_group_membership(): void {
        global $DB;

        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->cm->id]);
        $this->cm = get_coursemodule_from_instance(
            'playerpuzzle',
            $this->instance->id,
            $this->course->id,
            false,
            MUST_EXIST
        );

        $groupa = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);

        $viewer = $this->getDataGenerator()->create_user();
        $samegroup = $this->getDataGenerator()->create_user();
        $othergroup = $this->getDataGenerator()->create_user();

        $this->enrol_student($viewer);
        $this->enrol_student($samegroup);
        $this->enrol_student($othergroup);

        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $viewer->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $samegroup->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupb->id, 'userid' => $othergroup->id]);

        // Group A only ever answers "Easy question", and gets it wrong once; group B only ever
        // answers "Hard question", and always wrong. A viewer scoped to group A must not see
        // "Hard question" at all, since none of their own students ever answered it.
        $attemptidsamegroup = $this->make_attempt($samegroup);
        $this->log_question($attemptidsamegroup, 1, 'Easy question', 0);

        $attemptidothergroup = $this->make_attempt($othergroup);
        $this->log_question($attemptidothergroup, 2, 'Hard question', 0);

        $rows = report_service::get_most_missed_questions(
            $this->instance,
            $this->cm,
            $this->context,
            (int) $viewer->id
        );

        $seentexts = array_column($rows, 'questiontext');
        $this->assertContains('Easy question', $seentexts);
        $this->assertNotContains('Hard question', $seentexts);
    }

    /**
     * Inserts a question-log row for the given attempt.
     *
     * @param int $attemptid Attempt id.
     * @param int $questionid Source question id.
     * @param string $questiontext Snapshot question text.
     * @param int $iscorrect Whether the answer was correct.
     * @return void
     */
    private function log_question(int $attemptid, int $questionid, string $questiontext, int $iscorrect): void {
        global $DB;

        $DB->insert_record('playerpuzzle_attempt_questions', (object) [
            'attemptid'     => $attemptid,
            'questionid'    => $questionid,
            'attemptlevel'  => 1,
            'attemptphase'  => 1,
            'questiontext'  => $questiontext,
            'chosenanswer'  => 'x',
            'correctanswer' => 'y',
            'iscorrect'     => $iscorrect,
            'timecreated'   => time(),
        ]);
    }

    /**
     * Creates a student whose Campaign grade is a given share of the maximum grade: a lost attempt that cleared
     * that many of the Campaign's ten phases (maxlevels is 1).
     *
     * @param int $phasescleared Phases won, 0 to 10 (10 is a won Campaign).
     * @param array $overrides Fields to override on the attempt.
     * @return \stdClass The enrolled student.
     */
    private function make_student_with_progress(int $phasescleared, array $overrides = []): \stdClass {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $this->make_attempt($student, array_merge($phasescleared >= 10
            ? ['status' => 'won', 'currentphase' => 10, 'timefinished' => time()]
            : ['status' => 'lost', 'currentphase' => $phasescleared + 1, 'timefinished' => time()], $overrides));

        return $student;
    }

    /**
     * Students land in the correct fixed bucket at both boundaries, by their grade as a share of the maximum.
     *
     * @return void
     */
    public function test_get_score_distribution_buckets_students_by_grade_at_the_boundaries(): void {
        foreach (range(0, 10) as $cleared) {
            $this->make_student_with_progress($cleared);
        }

        $distribution = report_service::get_score_distribution($this->instance, $this->cm, $this->context, 0);

        $this->assertSame([3, 2, 2, 2, 2], array_column($distribution, 'count')); // 0-20, 30-40, 50-60, 70-80, 90-100.
    }

    /**
     * The chart follows the grade, not the damage dealt in the last fight: a lost attempt that took the opponent
     * to full damage but cleared no phase is a zero grade.
     *
     * @return void
     */
    public function test_get_score_distribution_ignores_the_damage_score_of_an_attempt(): void {
        $this->make_student_with_progress(0, ['score' => 100, 'bosshp_remaining' => 0]);

        $distribution = report_service::get_score_distribution($this->instance, $this->cm, $this->context, 0);

        $this->assertSame([1, 0, 0, 0, 0], array_column($distribution, 'count'));
    }

    /**
     * A grade is a share of the activity's own maximum grade, whatever that is: 5 out of 10 is the middle bucket.
     *
     * @return void
     */
    public function test_get_score_distribution_scales_by_the_maximum_grade(): void {
        global $DB;
        $DB->set_field('playerpuzzle', 'grade', 10, ['id' => $this->instance->id]);
        $this->instance->grade = 10;
        $this->make_student_with_progress(5);

        $distribution = report_service::get_score_distribution($this->instance, $this->cm, $this->context, 0);

        $this->assertSame([0, 0, 1, 0, 0], array_column($distribution, 'count'));
    }

    /**
     * An activity with no grade (grade type None) reports no grade distribution and no grade per student, instead of
     * putting every student in the lowest bucket with a grade of zero.
     *
     * @return void
     */
    public function test_an_activity_with_no_grade_reports_no_grade(): void {
        global $DB;
        $DB->set_field('playerpuzzle', 'grade', 0, ['id' => $this->instance->id]);
        $this->instance->grade = 0;
        $this->make_student_with_progress(10);

        $this->assertFalse(report_service::has_grade($this->instance));
        $this->assertSame([], report_service::get_score_distribution($this->instance, $this->cm, $this->context, 0));
        $rows = report_service::get_student_rows($this->instance, $this->cm, $this->context, 0, 0, 10);
        $this->assertCount(1, $rows);
        $this->assertFalse($rows[0]['hasgrade']);
        $this->assertSame('-', $rows[0]['grade']);
    }

    /**
     * A student counts once, by their final grade, however many attempts they made.
     *
     * @return void
     */
    public function test_get_score_distribution_counts_each_student_once(): void {
        $student = $this->make_student_with_progress(3, ['timecreated' => 1000]);
        $this->make_attempt($student, [
            'status' => 'lost', 'currentphase' => 9, 'timefinished' => time(), 'timecreated' => 2000,
        ]);

        $distribution = report_service::get_score_distribution($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(1, array_sum(array_column($distribution, 'count')));
        $this->assertSame(1, $distribution[3]['count']); // 80% of the Campaign.
    }

    /**
     * A student with no grade yet is left out: in Single Match, a match still in progress has no outcome.
     *
     * @return void
     */
    public function test_get_score_distribution_leaves_out_students_without_a_grade(): void {
        global $DB;
        $DB->set_field('playerpuzzle', 'gamemode', 'single', ['id' => $this->instance->id]);
        $this->instance->gamemode = 'single';
        $inprogress = $this->getDataGenerator()->create_user();
        $this->enrol_student($inprogress);
        $this->make_attempt($inprogress, ['status' => 'inprogress']);
        $this->enrol_student($this->getDataGenerator()->create_user());

        $distribution = report_service::get_score_distribution($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(0, array_sum(array_column($distribution, 'count')));
    }

    /**
     * A finished Demo attempt never counts: it fought a fixed, disposable HP, not a real result.
     *
     * @return void
     */
    public function test_get_score_distribution_ignores_demo_attempts(): void {
        $this->make_student_with_progress(10, ['isdemo' => 1]);

        $distribution = report_service::get_score_distribution($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(0, array_sum(array_column($distribution, 'count')));
    }

    /**
     * The error rate is also given as text in the user's number format, so a decimal comma is not shown as a dot.
     *
     * @return void
     */
    public function test_get_most_missed_questions_formats_the_rate_in_the_users_number_format(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $attemptid = $this->make_attempt($student, ['status' => 'lost', 'timefinished' => time()]);
        // One wrong answer out of three: 33,3% of the answers are wrong.
        $this->log_question($attemptid, 7, 'Q', 0);
        $this->log_question($attemptid, 7, 'Q', 1);
        $this->log_question($attemptid, 7, 'Q', 1);

        $rows = report_service::get_most_missed_questions($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(format_float(33.3, 1), $rows[0]['errorratetext']);
    }

    /**
     * Campaign mode: completion rate is the percentage of students who reached a
     * genuine 'won' status at least once.
     *
     * @return void
     */
    public function test_get_completion_rate_campaign_counts_won_attempts(): void {
        $winner = $this->getDataGenerator()->create_user();
        $loser = $this->getDataGenerator()->create_user();
        $this->enrol_student($winner);
        $this->enrol_student($loser);

        $this->make_attempt($winner, ['status' => 'won', 'timefinished' => time()]);
        $this->make_attempt($loser, ['status' => 'lost', 'timefinished' => time()]);

        $completion = report_service::get_completion_rate($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(1, $completion['completed']);
        $this->assertSame(2, $completion['total']);
        $this->assertEqualsWithDelta(50.0, $completion['percent'], 0.01);
    }

    /**
     * Single Match mode: completion rate is the percentage of students who have
     * finished at least one match, win or lose.
     *
     * @return void
     */
    public function test_get_completion_rate_single_match_counts_any_finished_attempt(): void {
        global $DB;
        $DB->set_field('playerpuzzle', 'gamemode', constants::GAMEMODE_SINGLE, ['id' => $this->instance->id]);
        $this->instance->gamemode = constants::GAMEMODE_SINGLE;

        $played = $this->getDataGenerator()->create_user();
        $neverplayed = $this->getDataGenerator()->create_user();
        $this->enrol_student($played);
        $this->enrol_student($neverplayed);

        $this->make_attempt($played, ['status' => 'lost', 'timefinished' => time()]);

        $completion = report_service::get_completion_rate($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(1, $completion['completed']);
        $this->assertSame(2, $completion['total']);
        $this->assertEqualsWithDelta(50.0, $completion['percent'], 0.01);
    }

    /**
     * A student who has only ever won a Demo match is never counted as
     * having completed the activity — a Demo win is not a real completion.
     *
     * @return void
     */
    public function test_get_completion_rate_ignores_demo_attempts(): void {
        $demoonly = $this->getDataGenerator()->create_user();
        $this->enrol_student($demoonly);
        $this->make_attempt($demoonly, ['status' => 'won', 'timefinished' => time(), 'isdemo' => 1]);

        $completion = report_service::get_completion_rate($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(0, $completion['completed']);
        $this->assertSame(1, $completion['total']);
    }

    /**
     * No students at all yields a zero-over-zero result, not a division-by-zero error.
     *
     * @return void
     */
    public function test_get_completion_rate_is_zero_without_students(): void {
        $completion = report_service::get_completion_rate($this->instance, $this->cm, $this->context, 0);

        $this->assertSame(0, $completion['completed']);
        $this->assertSame(0, $completion['total']);
        $this->assertSame(0.0, $completion['percent']);
    }

    /**
     * Tests that the activity name given to the report template is plain text, so the template's own
     * escaping is the only one: "Questions & Answers" must not come out as "&amp;amp;".
     *
     * @return void
     */
    public function test_the_activity_name_for_the_template_is_not_escaped_twice(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpuzzle');
        $instance = $generator->create_instance(['course' => $course->id, 'name' => 'Questions & Answers > 3']);
        $context = \context_module::instance($instance->cmid);

        foreach ([1, 0] as $striptags) {
            set_config('formatstringstriptags', $striptags);
            \core\di::reset_container();

            $name = report_service::activity_name($instance, $context);
            $html = $OUTPUT->render_from_template('mod_playerpuzzle/report', ['activityname' => $name]);

            $this->assertSame('Questions & Answers > 3', $name, "striptags={$striptags}");
            $this->assertStringContainsString('Questions &amp; Answers &gt; 3', $html, "striptags={$striptags}");
            $this->assertStringNotContainsString('&amp;amp;', $html, "striptags={$striptags}");
        }
    }

    /**
     * A question nobody got wrong is not a missed question, so it is not listed; with only such questions the list is
     * empty.
     *
     * @return void
     */
    public function test_get_most_missed_questions_leaves_out_the_ones_nobody_got_wrong(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $attemptid = $this->make_attempt($student);

        $this->log_question($attemptid, 1, 'Always right', 1);
        $this->log_question($attemptid, 1, 'Always right', 1);
        $rows = report_service::get_most_missed_questions($this->instance, $this->cm, $this->context, 0);
        $this->assertSame([], $rows);

        $this->log_question($attemptid, 2, 'Once wrong', 1);
        $this->log_question($attemptid, 2, 'Once wrong', 0);
        $rows = report_service::get_most_missed_questions($this->instance, $this->cm, $this->context, 0);
        $this->assertCount(1, $rows);
        $this->assertSame('Once wrong', $rows[0]['questiontext']);
    }

    /**
     * One attempt of a student, as summarise_fights() reads it.
     *
     * @param string $difficulty The difficulty it was played on.
     * @param string $status Its status.
     * @param int $level The level it sits on.
     * @param int $phase The phase it sits on.
     * @param int $campaign The Campaign it belongs to.
     * @return \stdClass
     */
    private function fight_attempt(
        string $difficulty,
        string $status,
        int $level,
        int $phase,
        int $campaign = 1
    ): \stdClass {
        return (object) [
            'difficulty' => $difficulty,
            'status' => $status,
            'currentlevel' => $level,
            'currentphase' => $phase,
            'campaign' => $campaign,
        ];
    }

    /**
     * An attempt that lost on phase 3 won phases 1 and 2 and lost 3; the next one starts where that left off, so it
     * fights phase 3 again (no longer a first try) and goes on. Each fight counts for the difficulty of its attempt.
     *
     * @return void
     */
    public function test_summarise_fights_counts_each_phase_on_the_difficulty_it_was_played(): void {
        $summary = report_service::summarise_fights([
            11 => [
                $this->fight_attempt('normal', 'lost', 1, 3),
                $this->fight_attempt('hard', 'lost', 1, 5),
            ],
        ]);

        $this->assertSame(
            [
                ['name' => 'Normal', 'students' => 1, 'fights' => 3, 'firsttry' => '67% (2/3)', 'tries' => format_float(1.5, 1)],
                ['name' => 'Hard', 'students' => 1, 'fights' => 3, 'firsttry' => '50% (1/2)', 'tries' => format_float(1.5, 1)],
            ],
            $summary['difficulties']
        );
        $this->assertSame([['name' => 'Normal'], ['name' => 'Hard']], $summary['phasecolumns']);
        $cells = array_column($summary['phases'], 'cells', 'phase');
        $this->assertSame('100% (1/1)', $cells[1][0]['text']);
        $this->assertSame('0% (0/1)', $cells[3][0]['text']);
        $this->assertSame('–', $cells[3][1]['text']);
        $this->assertSame('100% (1/1)', $cells[4][1]['text']);
        $this->assertSame('0% (0/1)', $cells[5][1]['text']);
    }

    /**
     * The phase an attempt is still sitting on, or one the student left, has no result yet: only the phases before
     * it count, and the next attempt starts on it.
     *
     * @return void
     */
    public function test_summarise_fights_leaves_out_a_phase_that_is_not_decided(): void {
        $summary = report_service::summarise_fights([
            11 => [$this->fight_attempt('easy', 'inprogress', 1, 4)],
            12 => [
                $this->fight_attempt('easy', 'abandoned', 1, 2),
                $this->fight_attempt('easy', 'won', 1, 3),
            ],
        ]);

        // The first student won phases 1-3; the second won phase 1, left phase 2, then won phases 2 and 3.
        $this->assertSame(2, $summary['difficulties'][0]['students']);
        $this->assertSame(6, $summary['difficulties'][0]['fights']);
        $this->assertSame('100% (6/6)', $summary['difficulties'][0]['firsttry']);
        $this->assertSame(format_float(1.0, 1), $summary['difficulties'][0]['tries']);
    }

    /**
     * A phase of a later level counts under the same phase of the level, and a lost phase is only a "first try" once
     * per Campaign: a new Campaign starts over.
     *
     * @return void
     */
    public function test_summarise_fights_merges_levels_and_restarts_in_a_new_campaign(): void {
        $summary = report_service::summarise_fights([
            11 => [
                $this->fight_attempt('normal', 'lost', 2, 1),
                $this->fight_attempt('normal', 'lost', 2, 1),
                $this->fight_attempt('normal', 'lost', 1, 1, 2),
            ],
        ]);

        // Campaign 1: ten phases won, then phase 11 lost twice. Campaign 2: phase 1 lost on the first try.
        $this->assertSame(13, $summary['difficulties'][0]['fights']);
        $this->assertSame(format_float(1.3, 1), $summary['difficulties'][0]['tries']);
        $cells = array_column($summary['phases'], 'cells', 'phase');
        // Phase 1 of the level: won once (level 1) and lost once (level 2, first try), plus the Campaign 2 loss.
        $this->assertSame('33% (1/3)', $cells[1][0]['text']);
    }

    /**
     * A Single Match activity has no phases and no Campaign hero, so it has no phase or hero tables: only its matches,
     * by difficulty.
     *
     * @return void
     */
    public function test_get_difficulty_breakdown_of_a_single_match_activity_has_only_its_matches(): void {
        global $DB;
        $DB->set_field('playerpuzzle', 'gamemode', constants::GAMEMODE_SINGLE, ['id' => $this->instance->id]);
        $this->instance->gamemode = constants::GAMEMODE_SINGLE;
        $student = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $this->make_attempt($student, ['status' => 'lost', 'timefinished' => time()]);

        $breakdown = report_service::get_difficulty_breakdown($this->instance, $this->cm, $this->context, 0);

        $this->assertSame([], $breakdown['difficulties']);
        $this->assertSame([], $breakdown['phases']);
        $this->assertSame([], $breakdown['heroes']);
        $this->assertSame(
            [['name' => 'Normal', 'students' => 1, 'matches' => 1, 'won' => '0% (0/1)']],
            $breakdown['matches']
        );
    }

    /**
     * Each match that was won or lost counts once on the difficulty it was played on, a match still going or left by
     * the student counts for nothing, and a difficulty nobody played has no row.
     *
     * @return void
     */
    public function test_summarise_matches_counts_decided_matches_by_difficulty(): void {
        $match = fn(string $difficulty, string $status): \stdClass => (object) [
            'difficulty' => $difficulty,
            'status' => $status,
        ];

        $rows = report_service::summarise_matches([
            11 => [$match('hard', 'lost'), $match('hard', 'won'), $match('easy', 'won'), $match('hard', 'abandoned')],
            12 => [$match('hard', 'won'), $match('hard', 'inprogress'), $match('easy', 'timeout')],
        ]);

        $this->assertSame(
            [
                ['name' => 'Easy', 'students' => 1, 'matches' => 1, 'won' => '100% (1/1)'],
                ['name' => 'Hard', 'students' => 2, 'matches' => 3, 'won' => '67% (2/3)'],
            ],
            $rows
        );
    }

    /**
     * Only the real attempts of the students count: a Demo, a teacher and someone outside the course are left out.
     *
     * @return void
     */
    public function test_get_difficulty_breakdown_counts_only_real_attempts_of_students(): void {
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $outsider = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        $this->getDataGenerator()->enrol_user($teacher->id, $this->course->id, 'editingteacher');

        $this->make_attempt($student, ['status' => 'lost', 'currentphase' => 2, 'difficulty' => 'hard']);
        $this->make_attempt($student, ['status' => 'won', 'currentphase' => 9, 'isdemo' => 1]);
        $this->make_attempt($teacher, ['status' => 'won', 'currentphase' => 9]);
        $this->make_attempt($outsider, ['status' => 'won', 'currentphase' => 9]);

        $breakdown = report_service::get_difficulty_breakdown($this->instance, $this->cm, $this->context, 0);

        $this->assertCount(1, $breakdown['difficulties']);
        $this->assertSame('Hard', $breakdown['difficulties'][0]['name']);
        $this->assertSame(2, $breakdown['difficulties'][0]['fights']);
        $this->assertSame('50% (1/2)', $breakdown['difficulties'][0]['firsttry']);
    }

    /**
     * Each hero shows the Campaigns that started with it, the students who chose it and how its first tries went
     * on every difficulty, the most chosen first and ties in the order of the catalog; a hero nobody chose is left
     * out, and one chosen for a Campaign with no fight yet has no share to show.
     *
     * @return void
     */
    public function test_summarise_fights_counts_the_campaigns_and_first_tries_of_each_hero(): void {
        $summary = report_service::summarise_fights(
            [
                11 => [
                    $this->fight_attempt('normal', 'lost', 1, 3),
                    $this->fight_attempt('normal', 'lost', 1, 1, 2),
                ],
                12 => [$this->fight_attempt('easy', 'won', 1, 2)],
            ],
            [
                11 => [1 => 'warriorf', 2 => 'magef'],
                12 => [1 => 'warriorf'],
                13 => [1 => 'archerf'],
                14 => [1 => 'notahero'],
            ]
        );

        $this->assertSame(
            [
                [
                    'name' => 'Female warrior',
                    'specialty' => 'Attack',
                    'campaigns' => 2,
                    'students' => 2,
                    'firsttry' => '80% (4/5)',
                ],
                [
                    'name' => 'Female mage',
                    'specialty' => 'Health (HP)',
                    'campaigns' => 1,
                    'students' => 1,
                    'firsttry' => '0% (0/1)',
                ],
                ['name' => 'Female archer', 'specialty' => 'Armor', 'campaigns' => 1, 'students' => 1, 'firsttry' => '–'],
            ],
            $summary['heroes']
        );
    }

    /**
     * The heroes come from the Campaign rows of the students the viewer may see: a Demo or a Single Match keeps no
     * row, and a hero chosen by someone outside the course is not counted.
     *
     * @return void
     */
    public function test_get_difficulty_breakdown_reads_the_heroes_of_the_students(): void {
        $student = $this->getDataGenerator()->create_user();
        $outsider = $this->getDataGenerator()->create_user();
        $this->enrol_student($student);
        user_hero::choose((int) $this->instance->id, (int) $student->id, 1, 'archerm');
        user_hero::choose((int) $this->instance->id, (int) $outsider->id, 1, 'warriorm');
        $this->make_attempt($student, ['status' => 'lost', 'currentphase' => 2]);

        $breakdown = report_service::get_difficulty_breakdown($this->instance, $this->cm, $this->context, 0);

        $this->assertCount(1, $breakdown['heroes']);
        $this->assertSame('Male archer', $breakdown['heroes'][0]['name']);
        $this->assertSame('50% (1/2)', $breakdown['heroes'][0]['firsttry']);
    }

    /**
     * Fills the report with a varied class: students with and without progress, a won Campaign, a Demo attempt and
     * logged questions, for the build() tests.
     *
     * @return void
     */
    private function make_varied_class(): void {
        foreach ([0, 4, 10] as $cleared) {
            $student = $this->make_student_with_progress($cleared);
        }
        $attemptid = $this->make_attempt($student, ['status' => 'lost', 'timefinished' => time()]);
        $this->log_question($attemptid, 11, 'Missed question', 0);
        $this->log_question($attemptid, 12, 'Answered question', 1);
        $this->make_attempt($student, ['isdemo' => 1, 'status' => 'won', 'timefinished' => time()]);
        $this->enrol_student($this->getDataGenerator()->create_user());
    }

    /**
     * build() gives every section exactly what its own method gives on its own, while reading the students and their
     * attempts once instead of once per section.
     *
     * @return void
     */
    public function test_build_matches_each_section_and_reads_less(): void {
        global $DB;

        $this->make_varied_class();

        $reads = $DB->perf_get_reads();
        $report = report_service::build($this->instance, $this->cm, $this->context, 0, 0);
        $buildreads = $DB->perf_get_reads() - $reads;

        $reads = $DB->perf_get_reads();
        $separate = [
            'studentrows' => report_service::get_student_rows(
                $this->instance,
                $this->cm,
                $this->context,
                0,
                0,
                report_service::PER_PAGE
            ),
            'missedquestions' => report_service::get_most_missed_questions($this->instance, $this->cm, $this->context, 0),
            'distribution' => report_service::get_score_distribution($this->instance, $this->cm, $this->context, 0),
            'completion' => report_service::get_completion_rate($this->instance, $this->cm, $this->context, 0),
            'difficulty' => report_service::get_difficulty_breakdown($this->instance, $this->cm, $this->context, 0),
        ];
        $separatereads = $DB->perf_get_reads() - $reads;

        foreach ($separate as $section => $expected) {
            $this->assertSame($expected, $report[$section], $section);
        }
        $this->assertSame(4, $report['totalstudents']);
        $this->assertSame(['completed' => 1, 'total' => 4, 'percent' => 25.0], $report['completion']);
        $this->assertLessThan($separatereads, $buildreads);
    }

    /**
     * build() brings a page past the last one back to the last page, and reports an empty class as one empty page.
     *
     * @return void
     */
    public function test_build_clamps_the_page(): void {
        $empty = report_service::build($this->instance, $this->cm, $this->context, 0, 3);
        $this->assertSame(0, $empty['page']);
        $this->assertSame(0, $empty['totalstudents']);
        $this->assertSame([], $empty['studentrows']);

        $this->make_varied_class();
        $report = report_service::build($this->instance, $this->cm, $this->context, 0, 5);

        $this->assertSame(0, $report['page']);
        $this->assertCount(4, $report['studentrows']);
    }
}
