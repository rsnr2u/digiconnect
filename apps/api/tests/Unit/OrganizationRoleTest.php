<?php

namespace Tests\Unit;

use App\Enums\OrganizationRole;
use PHPUnit\Framework\TestCase;

class OrganizationRoleTest extends TestCase
{
    public function test_roles_are_ordered_from_most_to_least_privileged(): void
    {
        $ordered = [
            OrganizationRole::Owner,
            OrganizationRole::Admin,
            OrganizationRole::Manager,
            OrganizationRole::Member,
            OrganizationRole::Viewer,
        ];

        for ($i = 0; $i < count($ordered) - 1; $i++) {
            $this->assertLessThan($ordered[$i + 1]->level(), $ordered[$i]->level());
        }
    }

    public function test_at_least_is_true_for_equal_or_more_privileged_roles(): void
    {
        $this->assertTrue(OrganizationRole::Owner->atLeast(OrganizationRole::Admin));
        $this->assertTrue(OrganizationRole::Admin->atLeast(OrganizationRole::Admin));
        $this->assertFalse(OrganizationRole::Member->atLeast(OrganizationRole::Admin));
    }

    public function test_values_returns_every_case_as_a_plain_string(): void
    {
        $this->assertSame(
            ['owner', 'admin', 'manager', 'member', 'viewer'],
            OrganizationRole::values()
        );
    }
}
