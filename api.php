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

/**
 * This file provides API interface in accordance to
 * Proctor by Constructor Simple Integration specification. It has not skip moodle's
 * standard auth flow.
 */
// phpcs:disable moodle.Files.RequireLogin.Missing

// Machine-to-machine endpoint: no browser session is needed and errors must
// never be rendered as HTML into the response.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

use availability_proctor\client;
use availability_proctor\common;

require_once('../../../config.php');

global $DB;

// Moodle has no wrapper for raw HTTP request headers; getallheaders() works
// across supported SAPIs without touching server-level superglobals.
// The endpoint authenticates via JWT verified below.
$headers = function_exists('getallheaders') ? getallheaders() : [];
$auth = null;
if (is_array($headers)) {
    foreach ($headers as $hname => $hvalue) {
        $lname = strtolower($hname);
        if ($lname === 'authorization' || $lname === 'redirect-http-authorization') {
            $auth = $hvalue;
            break;
        }
    }
}

// The webhook always answers with plain text.
header('Content-Type: text/plain; charset=utf-8');

if (empty($auth) || !preg_match('/^JWT\s+\S+$/', trim($auth))) {
    http_response_code(401);
    echo('Not auth provided');
    exit;
}
$token = preg_split('/\s+/', trim($auth))[1];

$client = new client(null);

try {
    $decoded = $client->decode($token);
} catch (\Firebase\JWT\SignatureInvalidException $e) {
    http_response_code(401);
    echo('Signature verification failed');
    exit;
} catch (\Throwable $e) {
    // Expired, not-yet-valid or malformed token, or no secret configured: reject without a stack trace.
    http_response_code(401);
    echo('Token verification failed');
    exit;
}

// The launch token that the plugin itself issues to the learner's browser (client::get_form())
// is signed with the same shared secret. It always carries the Moodle return URL (sessionUrl),
// which a service callback token never does: refuse it so that a learner cannot replay their
// launch token against this webhook to write their own review verdict.
if (!is_object($decoded) || isset($decoded->sessionUrl) || isset($decoded->sessionFinishUrl)) {
    http_response_code(401);
    echo('Token not accepted');
    exit;
}

$requestbody = file_get_contents('php://input');
if (empty($requestbody)) {
    http_response_code(400);
    echo('No request body');
    exit;
}

$request = json_decode($requestbody);
if (!is_object($request) || empty($request->sessionId) || !is_scalar($request->sessionId)) {
    http_response_code(400);
    echo('Invalid request body');
    exit;
}

// Session ids are the plugin's own access codes (hex strings).
$accesscode = clean_param((string) $request->sessionId, PARAM_ALPHANUM);
if ($accesscode === '') {
    http_response_code(400);
    echo('Invalid request body');
    exit;
}

$entry = $DB->get_record('availability_proctor_entries', ['accesscode' => $accesscode]);

$method = optional_param('method', '', PARAM_ALPHA);

$handlers = [];
$handlers['review'] = function ($entry, $request) {
    global $DB;
    // Links are rendered on the admin report pages: keep only valid URLs.
    if (isset($request->reportUrl)) {
        $entry->review_link = clean_param((string) $request->reportUrl, PARAM_URL);
    }
    if (isset($request->archive)) {
        $entry->archiveurl = clean_param((string) $request->archive, PARAM_URL);
    }

    $timenow = time();

    $sessionstart = null;
    if (!empty($request->sessionStart) && is_scalar($request->sessionStart)) {
        $sessionstart = common::parse_date($request->sessionStart);
    }
    $sessionend = null;
    if (!empty($request->sessionEnd) && is_scalar($request->sessionEnd)) {
        $sessionend = common::parse_date($request->sessionEnd);
    }

    $warningtitles = !empty($request->warningTitles) ? $request->warningTitles : null;

    if (!empty($request->conclusion) && is_scalar($request->conclusion)) {
        $entry->status = \core_text::substr(clean_param((string) $request->conclusion, PARAM_ALPHANUMEXT), 0, 255);
    }
    $entry->timemodified = $timenow;

    $entry->comment = (isset($request->comment) && is_scalar($request->comment)) ? (string) $request->comment : null;
    $entry->score = (isset($request->score) && is_numeric($request->score)) ? (int) $request->score : null;
    $entry->threshold = isset($request->threshold) ? json_encode($request->threshold) : null;
    $entry->sessionstart = $sessionstart;
    $entry->sessionend = $sessionend;
    $entry->warnings = isset($request->warnings) ? json_encode($request->warnings) : null;
    $entry->warningstitles = json_encode($warningtitles);

    $DB->update_record('availability_proctor_entries', $entry);
};

$handlers['schedule'] = function ($entry, $request) use ($accesscode) {
    global $DB;
    $event = isset($request->event) ? $request->event : null;

    if ($event == 'scheduled') {
        if ($entry->status != 'new') {
            $entry = common::most_recent_entry($entry);
            if (!$entry) {
                $entry = common::reset_entry(['accesscode' => $accesscode], true);
            }
        }

        $entry->status = 'scheduled';
        $entry->timescheduled = (!empty($request->start) && is_scalar($request->start)) ? common::parse_date($request->start) : null;
        $DB->update_record('availability_proctor_entries', $entry);
    } else {
        $entry->status = 'canceled';
        $entry->timescheduled = null;
        $DB->update_record('availability_proctor_entries', $entry);
        common::reset_entry(['accesscode' => $accesscode], true);
    }
};

if ($entry) {
    if (isset($handlers[$method])) {
        $handlers[$method]($entry, $request);
    } else {
        echo 'Success';
    }
} else {
    http_response_code(404);
    echo 'Entry was not found';
}
