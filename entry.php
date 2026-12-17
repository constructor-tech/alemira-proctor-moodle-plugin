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
 * @copyright  2019-2023 Maksim Burnin <maksim.burnin@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../../config.php');

$token = optional_param('token', null, PARAM_ALPHANUM);
$accesscode = required_param('proctor_accesscode', PARAM_ALPHANUM);

$seamlessauth = get_config('availability_proctor', 'seamless_auth');

if ($seamlessauth && $token) {
    // Look up the entry first so we can validate the token is bound to this specific exam.
    if (!$entry = $DB->get_record('availability_proctor_entries', ['accesscode' => $accesscode])) {
        throw new \moodle_exception('error_no_entry_found', 'availability_proctor');
    }
    // Proctoring may have been disabled/removed from this course module since the
    // token was issued (tokens are valid for up to 8 hours) — refuse a stale token
    // rather than logging the user in under a restriction that's no longer active.
    $modinfo = get_fast_modinfo($entry->courseid);
    $cm = $modinfo->get_cm($entry->cmid);
    if (!\availability_proctor\condition::get_proctor_condition($cm)) {
        throw new \moodle_exception('error_proctoring_disabled', 'availability_proctor');
    }
    // A login key is only honoured while the proctoring session can still be entered.
    // Once the entry is finished, reset or cancelled the learner has to log in normally.
    if (!in_array($entry->status, ['new', 'scheduled', 'rescheduled', 'started'], true)) {
        throw new \moodle_exception('error_entry_closed', 'availability_proctor');
    }
    // The key is single-use. When the proctoring application reopens or reloads
    // this link the key has already been spent, and that is not an error: skip the
    // token login and let require_login() below decide. A learner who is still
    // logged in continues; anyone else is sent to the login page. Nobody is ever
    // logged in without a valid key.
    try {
        $key = validate_user_key($token, 'availability_proctor', $entry->id);
    } catch (\moodle_exception $e) {
        $key = null;
    }

    if ($key) {
        // The key was issued to the owner of this entry; never log anyone else in with it.
        if ((int) $key->userid !== (int) $entry->userid) {
            throw new \moodle_exception('error_no_entry_found', 'availability_proctor');
        }

        if (!$user = $DB->get_record('user', ['id' => $key->userid])) {
            throw new \moodle_exception('invaliduserid');
        }

        core_user::require_active_user($user, true, true);

        // Delete the key immediately — token is single-use. Core offers no API to remove a single
        // key (delete_user_key() removes every key of the user for the script), hence the direct query.
        $DB->delete_records('user_private_key', ['id' => $key->id]);

        complete_user_login($user);

        $entry = $DB->get_record('availability_proctor_entries', ['accesscode' => $accesscode]);
        if ($entry) {
            \availability_proctor\event\user_logged_in_via_token::create([
                'objectid' => $entry->id,
                'context'  => \context_module::instance($entry->cmid),
                'userid'   => $user->id,
            ])->trigger();
        }
    }
}

// Without a token (seamless auth disabled, or learner manually following the
// link) we still need an authenticated session before touching the session
// cache state in handle_accesscode_param. No-op for users already logged in.
require_login();

\availability_proctor\utils::handle_accesscode_param($accesscode);
