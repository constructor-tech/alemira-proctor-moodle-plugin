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
 * Serves one learner's profile picture to the proctoring service.
 *
 * The preliminary check compares the learner with their Moodle profile picture.
 * On a site where profile pictures need a login, the proctoring service cannot
 * fetch the ordinary picture URL, so it is given the URL of this script with a
 * key instead. The key belongs to this plugin, is bound to one proctoring entry
 * or SDK session, expires after eight hours, and opens that learner's profile
 * picture only -- see \availability_proctor\photo.
 *
 * There is no Moodle login here on purpose: the caller is the proctoring
 * service, not a browser with a session. The key is the authorisation.
 *
 * @package    availability_proctor
 * @copyright  2026 Constructor Tech
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing

// Machine-to-machine endpoint: no browser session is needed and errors must
// never be rendered as HTML into the response.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');

// Read as optional so that a missing parameter gets the same answer as a wrong one.
$type = optional_param('type', '', PARAM_ALPHA);
$instance = optional_param('id', 0, PARAM_INT);
$key = optional_param('key', '', PARAM_ALPHANUM);

$file = \availability_proctor\photo::file_for_key($type, $instance, $key);

if (!$file) {
    // One answer for every refusal, so the reply does not say which part was wrong.
    send_header_404();
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    die();
}

// Lifetime 0: the URL carries a key, so neither the service nor anything in
// between should keep the answer.
send_stored_file($file, 0, 0, false);
