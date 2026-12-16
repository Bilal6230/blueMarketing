<?php
namespace Tests\Feature;
use App\Support\Crm\RoleDashboards;
use Tests\TestCase;
final class CrmRoleDashboardsTest extends TestCase
{
    public function test_department_profiles_are_normalized(): void
    {
        self::assertSame(['sales','creative'],RoleDashboards::profiles([], 'Creative',false));
        self::assertSame(['sales','media_buyer'],RoleDashboards::profiles(['Media Buyer'],'',false));
        self::assertSame(['sales','operations'],RoleDashboards::profiles([], 'Operations',false));
    }
    public function test_management_is_not_granted_by_department_label(): void
    {
        self::assertSame(['sales'],RoleDashboards::profiles(['employee'],'Management',false));
        self::assertSame(array_keys(RoleDashboards::LABELS),RoleDashboards::profiles(['admin'],'',true));
    }
}
