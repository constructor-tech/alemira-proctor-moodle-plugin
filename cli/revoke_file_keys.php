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
 * Revokes the file-access keys that earlier versions sent to the proctoring service.
 *
 * @package    availability_proctor
 * @copyright  2026 Constructor Tech
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

// PHP 7.0 requires long list syntax.
// phpcs:disable Universal.Lists.DisallowLongListSyntax.Found
list($options, $unrecognised) = cli_get_params(['help' => false, 'run' => false], ['h' => 'help']);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode(PHP_EOL . '  ', $unrecognised)));
}

if ($options['help']) {
    cli_writeln("Revokes the file-access keys that earlier versions of the plugin sent to the proctoring service.

Before the profile picture key was introduced, the plugin put the learner's site-wide
file-access key (core_files) into the profile picture URL on sites that require a login
for profile pictures. That key does not expire. This script deletes the core_files key of
every user who has a proctoring entry or SDK session, so that the copies already sent stop
working. Moodle creates a new key for a user when one is next needed. Links that contain
the old key (for example pictures in notification e-mails that were already sent) stop
working too.

Options:
    --run         Delete the keys. Without this option the script only counts them.
-h, --help        Print this help.

Example:
\$ sudo -u www-data /usr/bin/php availability/condition/proctor/cli/revoke_file_keys.php --run
");
    exit(0);
}

$dryrun = empty($options['run']);
$count = \availability_proctor\common::revoke_sent_file_keys($dryrun);

if ($dryrun) {
    cli_writeln("$count file-access key(s) would be revoked. Run again with --run to revoke them.");
} else {
    cli_writeln("$count file-access key(s) revoked.");
}
exit(0);
