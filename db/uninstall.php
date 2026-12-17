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
 * Uninstall hook for availability_proctor.
 *
 * @package    availability_proctor
 * @copyright  2026 Constructor Tech
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Remove the user keys the plugin issued.
 *
 * Core drops the plugin's tables and settings on uninstall, but not the rows
 * in user_private_key, which belong to core. Without this the plugin's login,
 * Secure Browser and profile picture keys would stay behind until they expire.
 *
 * @return bool
 */
function xmldb_availability_proctor_uninstall() {
    global $DB;

    $DB->delete_records_list('user_private_key', 'script', \availability_proctor\common::user_key_scripts());

    return true;
}
