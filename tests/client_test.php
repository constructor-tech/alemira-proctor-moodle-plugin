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
 * Tests for the addresses the plugin calls the proctoring service at.
 *
 * Every site in production runs without a path prefix, so the first thing these
 * protect is that an empty prefix leaves each address exactly as it was. The
 * second is that a prefix reaches all four builders: a prefix applied to the
 * learner page but not to the API would start a session that Moodle can then
 * neither finish nor query.
 *
 * @package    availability_proctor
 * @copyright  2026 Constructor Tech
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \availability_proctor\client
 * @covers     \availability_proctor\config
 */
final class client_test extends \advanced_testcase {
    /**
     * Store the integration settings every address is built from.
     *
     * @param string|null $prefix Path prefix to store, or null to leave it unset.
     */
    protected function configure(?string $prefix = null): void {
        $this->resetAfterTest();

        set_config('proctor_url', 'proctor.invalid', 'availability_proctor');
        set_config('integration_name', 'moodle', 'availability_proctor');
        set_config('jwt_secret', 'secret', 'availability_proctor');
        set_config('account_id', '1', 'availability_proctor');
        set_config('account_name', 'account', 'availability_proctor');

        if ($prefix === null) {
            unset_config('path_prefix', 'availability_proctor');
        } else {
            set_config('path_prefix', $prefix, 'availability_proctor');
        }
    }

    /**
     * Without a prefix the Webapp addresses are the ones every site uses today.
     *
     * @dataProvider empty_prefix_provider
     * @param string|null $prefix A stored value that means "no prefix".
     */
    public function test_webapp_urls_without_a_prefix(?string $prefix): void {
        $this->configure($prefix);
        $client = new client();

        $this->assertSame(
            'https://proctor.invalid/api/v2/integration/simple/moodle/sessions/',
            $client->api_url('sessions')
        );
        $this->assertSame(
            'https://proctor.invalid/api/v2/integration/simple/moodle/sessions/abc/finish/',
            $client->api_url('sessions', 'abc', 'finish')
        );
        $this->assertSame(
            'https://proctor.invalid/integration/simple/moodle/start/',
            $client->form_url('start')
        );
    }

    /**
     * Without a prefix the SDK addresses are the ones every site uses today.
     *
     * @dataProvider empty_prefix_provider
     * @param string|null $prefix A stored value that means "no prefix".
     */
    public function test_sdk_urls_without_a_prefix(?string $prefix): void {
        $this->configure($prefix);
        $config = config::get();

        $this->assertSame(
            'https://proctor.invalid/api/v2/integration/simple/moodle/sessions/abc/finish/',
            client::sdk_session_url($config, 'abc', 'finish')
        );
        $this->assertSame(
            'https://proctor.invalid/api/v2/integration/simple/moodle/sessions/abc/status/',
            client::sdk_session_url($config, 'abc', 'status')
        );
    }

    /**
     * Stored values that must all behave as "no prefix".
     *
     * @return array
     */
    public static function empty_prefix_provider(): array {
        return [
            'never set' => [null],
            'empty string' => [''],
            'spaces only' => ['  '],
            'a lone slash' => ['/'],
        ];
    }

    /**
     * With a prefix, learner pages move under /PREFIX and the API under /api/PREFIX/v2.
     */
    public function test_webapp_urls_with_a_prefix(): void {
        $this->configure('proctor');
        $client = new client();

        $this->assertSame(
            'https://proctor.invalid/api/proctor/v2/integration/simple/moodle/sessions/abc/finish/',
            $client->api_url('sessions', 'abc', 'finish')
        );
        $this->assertSame(
            'https://proctor.invalid/proctor/integration/simple/moodle/start/',
            $client->form_url('start')
        );
    }

    /**
     * With a prefix, the plugin's own SDK calls use it too.
     *
     * The session key is still encoded, as it was before the address was built in
     * one place.
     */
    public function test_sdk_urls_with_a_prefix(): void {
        $this->configure('proctor');
        $config = config::get();

        $this->assertSame(
            'https://proctor.invalid/api/proctor/v2/integration/simple/moodle/sessions/abc/finish/',
            client::sdk_session_url($config, 'abc', 'finish')
        );
        $this->assertSame(
            'https://proctor.invalid/api/proctor/v2/integration/simple/moodle/sessions/a%2Fb%20c/status/',
            client::sdk_session_url($config, 'a/b c', 'status')
        );
    }

    /**
     * The address handed to the browser SDK does not carry the prefix.
     *
     * Constructor matches registered origins exactly, so appending a path here
     * would be answered with a blank launch page. How the SDK should learn of a
     * prefix is not defined yet; until it is, this value must not change.
     */
    public function test_server_origin_ignores_the_prefix(): void {
        $this->configure('proctor');

        $this->assertSame('https://proctor.invalid', config::server_origin());
    }

    /**
     * A prefix written outside the settings form is reduced to the allowed characters.
     *
     * @dataProvider stored_prefix_provider
     * @param string $stored The value in the config row.
     * @param string $expected The prefix the plugin uses.
     */
    public function test_stored_prefix_is_normalised(string $stored, string $expected): void {
        $this->configure($stored);

        $this->assertSame($expected, config::path_prefix());
        $this->assertSame('/api/' . $expected . '/v2', config::api_root());
        $this->assertSame('/' . $expected, config::page_root());
    }

    /**
     * Stored prefixes and what each must read as.
     *
     * @return array
     */
    public static function stored_prefix_provider(): array {
        return [
            'as entered in the form' => ['proctor', 'proctor'],
            'hyphen and underscore' => ['proctor-1_eu', 'proctor-1_eu'],
            'surrounding slashes' => ['/proctor/', 'proctor'],
            'surrounding spaces' => [' proctor ', 'proctor'],
            'characters outside the rule' => ['pro?ctor#x', 'proctorx'],
        ];
    }
}
