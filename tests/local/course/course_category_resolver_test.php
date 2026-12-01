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
 * Tests for course_category_resolver.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_lehrgaengeapi\local\course;

/**
 * Tests for course_category_resolver: a new course goes into the category of its template,
 * as long as that category belongs to the tenant.
 *
 * @package   local_lehrgaengeapi
 * @copyright 2026 Wunderbyte GmbH
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_category_resolver_test extends \advanced_testcase {
    /** @var int Tenant main category. */
    private int $tenant;

    /** @var int Subfolder below the tenant category. */
    private int $subfolder;

    /** @var int Folder of another tenant / global templates. */
    private int $foreign;

    /**
     * Tenant category with a nested subfolder, and a category outside the tenant.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $generator = $this->getDataGenerator();
        $this->tenant = (int)$generator->create_category(['name' => 'FD'])->id;
        $middle = (int)$generator->create_category(['name' => 'Grundausbildung', 'parent' => $this->tenant])->id;
        $this->subfolder = (int)$generator->create_category(['name' => 'Atemschutz', 'parent' => $middle])->id;
        $this->foreign = (int)$generator->create_category(['name' => 'Vorlagen'])->id;
    }

    /**
     * A template in a (nested) subfolder of the tenant puts the new course into that subfolder.
     *
     * @covers \local_lehrgaengeapi\local\course\course_category_resolver::resolve
     */
    public function test_template_in_tenant_subfolder_wins(): void {
        $template = $this->getDataGenerator()->create_course(['category' => $this->subfolder]);
        $this->assertSame($this->subfolder, course_category_resolver::resolve($this->tenant, $template));
    }

    /**
     * A template directly in the tenant category keeps the tenant category.
     *
     * @covers \local_lehrgaengeapi\local\course\course_category_resolver::resolve
     */
    public function test_template_in_tenant_category(): void {
        $template = $this->getDataGenerator()->create_course(['category' => $this->tenant]);
        $this->assertSame($this->tenant, course_category_resolver::resolve($this->tenant, $template));
    }

    /**
     * A template outside the tenant (global template, HLFS master course) does not pull
     * the course out of the tenant.
     *
     * @covers \local_lehrgaengeapi\local\course\course_category_resolver::resolve
     */
    public function test_template_outside_tenant_keeps_tenant_category(): void {
        $template = $this->getDataGenerator()->create_course(['category' => $this->foreign]);
        $this->assertSame($this->tenant, course_category_resolver::resolve($this->tenant, $template));
    }

    /**
     * Without a template, or with a template whose category is gone, the tenant category is used.
     *
     * @covers \local_lehrgaengeapi\local\course\course_category_resolver::resolve
     */
    public function test_no_template_or_missing_category(): void {
        $this->assertSame($this->tenant, course_category_resolver::resolve($this->tenant, null));
        $this->assertSame($this->tenant, course_category_resolver::resolve($this->tenant, (object)['category' => 999999]));
    }
}
