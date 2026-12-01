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
 * Recognises placeholder participants that must not be imported.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\users;

/**
 * Recognises placeholder participants (e.g. "1xNN" or names without letters) by their name.
 *
 * The patterns come from the setting skipnamepatterns, one regex per line, and are checked
 * against the first and the last name. An empty setting switches the filter off.
 * @package local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class placeholder_name_filter {
    /** @var string Patterns used while the setting was never saved: "<number> x NN" and names without letters. */
    public const DEFAULT_PATTERNS = "/^\\d+\\s*x\\s*NN$/i\n/^[^\\p{L}]+$/u";

    /**
     * Whether the participant is a placeholder: its first or last name matches one of the patterns.
     *
     * @param array $participant Participant payload with vorname/nachname.
     * @return bool
     */
    public static function is_placeholder(array $participant): bool {
        $names = array_filter([
            trim((string)($participant['vorname'] ?? '')),
            trim((string)($participant['nachname'] ?? '')),
        ], 'strlen');

        foreach (self::patterns() as $pattern) {
            foreach ($names as $name) {
                // An invalid pattern returns false and is ignored instead of breaking the import.
                if (@preg_match($pattern, $name) === 1) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Configured patterns, one per line.
     *
     * @return string[]
     */
    private static function patterns(): array {
        $configured = get_config('local_lehrgaengeapi', 'skipnamepatterns');
        if ($configured === false) {
            $configured = self::DEFAULT_PATTERNS;
        }
        return array_values(array_filter(array_map('trim', explode("\n", (string)$configured)), 'strlen'));
    }
}