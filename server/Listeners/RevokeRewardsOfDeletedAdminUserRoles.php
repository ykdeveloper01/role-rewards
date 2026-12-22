<?php

namespace Modules\RoleRewards\Listeners;

use App\Events\Admin\AdminUserDeleting;
use Modules\RoleRewards\Helpers\UserRoleRewardHelper;

/** The rewards the deleted dashboard account's roles gave to app users are taken back (the DeleteUser action used to do it inline). */
final class RevokeRewardsOfDeletedAdminUserRoles
{
    public function handle(AdminUserDeleting $event): void
    {
        foreach ($event->roles as $role) {
            UserRoleRewardHelper::revokeRewardsFromAllUsersForRole($role['id'], $role['slug']);
        }
    }
}
