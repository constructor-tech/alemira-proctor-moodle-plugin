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

namespace availability_proctor;

/**
 * Tests for SDK session payload construction.
 *
 * @package    availability_proctor
 * @copyright  2026 Constructor Tech
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \availability_proctor\payload
 * @covers     \availability_proctor\utils::profile_picture_needs_token
 * @covers     \availability_proctor\jwt::verify
 */
final class payload_test extends \advanced_testcase {
    /**
     * Secure Browser gets a session-bound login bridge only when both controls
     * are enabled; ordinary SDK sessions keep the public quiz URL.
     */
    public function test_secure_browser_session_url_uses_seamless_auth_bridge(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $cm = (object) ['id' => 42];
        $session = (object) ['id' => 73];
        $settings = (object) ['securebrowser' => true];
        set_config('seamless_auth', 1, 'availability_proctor');

        $method = new \ReflectionMethod(payload::class, 'session_url_for_settings');
        $method->setAccessible(true);
        $url = $method->invoke(null, $cm, $session, $user, $settings);

        $this->assertStringContainsString('/availability/condition/proctor/sdk_entry.php', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('73', $query['sessionid']);

        $key = validate_user_key(
            $query['token'],
            secure_browser::KEY_SCRIPT,
            (int) $session->id
        );
        $this->assertEquals($user->id, $key->userid);

        $settings->securebrowser = false;
        $plainurl = $method->invoke(null, $cm, $session, $user, $settings);
        $this->assertStringContainsString('/mod/quiz/view.php?id=42', $plainurl);
        $this->assertStringNotContainsString('token=', $plainurl);
    }

    /**
     * A learner's override of the time limit and close date reaches the
     * duration and endDate claims, so Proctor gets the time Moodle gives them.
     */
    public function test_user_override_sets_duration_and_end_date(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $now = time();
        $quiz = $this->getDataGenerator()->create_module('quiz', [
            'course' => $course->id,
            'timelimit' => 1800,
            'timeclose' => $now + HOURSECS,
        ]);
        $DB->insert_record('quiz_overrides', (object) [
            'quiz' => $quiz->id,
            'userid' => $user->id,
            'timelimit' => 5400,
            'timeclose' => $now + 3 * HOURSECS,
        ]);

        $effective = utils::quiz_for_user((int) $quiz->id, (int) $user->id);
        $duration = payload::duration_minutes($effective);
        $this->assertSame(90, $duration);

        // PHP 7.0 requires long list syntax.
        // phpcs:disable Universal.Lists.DisallowLongListSyntax.Found
        list(, $enddate) = payload::exam_window($effective, $duration);
        // phpcs:enable Universal.Lists.DisallowLongListSyntax.Found
        $expected = (new \DateTimeImmutable('@' . ($now + 3 * HOURSECS)))
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format(\DateTimeInterface::ATOM);
        $this->assertSame($expected, $enddate);
    }

    /**
     * A public profile picture URL must use the output class available on Moodle 3.11.
     */
    public function test_profile_picture_url_uses_compatible_output_class(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $user = $this->getDataGenerator()->create_user();
        $user->picture = 1;

        $url = $this->profile_picture_url($user);

        $this->assertNotEmpty($url);
        $this->assertStringContainsString('/pluginfile.php/', $url);
        $this->assertStringContainsString('/user/icon/', $url);
    }

    /**
     * Where profile pictures need a login, the server gets the plugin's own picture
     * URL with a key bound to the session. The learner's site-wide file-access key
     * (core_files) never goes off-site.
     */
    public function test_profile_picture_url_uses_plugin_key_only_when_login_required(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $user = $this->getDataGenerator()->create_user();
        $user->picture = 1;

        $url = $this->profile_picture_url($user, 4321);
        $this->assertStringContainsString('/pluginfile.php/', $url);
        $this->assertStringNotContainsString('/tokenpluginfile.php/', $url);
        $this->assertStringNotContainsString('photo.php', $url);
        $this->assertSame(0, $DB->count_records('user_private_key', ['userid' => $user->id]));

        set_config('forcelogin', 1);
        $url = $this->profile_picture_url($user, 4321);
        $this->assertStringContainsString('/availability/condition/proctor/photo.php', $url);
        $this->assertStringNotContainsString('tokenpluginfile.php', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(photo::TYPE_SESSION, $query['type']);
        $this->assertSame('4321', $query['id']);
        $this->assertTrue($DB->record_exists('user_private_key', [
            'script' => photo::KEY_SCRIPT_SESSION,
            'userid' => $user->id,
            'instance' => 4321,
            'value' => $query['key'],
        ]));
        $this->assertFalse($DB->record_exists('user_private_key', ['script' => 'core_files', 'userid' => $user->id]));
    }

    /**
     * The Webapp payload follows the same rule as the SDK payload, with the key
     * bound to the proctoring entry.
     */
    public function test_webapp_photo_url_uses_plugin_key_only_when_login_required(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $user = $this->getDataGenerator()->create_user();
        $user->picture = 1;
        $entry = (object) ['id' => 9876, 'userid' => $user->id];
        $client = new client(new condition((object) ['type' => 'proctor', 'preliminarycheck' => true]));

        $url = $client->user_data($user, null, $entry)['preliminaryCheck']['photo_url'];
        $this->assertStringContainsString('/pluginfile.php/', $url);
        $this->assertStringNotContainsString('tokenpluginfile.php', $url);
        $this->assertStringNotContainsString('photo.php', $url);

        set_config('forceloginforprofileimage', 1);
        $url = $client->user_data($user, null, $entry)['preliminaryCheck']['photo_url'];
        $this->assertStringContainsString('/availability/condition/proctor/photo.php', $url);
        $this->assertStringNotContainsString('tokenpluginfile.php', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(photo::TYPE_ENTRY, $query['type']);
        $this->assertSame('9876', $query['id']);
        $this->assertTrue($DB->record_exists('user_private_key', [
            'script' => photo::KEY_SCRIPT_ENTRY,
            'userid' => $user->id,
            'instance' => 9876,
            'value' => $query['key'],
        ]));
        $this->assertFalse($DB->record_exists('user_private_key', ['script' => 'core_files', 'userid' => $user->id]));
    }

    /**
     * No picture key is issued when it would serve no purpose: the preliminary
     * check is off, the learner has no picture, or no entry is known.
     */
    public function test_webapp_photo_url_issues_no_key_without_need(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('forcelogin', 1);

        $user = $this->getDataGenerator()->create_user();
        $user->picture = 1;
        $entry = (object) ['id' => 555, 'userid' => $user->id];

        // Preliminary check off.
        $client = new client(new condition((object) ['type' => 'proctor', 'preliminarycheck' => false]));
        $url = $client->user_data($user, null, $entry)['preliminaryCheck']['photo_url'];
        $this->assertStringNotContainsString('photo.php', $url);

        // No entry known.
        $client = new client(new condition((object) ['type' => 'proctor', 'preliminarycheck' => true]));
        $url = $client->user_data($user)['preliminaryCheck']['photo_url'];
        $this->assertStringNotContainsString('photo.php', $url);

        // No picture of their own.
        $user->picture = 0;
        $url = $client->user_data($user, null, $entry)['preliminaryCheck']['photo_url'];
        $this->assertStringNotContainsString('photo.php', $url);

        $this->assertSame(0, $DB->count_records('user_private_key', ['userid' => $user->id]));
    }

    /**
     * The learner's token is signed with the same secret as the result webhook,
     * and the webhook refuses it only because it carries no exp claim. Pin that,
     * so adding exp to the learner payload cannot go unnoticed.
     */
    public function test_learner_token_is_not_accepted_as_a_webhook_token(): void {
        global $DB;

        $this->resetAfterTest();
        set_config('proctormodel', config::MODEL_SDK, 'availability_proctor');
        set_config('proctor_url', 'https://proctor.invalid', 'availability_proctor');
        set_config('integration_name', 'test-integration', 'availability_proctor');
        set_config('jwt_secret', 'test-secret', 'availability_proctor');
        set_config('account_id', 'test-account-id', 'availability_proctor');
        set_config('account_name', 'test-account', 'availability_proctor');

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'timelimit' => 1800]);
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [['type' => 'proctor']],
            'showc' => [true],
        ]), ['id' => $quiz->cmid]);
        rebuild_course_cache($course->id, true);

        $session = session::get_or_create((int) $quiz->id, (int) $user->id);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        $config = config::get();
        $claims = payload::build(
            utils::quiz_for_user((int) $quiz->id, (int) $user->id),
            $course,
            $user,
            config::get_quiz_settings((int) $quiz->id),
            $session,
            $config,
            $cm
        );

        $this->assertArrayNotHasKey('exp', $claims);
        $this->assertNull(jwt::verify(jwt::sign($claims, $config->jwtsecret), $config->jwtsecret));
    }

    /**
     * Calls the protected payload::profile_picture_url().
     *
     * @param \stdClass $user The student.
     * @param int $sessionid Id of the SDK session the picture key is bound to.
     * @return string|null
     */
    private function profile_picture_url(\stdClass $user, int $sessionid = 1) {
        $method = new \ReflectionMethod(payload::class, 'profile_picture_url');
        $method->setAccessible(true);

        return $method->invoke(null, $user, (object) ['id' => $sessionid]);
    }

    /**
     * Video calls reach Constructor under the SDK model as under Webapp: only in
     * Live mode, and only when the teacher turned them on.
     */
    public function test_videocall_claim_follows_live_mode(): void {
        global $DB;

        $this->resetAfterTest();
        set_config('proctormodel', config::MODEL_SDK, 'availability_proctor');
        set_config('proctor_url', 'https://proctor.invalid', 'availability_proctor');
        set_config('integration_name', 'test-integration', 'availability_proctor');
        set_config('jwt_secret', 'test-secret', 'availability_proctor');
        set_config('account_id', 'test-account-id', 'availability_proctor');
        set_config('account_name', 'test-account', 'availability_proctor');

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'timelimit' => 1800]);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        $session = session::get_or_create((int) $quiz->id, (int) $user->id);

        $claim = function (array $condition) use ($DB, $quiz, $course, $user, $session, $cm) {
            $DB->set_field('course_modules', 'availability', json_encode([
                'op' => '&',
                'c' => [array_merge(['type' => 'proctor'], $condition)],
                'showc' => [true],
            ]), ['id' => $quiz->cmid]);
            rebuild_course_cache($course->id, true);

            $claims = payload::build(
                utils::quiz_for_user((int) $quiz->id, (int) $user->id),
                $course,
                $user,
                config::get_quiz_settings((int) $quiz->id),
                $session,
                config::get(),
                $cm
            );
            return $claims['videoCall'];
        };

        $this->assertTrue($claim(['mode' => 'online', 'videocall' => true]));
        $this->assertFalse($claim(['mode' => 'online', 'videocall' => false]));
        $this->assertFalse($claim(['mode' => 'offline', 'videocall' => true]));
    }

    /**
     * Build the SDK claims for a fresh quiz carrying the given proctor condition.
     *
     * @param array $condition Condition values on top of the type.
     * @return array [claims, user, course module, quiz].
     */
    private function claims_for_condition(array $condition): array {
        global $DB;

        set_config('proctormodel', config::MODEL_SDK, 'availability_proctor');
        set_config('proctor_url', 'https://proctor.invalid', 'availability_proctor');
        set_config('integration_name', 'test-integration', 'availability_proctor');
        set_config('jwt_secret', 'test-secret', 'availability_proctor');
        set_config('account_id', 'test-account-id', 'availability_proctor');
        set_config('account_name', 'test-account', 'availability_proctor');

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'timelimit' => 1800]);
        $DB->set_field('course_modules', 'availability', json_encode([
            'op' => '&',
            'c' => [array_merge(['type' => 'proctor'], $condition)],
            'showc' => [true],
        ]), ['id' => $quiz->cmid]);
        rebuild_course_cache($course->id, true);

        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        $claims = payload::build(
            utils::quiz_for_user((int) $quiz->id, (int) $user->id),
            $course,
            $user,
            config::get_quiz_settings((int) $quiz->id),
            session::get_or_create((int) $quiz->id, (int) $user->id),
            config::get(),
            $cm
        );

        return [$claims, $user, $cm, $quiz];
    }

    /**
     * The SDK model identifies the learner and the exam as the Webapp model does
     * (client::user_data() and client::exam_data()): by username and by
     * course module id. A site that switches models keeps its identities.
     */
    public function test_user_and_exam_ids_match_the_webapp_model(): void {
        $this->resetAfterTest();

        // PHP 7.0 requires long list syntax.
        // phpcs:disable Universal.Lists.DisallowLongListSyntax.Found
        list($claims, $user, $cm, $quiz) = $this->claims_for_condition([]);

        // The old values must not pass by coincidence.
        $this->assertNotEquals($quiz->id, $cm->id);
        $this->assertNotEquals($user->id, $user->username);

        $this->assertSame($user->username, $claims['userId']);
        $this->assertSame((string) $cm->id, $claims['examId']);
    }

    /**
     * A quiz without a time limit gets the plugin maximum under the SDK model,
     * the same fallback the Webapp model uses (see common_test). NTG-558.
     */
    public function test_sdk_quiz_without_time_limit_gets_the_maximum(): void {
        $this->assertSame(condition::MAX_LIMIT, payload::duration_minutes((object) ['timelimit' => 0]));
        $this->assertSame(480, condition::MAX_LIMIT);
        $this->assertSame(45, payload::duration_minutes((object) ['timelimit' => 45 * MINSECS]));

        // The exam window covers the fallback duration plus the grace margin.
        [$start, $end] = payload::exam_window((object) ['timeopen' => 0, 'timeclose' => 0], condition::MAX_LIMIT);
        $this->assertGreaterThanOrEqual(
            (condition::MAX_LIMIT + 30) * MINSECS,
            strtotime($end) - strtotime($start)
        );
    }

    /**
     * An enabled allow-rule switches its warning off in the SDK payload as it
     * does in the Webapp one; the other warnings are sent as stored.
     */
    public function test_allow_rule_suppresses_its_visible_warning(): void {
        $this->resetAfterTest();

        $warnings = [
            'warning_voice_detected' => true,
            'warning_avert_eyes' => true,
            'warning_no_user_in_frame' => true,
            'warning_change_active_window_on_computer' => true,
        ];

        // PHP 7.0 requires long list syntax.
        // phpcs:disable Universal.Lists.DisallowLongListSyntax.Found
        list($claims) = $this->claims_for_condition([
            'rules' => ['allow_voices' => true, 'allow_wrong_gaze_direction' => false],
            'warnings' => $warnings,
        ]);

        $this->assertTrue($claims['rules']['allow_voices']);
        $this->assertFalse($claims['visibleWarnings']['warning_voice_detected']);
        $this->assertTrue($claims['visibleWarnings']['warning_avert_eyes']);
        $this->assertTrue($claims['visibleWarnings']['warning_no_user_in_frame']);
        $this->assertTrue($claims['visibleWarnings']['warning_change_active_window_on_computer']);

        list($claims) = $this->claims_for_condition([
            'rules' => array_fill_keys(array_keys(preset::RULE_WARNING_MAP), true),
            'warnings' => $warnings,
        ]);

        foreach (preset::RULE_WARNING_MAP as $warning) {
            $this->assertFalse($claims['visibleWarnings'][$warning], $warning);
        }
    }
}
