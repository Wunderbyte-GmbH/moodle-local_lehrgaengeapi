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
 * Decides the category of a newly created course.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\course;

/**
 * Decides the category of a newly created course: the category of its template, as long as
 * that lies in the tenant's category tree, otherwise the tenant category.
 * @package local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_category_resolver {
    /**
     * Category for a new course.
     *
     * @param int $tenantcategoryid Main category of the tenant.
     * @param \stdClass|null $template Template course the new course is built from.
     * @return int
     */
    public static function resolve(int $tenantcategoryid, ?\stdClass $template): int {
        if (!$template || empty($template->category)) {
            return $tenantcategoryid;
        }
        $category = \core_course_category::get((int)$template->category, IGNORE_MISSING, true);
        if (!$category) {
            return $tenantcategoryid;
        }
        // Path is "/<root>/.../<id>": the tenant category or one of its subfolders contains "/<tenant>/".
        if (str_contains($category->path . '/', '/' . $tenantcategoryid . '/')) {
            return (int)$category->id;
        }
        return $tenantcategoryid;
    }
}