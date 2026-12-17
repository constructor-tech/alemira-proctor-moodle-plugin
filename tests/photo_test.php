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
 * Tests for the profile picture key that replaces the learner's site-wide
 * file-access key in what is sent to the proctoring service.
 *
 * @package    availability_proctor
 * @category   test
 * @copyright  2026 Constructor Tech
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \availability_proctor\photo
 * @covers     \availability_proctor\common
 */
final class photo_test extends \advanced_testcase {
    /**
     * Give a user a stored profile picture, the way core stores one.
     *
     * @param \stdClass $user
     * @param string $filename f1.png or f1.jpg
     * @return \stored_file
     */
    private function give_picture(\stdClass $user, string $filename = 'f1.png'): \stored_file {
        global $DB;

        $file = get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($user->id)->id,
            'component' => 'user',
            'filearea' => 'icon',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], 'picture of user ' . $user->id);
        $DB->set_field('user', 'picture', $file->get_id(), ['id' => $user->id]);
        $user->picture = $file->get_id();

        return $file;
    }

    /**
     * Create a Webapp proctoring entry for a user.
     *
     * @param int $userid
     * @return int entry id
     */
    private function make_entry(int $userid): int {
        global $DB;

        return (int) $DB->insert_record('availability_proctor_entries', (object) [
            'courseid' => 1,
            'cmid' => 1,
            'userid' => $userid,
            'accesscode' => 'code' . $userid . random_string(8),
            'status' => 'new',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Create an SDK session for a user.
     *
     * @param int $userid
     * @return int session id
     */
    private function make_session(int $userid): int {
        global $DB;

        return (int) $DB->insert_record(session::TABLE, (object) [
            'sessionkey' => 'photo-test-' . $userid . '-' . random_string(8),
            'quizid' => 1,
            'userid' => $userid,
            'state' => session::STATE_ACTIVE,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Split a picture URL into its parameters.
     *
     * @param string $url
     * @return array type, id, key
     */
    private function params(string $url): array {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * The key in the URL opens the learner's own picture, for both kinds of binding.
     */
    public function test_key_opens_the_learners_picture(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $stored = $this->give_picture($user);

        $entryid = $this->make_entry($user->id);
        $query = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid));
        $this->assertSame(photo::TYPE_ENTRY, $query['type']);
        $this->assertSame((string) $entryid, $query['id']);
        $file = photo::file_for_key($query['type'], (int) $query['id'], $query['key']);
        $this->assertInstanceOf(\stored_file::class, $file);
        $this->assertEquals($stored->get_id(), $file->get_id());

        $sessionid = $this->make_session($user->id);
        $query = $this->params(photo::url($user, photo::TYPE_SESSION, $sessionid));
        $this->assertSame(photo::TYPE_SESSION, $query['type']);
        $file = photo::file_for_key($query['type'], (int) $query['id'], $query['key']);
        $this->assertInstanceOf(\stored_file::class, $file);
        $this->assertEquals($stored->get_id(), $file->get_id());
    }

    /**
     * A JPEG picture is found as well, as core's own file serving does.
     */
    public function test_jpeg_picture_is_served(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $stored = $this->give_picture($user, 'f1.jpg');
        $entryid = $this->make_entry($user->id);

        $query = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid));
        $file = photo::file_for_key($query['type'], (int) $query['id'], $query['key']);

        $this->assertEquals($stored->get_id(), $file->get_id());
    }

    /**
     * The key is the plugin's own: it has the plugin's script, is bound to the
     * entry, expires, and is not the learner's core_files key.
     */
    public function test_key_is_plugin_owned_bound_and_expiring(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->give_picture($user);
        $entryid = $this->make_entry($user->id);

        $before = time();
        $query = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid));

        $key = $DB->get_record('user_private_key', ['value' => $query['key']], '*', MUST_EXIST);
        $this->assertSame(photo::KEY_SCRIPT_ENTRY, $key->script);
        $this->assertEquals($user->id, $key->userid);
        $this->assertEquals($entryid, $key->instance);
        $this->assertGreaterThanOrEqual($before + photo::KEY_LIFETIME, (int) $key->validuntil);
        $this->assertLessThanOrEqual(time() + photo::KEY_LIFETIME, (int) $key->validuntil);
        $this->assertFalse($DB->record_exists('user_private_key', ['script' => 'core_files', 'userid' => $user->id]));

        // Moodle's token file script does not know the key.
        $this->expectException(\moodle_exception::class);
        validate_user_key($query['key'], 'core_files', null);
    }

    /**
     * Everything that is not exactly the right key for the right, still existing
     * entry of the same learner is refused.
     */
    public function test_refusals(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->give_picture($user);
        $this->give_picture($other);

        $entryid = $this->make_entry($user->id);
        $otherentryid = $this->make_entry($other->id);
        $sessionid = $this->make_session($user->id);
        $key = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid))['key'];

        // The key works for its own entry.
        $this->assertNotNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $key));

        // Unknown key, empty key, unknown type, no instance.
        $this->assertNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, str_repeat('a', 32)));
        $this->assertNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, ''));
        $this->assertNull(photo::file_for_key('other', $entryid, $key));
        $this->assertNull(photo::file_for_key(photo::TYPE_ENTRY, 0, $key));

        // Another entry, and the same number read as a session id.
        $this->assertNull(photo::file_for_key(photo::TYPE_ENTRY, $otherentryid, $key));
        $this->assertNull(photo::file_for_key(photo::TYPE_SESSION, $entryid, $key));
        $this->assertNull(photo::file_for_key(photo::TYPE_SESSION, $sessionid, $key));

        // The entry now belongs to somebody else.
        $DB->set_field('availability_proctor_entries', 'userid', $other->id, ['id' => $entryid]);
        $this->assertNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $key));
        $DB->set_field('availability_proctor_entries', 'userid', $user->id, ['id' => $entryid]);
        $this->assertNotNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $key));

        // The learner removed their picture.
        $DB->set_field('user', 'picture', 0, ['id' => $user->id]);
        $this->assertNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $key));
        $DB->set_field('user', 'picture', 1, ['id' => $user->id]);
        $this->assertNotNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $key));

        // The key expired.
        $DB->set_field('user_private_key', 'validuntil', time() - 1, ['value' => $key]);
        $this->assertNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $key));
        $DB->set_field('user_private_key', 'validuntil', time() + 600, ['value' => $key]);
        $this->assertNotNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $key));

        // The entry was deleted.
        $DB->delete_records('availability_proctor_entries', ['id' => $entryid]);
        $this->assertNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $key));
    }

    /**
     * Rebuilding the launch data does not mint a key every time, but a key that
     * is close to its expiry is not handed out again.
     */
    public function test_key_is_reused_until_close_to_expiry(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->give_picture($user);
        $entryid = $this->make_entry($user->id);

        $first = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid))['key'];
        $second = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid))['key'];
        $this->assertSame($first, $second);
        $this->assertSame(1, $DB->count_records('user_private_key', ['script' => photo::KEY_SCRIPT_ENTRY]));

        // Another entry of the same learner gets a key of its own.
        $otherentryid = $this->make_entry($user->id);
        $otherkey = $this->params(photo::url($user, photo::TYPE_ENTRY, $otherentryid))['key'];
        $this->assertNotSame($first, $otherkey);

        // Less than the reuse margin left: a new key, and the old one still works until it expires.
        $DB->set_field('user_private_key', 'validuntil', time() + photo::KEY_REUSE_MARGIN - 60, ['value' => $first]);
        $third = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid))['key'];
        $this->assertNotSame($first, $third);
        $this->assertNotNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $first));
        $this->assertNotNull(photo::file_for_key(photo::TYPE_ENTRY, $entryid, $third));
    }

    /**
     * Keys go with the entries or sessions they belong to, and never touch keys
     * of the other kind or of other components.
     */
    public function test_revoke(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->give_picture($user);
        $entryid = $this->make_entry($user->id);
        $keptentryid = $this->make_entry($user->id);
        // Same number on purpose: an entry id and a session id can coincide.
        $sessionkey = $this->params(photo::url($user, photo::TYPE_SESSION, $entryid))['key'];
        $entrykey = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid))['key'];
        $keptkey = $this->params(photo::url($user, photo::TYPE_ENTRY, $keptentryid))['key'];
        $filekey = get_user_key('core_files', $user->id);

        photo::revoke(photo::TYPE_ENTRY, [$entryid]);

        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $entrykey]));
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $keptkey]));
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $sessionkey]));
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $filekey]));

        photo::revoke(photo::TYPE_SESSION, [$entryid]);
        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $sessionkey]));

        // Nothing to do is not an error.
        photo::revoke(photo::TYPE_ENTRY, []);
        photo::revoke('other', [$keptentryid]);
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $keptkey]));
    }

    /**
     * A forced reset closes the entry, so its picture key goes as well.
     */
    public function test_forced_reset_revokes_the_picture_key(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->give_picture($user);
        $entryid = $this->make_entry($user->id);
        $key = $this->params(photo::url($user, photo::TYPE_ENTRY, $entryid))['key'];

        common::reset_entry(['id' => $entryid], true);

        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $key]));
    }

    /**
     * The clean-up removes the plugin's expired keys and nothing else.
     */
    public function test_purge_expired_user_keys(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $past = time() - 60;
        $future = time() + 3600;

        $expired = [
            create_user_key('availability_proctor', $user->id, 1, null, $past),
            create_user_key(secure_browser::KEY_SCRIPT, $user->id, 2, null, $past),
            create_user_key(photo::KEY_SCRIPT_ENTRY, $user->id, 3, null, $past),
            create_user_key(photo::KEY_SCRIPT_SESSION, $user->id, 4, null, $past),
        ];
        $kept = [
            create_user_key(photo::KEY_SCRIPT_ENTRY, $user->id, 5, null, $future),
            create_user_key('availability_proctor', $user->id, 6, null, $future),
            // Another component's expired key, and a key without an expiry.
            create_user_key('rss', $user->id, null, null, $past),
            get_user_key('core_files', $user->id),
        ];

        $this->assertSame(4, common::purge_expired_user_keys());

        foreach ($expired as $value) {
            $this->assertFalse($DB->record_exists('user_private_key', ['value' => $value]));
        }
        foreach ($kept as $value) {
            $this->assertTrue($DB->record_exists('user_private_key', ['value' => $value]));
        }
        $this->assertSame(0, common::purge_expired_user_keys());
    }

    /**
     * The one-off remediation deletes the core_files keys of users who took
     * proctored exams, and of nobody else, and can be run as a count first.
     */
    public function test_revoke_sent_file_keys(): void {
        global $DB;

        $this->resetAfterTest();
        $webapp = $this->getDataGenerator()->create_user();
        $sdk = $this->getDataGenerator()->create_user();
        $neither = $this->getDataGenerator()->create_user();
        $this->make_entry($webapp->id);
        $this->make_entry($webapp->id);
        $this->make_session($sdk->id);

        $webappkey = get_user_key('core_files', $webapp->id);
        $sdkkey = get_user_key('core_files', $sdk->id);
        $neitherkey = get_user_key('core_files', $neither->id);
        $otherscript = create_user_key('rss', $webapp->id);

        $this->assertSame(2, common::revoke_sent_file_keys(true));
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $webappkey]));

        $this->assertSame(2, common::revoke_sent_file_keys());
        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $webappkey]));
        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $sdkkey]));
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $neitherkey]));
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $otherscript]));

        // Nothing is left to revoke, and Moodle hands out a fresh key afterwards.
        $this->assertSame(0, common::revoke_sent_file_keys());
        $this->assertNotSame($webappkey, get_user_key('core_files', $webapp->id));
    }

    /**
     * Uninstalling removes the plugin's own user keys and nothing else.
     */
    public function test_uninstall_removes_only_plugin_keys(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/availability/condition/proctor/db/uninstall.php');

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        foreach (common::user_key_scripts() as $script) {
            create_user_key($script, $user->id, 1, null, time() + 3600);
        }
        $filekey = get_user_key('core_files', $user->id);

        $this->assertTrue(xmldb_availability_proctor_uninstall());

        foreach (common::user_key_scripts() as $script) {
            $this->assertFalse($DB->record_exists('user_private_key', ['script' => $script]));
        }
        $this->assertTrue($DB->record_exists('user_private_key', ['value' => $filekey]));
    }
}
