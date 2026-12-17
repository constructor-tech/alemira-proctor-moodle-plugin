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

/**
 * Profile picture access for the proctoring service.
 *
 * @package    availability_proctor
 * @copyright  2026 Constructor Tech
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace availability_proctor;

/**
 * Gives the proctoring service a way to fetch one learner's profile picture on
 * a site where profile pictures need a login.
 *
 * The preliminary check compares the learner with their Moodle profile picture,
 * and the service fetches that picture without a Moodle session. Moodle's own
 * answer for session-less file access is the learner's core_files key, but that
 * key never expires and opens every file the learner can see, so it must not
 * leave the site. Instead the service gets a URL of photo.php with a key that
 * belongs to this plugin: it is bound to one proctoring entry or SDK session,
 * it expires, and photo.php answers it with that learner's picture and nothing
 * else.
 */
class photo {
    /** Key script for keys bound to a Webapp entry (availability_proctor_entries.id). */
    const KEY_SCRIPT_ENTRY = 'availability_proctor_photo';

    /** Key script for keys bound to an SDK session (availability_proctor_sess.id). */
    const KEY_SCRIPT_SESSION = 'availability_proctor_sdk_photo';

    /** The key is bound to a Webapp entry. */
    const TYPE_ENTRY = 'entry';

    /** The key is bound to an SDK session. */
    const TYPE_SESSION = 'session';

    /** Seconds a key stays valid: the same eight hours as the seamless-authentication key. */
    const KEY_LIFETIME = 28800;

    /** A key is handed out again only while it is still valid for at least this many seconds. */
    const KEY_REUSE_MARGIN = 3600;

    /**
     * The key script that belongs to a binding type.
     *
     * @param string $type TYPE_ENTRY or TYPE_SESSION
     * @return string|null null for an unknown type
     */
    public static function script_for(string $type) {
        if ($type === self::TYPE_ENTRY) {
            return self::KEY_SCRIPT_ENTRY;
        }
        if ($type === self::TYPE_SESSION) {
            return self::KEY_SCRIPT_SESSION;
        }

        return null;
    }

    /**
     * URL the proctoring service can fetch the learner's profile picture from.
     *
     * @param \stdClass $user the learner
     * @param string $type TYPE_ENTRY or TYPE_SESSION
     * @param int $instance id of the entry or SDK session the key is bound to
     * @return string
     */
    public static function url(\stdClass $user, string $type, int $instance): string {
        $script = self::script_for($type);
        if ($script === null) {
            throw new \coding_exception('Unknown profile picture key type: ' . $type);
        }

        return (new \moodle_url('/availability/condition/proctor/photo.php', [
            'type' => $type,
            'id' => $instance,
            'key' => self::key((int) $user->id, $script, $instance),
        ]))->out(false);
    }

    /**
     * A valid key for this learner and entry or session.
     *
     * The launch data is rebuilt on every page load, so a key that still has a
     * comfortable lifetime left is handed out again instead of minting a new one
     * each time. get_user_key() cannot do that: it only finds a key with exactly
     * the same expiry time.
     *
     * @param int $userid the learner
     * @param string $script one of the KEY_SCRIPT_* constants
     * @param int $instance entry or session id
     * @return string the key value
     */
    protected static function key(int $userid, string $script, int $instance): string {
        global $DB;

        $now = time();
        $existing = $DB->get_records_select(
            'user_private_key',
            'script = :script AND userid = :userid AND instance = :instance AND validuntil > :minvalid',
            ['script' => $script, 'userid' => $userid, 'instance' => $instance, 'minvalid' => $now + self::KEY_REUSE_MARGIN],
            'validuntil DESC',
            'id, value',
            0,
            1
        );
        if ($existing) {
            return reset($existing)->value;
        }

        return create_user_key($script, $userid, $instance, null, $now + self::KEY_LIFETIME);
    }

    /**
     * The picture a key gives access to.
     *
     * Every refusal looks the same to the caller: an unknown or expired key, a
     * key for another entry, an entry that no longer exists or belongs to somebody
     * else, and a learner without a picture all answer null.
     *
     * @param string $type TYPE_ENTRY or TYPE_SESSION, as given in the URL
     * @param int $instance entry or session id, as given in the URL
     * @param string $keyvalue the key, as given in the URL
     * @return \stored_file|null
     */
    public static function file_for_key(string $type, int $instance, string $keyvalue) {
        global $DB;

        $script = self::script_for($type);
        if ($script === null || $instance <= 0 || $keyvalue === '') {
            return null;
        }

        try {
            $key = validate_user_key($keyvalue, $script, $instance);
        } catch (\moodle_exception $e) {
            return null;
        }

        // The key only counts while the entry or session it was issued for still
        // exists and still belongs to the same learner.
        $table = $type === self::TYPE_ENTRY ? 'availability_proctor_entries' : session::TABLE;
        $owner = $DB->get_field($table, 'userid', ['id' => $instance]);
        if ($owner === false || (int) $owner !== (int) $key->userid) {
            return null;
        }

        $user = $DB->get_record('user', ['id' => $key->userid, 'deleted' => 0, 'suspended' => 0], 'id, picture');
        if (!$user || empty($user->picture)) {
            return null;
        }

        return self::picture_file((int) $user->id);
    }

    /**
     * The stored profile picture of a user, in the size the service is given.
     *
     * The same file core serves for a user_picture of size 1 ("f1"), looked up
     * the way core's own file serving does: PNG first, then JPEG.
     *
     * @param int $userid
     * @return \stored_file|null
     */
    protected static function picture_file(int $userid) {
        $context = \context_user::instance($userid, IGNORE_MISSING);
        if (!$context) {
            return null;
        }

        $fs = get_file_storage();
        foreach (['f1.png', 'f1.jpg'] as $filename) {
            $file = $fs->get_file($context->id, 'user', 'icon', 0, '/', $filename);
            if ($file) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Delete the keys issued for entries or sessions that are being removed or reset.
     *
     * @param string $type TYPE_ENTRY or TYPE_SESSION
     * @param array $instances entry or session ids
     */
    public static function revoke(string $type, array $instances) {
        $script = self::script_for($type);
        if ($script !== null) {
            common::revoke_user_keys($script, $instances);
        }
    }
}
