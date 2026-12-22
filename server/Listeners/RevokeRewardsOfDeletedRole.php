<?php

namespace Modules\RoleRewards\Listeners;

use App\Events\Admin\AdminRoleDeleting;
use Modules\RoleRewards\Helpers\UserRoleRewardHelper;

/** The rewards a deleted role gave to its holders are taken back (the DeleteRole action used to do it inline). */
final class RevokeRewardsOfDeletedRole
{
    public function handle(AdminRoleDeleting $event): void
    {
        UserRoleRewardHelper::revokeRewardsFromAllUsersForRole($event->roleId, $event->slug);
    }
}
