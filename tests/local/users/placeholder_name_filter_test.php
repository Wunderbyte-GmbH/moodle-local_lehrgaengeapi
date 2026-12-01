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
 * Tests for placeholder_name_filter.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\users;

/**
 * Tests for placeholder_name_filter: external placeholder participants (e.g. "1xNN") are not imported.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class placeholder_name_filter_test extends \advanced_testcase {
    /**
     * Names from the live data that are placeholders, and real names that must stay.
     *
     * @return array
     */
    public static function name_provider(): array {
        return [
            '1xNN' => ['1xNN', '1xNN', true],
            '12xNN' => ['12xNN', '12xNN', true],
            'spaces' => ['1 x NN', '1 x NN', true],
            'two' => ['2 x NN', '2 x NN', true],
            'lower case' => ['3xnn', 'Muster', true],
            'only last name' => ['Anna', '4xNN', true],
            'no letters' => ['?', '!', true],
            'no letters double' => ['??', '!!', true],
            'real name' => ['Anna', 'Muster', false],
            'umlaut' => ['Jörg', 'Öztürk', false],
            'name with NN inside' => ['Nanni', 'Nnamdi', false],
            'double name' => ['Anna-Lena', 'Muster-Meier', false],
            'empty first name stays' => ['', 'Muster', false],
            'both empty stay' => ['', '', false],
        ];
    }

    /**
     * With the default patterns placeholders are recognised, real names are not.
     *
     * @dataProvider name_provider
     * @covers \local_lehrgaengeapi\local\users\placeholder_name_filter::is_placeholder
     * @param string $vorname
     * @param string $nachname
     * @param bool $expected
     */
    public function test_default_patterns(string $vorname, string $nachname, bool $expected): void {
        $this->resetAfterTest(true);
        unset_config('skipnamepatterns', 'local_lehrgaengeapi');

        $this->assertSame($expected, placeholder_name_filter::is_placeholder(['vorname' => $vorname, 'nachname' => $nachname]));
    }

    /**
     * The patterns come from the setting, one regex per line; empty lines are ignored.
     *
     * @covers \local_lehrgaengeapi\local\users\placeholder_name_filter::is_placeholder
     */
    public function test_patterns_come_from_the_setting(): void {
        $this->resetAfterTest(true);
        set_config('skipnamepatterns', "\n/^Test$/\n\n", 'local_lehrgaengeapi');

        $this->assertTrue(placeholder_name_filter::is_placeholder(['vorname' => 'Test', 'nachname' => 'Muster']));
        $this->assertFalse(placeholder_name_filter::is_placeholder(['vorname' => '1xNN', 'nachname' => '1xNN']));
    }

    /**
     * An empty setting switches the filter off; an invalid regex is ignored instead of breaking the import.
     *
     * @covers \local_lehrgaengeapi\local\users\placeholder_name_filter::is_placeholder
     */
    public function test_empty_setting_and_invalid_regex(): void {
        $this->resetAfterTest(true);
        set_config('skipnamepatterns', '', 'local_lehrgaengeapi');
        $this->assertFalse(placeholder_name_filter::is_placeholder(['vorname' => '1xNN', 'nachname' => '1xNN']));

        set_config('skipnamepatterns', "/[unclosed\n/^\\d+\\s*x\\s*NN$/i", 'local_lehrgaengeapi');
        $this->assertTrue(placeholder_name_filter::is_placeholder(['vorname' => '1xNN', 'nachname' => 'X']));
    }
}
