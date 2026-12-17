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
 * Availability plugin for integration with Proctor by Constructor.
 *
 * @package    availability_proctor
 * @copyright  2019-2022 Maksim Burnin <maksim.burnin@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace availability_proctor;

use stdClass;
use html_writer;
use availability_proctor\condition;

/**
 * Collection of static methods, used throughout the code
 *
 * @package    availability_proctor
 * @copyright  2019-2022 Maksim Burnin <maksim.burnin@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class common {
    /**
     * @var integer Time for entry to expire
     */
    const EXPIRATION_SLACK = 15 * 60;

    /**
     * Finds most recent entry
     * @param \stdClass $entry Entry
     * @return \stdClass|null entry or null
     */
    public static function most_recent_entry($entry) {
        global $DB;

        $entries = $DB->get_records('availability_proctor_entries', [
            'userid' => $entry->userid,
            'courseid' => $entry->courseid,
            'cmid' => $entry->cmid,
            'status' => 'new',
        ], 'timecreated DESC');
        $entry = reset($entries);
        return $entry;
    }

    /**
     * create entry if not exist
     * @param condition $condition condition
     * @param integer $userid User id
     * @param integer $cm Cm id
     * @return stdClass
     */
    public static function create_entry(condition $condition, $userid, $cm) {
        global $DB;

        $courseid = $cm->course;

        $entries = $DB->get_records('availability_proctor_entries', [
            'userid' => $userid,
            'courseid' => $courseid,
            'cmid' => $cm->id,
        ], 'id');

        foreach ($entries as $entry) {
            if (in_array($entry->status, ['started', 'new'])) {
                return $entry;
            }

            if ($entry->status == 'scheduled') {
                if ($condition->autorescheduling) {
                    if (time() > $entry->timescheduled + self::EXPIRATION_SLACK) {
                        $entry->timemodified = time();
                        $entry->status = 'rescheduled';

                        $DB->update_record('availability_proctor_entries', $entry);
                        $entry = self::reset_entry(['id' => $entry->id]);
                    }
                }
                return $entry;
            }
        }

        if ($cm->modname == 'quiz') {
            // Use Moodle's user-aware quiz settings so user and group overrides
            // affect the number of Proctor entries in the same way as attempts.
            $settingsclass = utils::quiz_settings_classname();
            $quiz = $settingsclass::create($cm->instance, $userid);
            $allowedattempts = $quiz->get_num_attempts_allowed();
            $allowedattempts = $allowedattempts > 0 ? $allowedattempts : null;
        } else {
            $allowedattempts = null;
        }

        $usedentries = 0;
        foreach ($entries as $entry) {
            if (!in_array($entry->status, ['rescheduled', 'canceled', 'force_reset'])) {
                $usedentries++;
            }
        }

        // Create new entry if not exists already.
        // Respect limited number of attempts.
        if (is_null($allowedattempts) || $usedentries < $allowedattempts) {
            $entry = condition::make_entry($courseid, $cm->id, $userid);
            $entry->id = $DB->insert_record('availability_proctor_entries', $entry);

            return $entry;
        } else {
            // Taking last entry no matter the status.
            // This is done to trigger "exam finished" page.
            $entry = end($entries);
            return $entry;
        }
    }

    /**
     * Resets user entry ensuring there is only one 'not inited' entry.
     * If there is already one not inited entry, return it(unless forse reset is requested)
     * @todo Rework this function to be more readable
     * @param array $conditions array of conditions
     * @param boolean $force
     * @return \stdClass|null entry or null
     */
    public static function reset_entry($conditions, $force = false) {
        global $DB;

        $oldentry = $DB->get_record('availability_proctor_entries', $conditions);

        $notinited = $oldentry && $oldentry->status == 'new';

        if ($oldentry && !$notinited) {
            $oldentry->status = "force_reset";
            $DB->update_record('availability_proctor_entries', $oldentry);
        }

        if ($oldentry && (!$notinited || $force)) {
            $entries = $DB->get_records('availability_proctor_entries', [
                'userid' => $oldentry->userid,
                'courseid' => $oldentry->courseid,
                'cmid' => $oldentry->cmid,
                'status' => 'new',
            ]);

            if (count($entries) == 0 || $force) {
                if ($force) {
                    foreach ($entries as $old) {
                        $old->status = 'force_reset';
                        $DB->update_record('availability_proctor_entries', $old);
                    }
                    self::revoke_entry_keys(array_keys($entries));
                }

                $timenow = time();
                $entry = new stdClass();
                $entry->userid = $oldentry->userid;
                $entry->courseid = $oldentry->courseid;
                $entry->cmid = $oldentry->cmid;
                $entry->accesscode = self::generate_accesscode();
                $entry->status = 'new';
                $entry->timecreated = $timenow;
                $entry->timemodified = $timenow;

                $entry->id = $DB->insert_record('availability_proctor_entries', $entry);

                return $entry;
            } else {
                return null;
            }
        }
    }

    /**
     * Deletes entries that have "new" status
     * @param integer|string $userid
     * @param integer|string $courseid
     * @param integer|string|null $cmid
     */
    public static function delete_empty_entries($userid, $courseid, $cmid = null) {
        global $DB;

        $condition = [
            'userid' => $userid,
            'courseid' => $courseid,
            'status' => 'new',
        ];

        if (!empty($cmid)) {
            $condition['cmid'] = $cmid;
        }

        $DB->delete_records('availability_proctor_entries', $condition);
    }

    /**
     * Format timestamp as YYYY.MM.DD HH:MM, converting from GMT to user's timezone
     * @param integer $timestamp Timestamp in GMT
     * @return string|null
     */
    public static function format_date($timestamp) {
        $date = $timestamp ? usergetdate($timestamp) : null;

        if ($date) {
            $day = $date['year'] . '.'
                . str_pad($date['mon'], 2, 0, STR_PAD_LEFT) . '.'
                . str_pad($date['mday'], 2, 0, STR_PAD_LEFT);
            $time = str_pad($date['hours'], 2, 0, STR_PAD_LEFT) . ':'
                . str_pad($date['minutes'], 2, 0, STR_PAD_LEFT);
            return html_writer::tag('b', $day) . ' ' . $time;
        } else {
            return null;
        }
    }

    /**
     * Get timebracket for cm of type
     * @param string $type Type of cm
     * @param \stdClass $cm Course-module
     * @return array start and end time for cm
     */
    public static function get_timebracket_for_cm($type, $cm, $userid) {
        global $DB;
        $id = $cm->instance;

        $timebracket = [];
        switch ($type) {
            case 'quiz':
                $quiz = $DB->get_record('quiz', [ 'id' => $id ]);
                quiz_update_effective_access($quiz, $userid);
                $start = $quiz->timeopen;
                $end = $quiz->timeclose;

                $timebracket = [ 'start' => $start, 'end' => $end ];
                break;

            case 'assign':
                $context = \context_module::instance($cm->id);
                $assign = new \assign($context, $cm, null);
                $assign->update_effective_access($userid);
                $instance = $assign->get_instance($userid);

                $start = $instance->allowsubmissionsfromdate;
                $end = $instance->duedate;

                $timebracket = [ 'start' => $start, 'end' => $end ];
                break;
        }

        // Fill the void.
        if (empty($timebracket['start'])) {
            $timebracket['start'] = strtotime('2022-01-01');
        }
        if (empty($timebracket['end'])) {
            $timebracket['end'] = strtotime('2032-01-01');
        }

        return $timebracket;
    }

    /**
     * Parses date string in ISO8601 ignoring fractions of a second
     * @param string $date Date-string with or without fractions
     * @return int timestamp
     **/
    public static function parse_date($date) {
        if (empty($date) || !is_string($date)) {
            return null;
        }
        $date = preg_replace('/\.\d+/', '', $date);
        $datetime = \DateTime::createFromFormat(\DateTime::ISO8601, $date);
        if ($datetime === false) {
            return null;
        }
        return $datetime->getTimestamp();
    }

    /** @var array|null Request headers supplied by unit tests (lower-case names); null reads the real request. */
    private static $testrequestheaders = null;

    /**
     * Read one HTTP request header.
     *
     * Moodle has no wrapper for request headers. getallheaders() is used rather
     * than a server superglobal; it exists in every web SAPI from PHP 7.3 (FPM
     * gained it then). The only caller, session::is_top_level_request(), runs
     * under the SDK model, which needs Moodle 3.11 and therefore PHP 7.3 or
     * later. Unit tests run from the command line, where there is no request,
     * and supply headers with set_request_headers_for_testing().
     *
     * @param string $name header name, case-insensitive (for example "Sec-Fetch-Dest")
     * @return string|null the value, or null when the request does not carry the header
     */
    public static function request_header(string $name) {
        $name = strtolower($name);

        if (self::$testrequestheaders !== null) {
            return self::$testrequestheaders[$name] ?? null;
        }

        $headers = function_exists('getallheaders') ? getallheaders() : [];
        if (!is_array($headers)) {
            return null;
        }
        foreach ($headers as $headername => $value) {
            if (strtolower((string) $headername) === $name) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * Replace the request headers that request_header() sees. For unit tests only.
     *
     * @param array|null $headers header name => value; null goes back to the real request
     */
    public static function set_request_headers_for_testing($headers) {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('Request headers can only be replaced in unit tests.');
        }

        self::$testrequestheaders = $headers === null ? null : array_change_key_case($headers, CASE_LOWER);
    }

    /**
     * Generate a new, unpredictable access code for a proctoring entry.
     *
     * @return string 32 hexadecimal characters
     */
    public static function generate_accesscode() {
        return bin2hex(random_bytes(16));
    }

    /**
     * Compute effective proctoring duration in minutes for the Webapp model.
     * A quiz uses its Moodle time limit. A quiz without one, and activities
     * without a native time limit, use condition::MAX_LIMIT.
     *
     * @param \stdClass|\cm_info $cm Course module
     * @param int|null $userid Learner whose quiz overrides apply; none reads the quiz as set.
     * @return int duration in minutes
     */
    public static function get_quiz_time_limit($cm, $userid = null) {
        global $DB;
        if (!empty($cm->modname) && $cm->modname === 'quiz') {
            if ($userid) {
                $timelimit = utils::quiz_for_user((int) $cm->instance, (int) $userid)->timelimit;
            } else {
                $timelimit = $DB->get_field('quiz', 'timelimit', ['id' => $cm->instance]);
            }
            if (!empty($timelimit)) {
                return (int) ceil($timelimit / 60);
            }
        }

        return condition::MAX_LIMIT;
    }

    /**
     * Render a link to a URL supplied by the proctoring service (report, archive).
     *
     * The service data is not trusted: only absolute http(s) URLs become links,
     * anything else is shown as escaped text so that no script URL can be injected.
     *
     * @param string|null $url URL stored on the entry
     * @param string $text link text (already localised)
     * @param array $attributes extra or overriding attributes for the link (for example a CSS class)
     * @return string HTML
     */
    public static function external_link($url, $text, array $attributes = []) {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        $clean = clean_param($url, PARAM_URL);
        if ($clean !== '' && preg_match('#^https?://#i', $clean)) {
            return html_writer::link(new \moodle_url($clean), $text, $attributes + ['target' => '_blank', 'rel' => 'noopener']);
        }
        return s($url);
    }

    /**
     * Localised label for an entry status coming from the proctoring service.
     *
     * Unknown statuses fall back to the generic "unknown" label instead of
     * triggering a missing-string debugging message.
     *
     * @param string|null $status raw status value
     * @return string
     */
    public static function status_string($status) {
        $status = (string) $status;
        if ($status !== '' && get_string_manager()->string_exists('status_' . $status, 'availability_proctor')) {
            return get_string('status_' . $status, 'availability_proctor');
        }
        return get_string('status_unknown', 'availability_proctor');
    }

    /**
     * Revoke the seamless-authentication login keys issued for the given entries.
     *
     * The keys are single-use and expire after 8 hours anyway; this removes them as soon
     * as the proctoring session can no longer be entered (finished, reset, deleted).
     *
     * @param int[] $entryids Entry ids whose keys must be removed
     * @return void
     */
    public static function revoke_login_keys(array $entryids) {
        self::revoke_user_keys('availability_proctor', $entryids);
    }

    /**
     * Delete every user key the plugin issued for the given Webapp entries:
     * the seamless-authentication login key and the profile picture key.
     *
     * @param array $entryids ids of rows in availability_proctor_entries
     */
    public static function revoke_entry_keys(array $entryids) {
        self::revoke_login_keys($entryids);
        photo::revoke(photo::TYPE_ENTRY, $entryids);
    }

    /**
     * Every key script under which the plugin issues user keys.
     *
     * @return string[]
     */
    public static function user_key_scripts(): array {
        return [
            'availability_proctor',
            secure_browser::KEY_SCRIPT,
            photo::KEY_SCRIPT_ENTRY,
            photo::KEY_SCRIPT_SESSION,
        ];
    }

    /**
     * Delete the user keys of one key script that are bound to the given instances.
     *
     * The plugin issues its own user keys (seamless-authentication login keys,
     * Secure Browser hand-off keys, profile picture keys), each bound to the id of
     * a proctoring entry or SDK session through the key's instance.
     *
     * @param string $script key script the keys were created with
     * @param array $instances ids of the entries or sessions the keys are bound to
     */
    public static function revoke_user_keys(string $script, array $instances) {
        global $DB;

        $instances = array_values(array_unique(array_filter(array_map('intval', $instances))));
        if (empty($instances)) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($instances, SQL_PARAMS_NAMED);
        $params['script'] = $script;
        $DB->delete_records_select('user_private_key', "script = :script AND instance {$insql}", $params);
    }

    /**
     * Delete the core_files keys of every user who has a proctoring entry or SDK session.
     *
     * Versions before the profile picture key existed put the learner's core_files
     * key into the picture URL sent to the proctoring service, on sites that
     * require a login for profile pictures. That key opens every file the learner
     * can see and never expires, so the copies already sent stay usable until the
     * key is deleted. Moodle creates a new key for a user the next time one is
     * needed; links that contain the old key stop working.
     *
     * Not run automatically: see cli/revoke_file_keys.php.
     *
     * @param bool $dryrun count only, delete nothing
     * @return int number of keys removed (or that would be removed)
     */
    public static function revoke_sent_file_keys(bool $dryrun = false): int {
        global $DB;

        $select = "script = :script AND (
                       userid IN (SELECT e.userid FROM {availability_proctor_entries} e WHERE e.userid IS NOT NULL)
                    OR userid IN (SELECT s.userid FROM {" . session::TABLE . "} s))";
        $params = ['script' => 'core_files'];

        $count = $DB->count_records_select('user_private_key', $select, $params);
        if ($count && !$dryrun) {
            $DB->delete_records_select('user_private_key', $select, $params);
        }

        return $count;
    }

    /**
     * Delete the plugin's own user keys that have expired.
     *
     * An expired key is refused by validate_user_key() anyway; this only keeps the
     * rows from piling up. Keys of other components are never touched.
     *
     * @return int number of keys removed
     */
    public static function purge_expired_user_keys(): int {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(self::user_key_scripts(), SQL_PARAMS_NAMED);
        $params['now'] = time();
        $select = "script {$insql} AND validuntil IS NOT NULL AND validuntil > 0 AND validuntil < :now";

        $count = $DB->count_records_select('user_private_key', $select, $params);
        if ($count) {
            $DB->delete_records_select('user_private_key', $select, $params);
        }

        return $count;
    }
}
