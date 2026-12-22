<?php

namespace Modules\RoleRewards\Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Badge\Entities\Badge;
use Modules\Badge\Entities\UserBadge;
use Modules\RoleRewards\Actions\DeleteRoleReward;
use Modules\RoleRewards\Entities\RoleReward;
use Modules\AgencyApp\Entities\UserHistoryReward;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#211: every writer in
 * Modules\RoleRewards\Helpers\UserRoleRewardHelper (giveRoleRewards, line 30
 * and 39) keys UserHistoryReward.receive_type as "Role:$roleId" — no slug.
 * revokeOneReward() (only reachable from DeleteRoleReward's admin action)
 * used to search "Role:$slug:$roleId" instead, which byte-for-byte never
 * matches a row any writer produces — a single-reward revoke silently
 * no-op'd: the admin action reported success and the reward stayed on the
 * user forever.
 *
 * The row this test seeds is built by hand in the REAL writer's shape
 * ("Role:$roleId", no slug) — not through giveRoleRewards() and not through
 * the fixed reader — so this test would still fail against the broken
 * reader even if giveRoleRewards() itself were ever changed later.
 */
class DeleteRoleRewardRevokesRealWriterFormatTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }
    }

    public function test_deleting_a_single_role_reward_revokes_it_from_every_holder(): void
    {
        $role = Role::findOrFail($this->adminRoleId('qa-b211-role-' . uniqid(), [
            'name' => 'QA-B211-ROLE',
        ]));

        $appUserId = (int) DB::table('users')->insertGetId([
            'name'           => 'qa-b211-u-' . uniqid(),
            'uid'           => random_int(10000000, 99999999),
            'is_super_admin' => 0,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        // A dashboard admin holding the role, linked to the app user — this
        // is what revokeSpecificRewardFromAllUsers() walks to find "everyone
        // who has this role" (mirrors RolePortalTraitDestroyFlushesAndRevokesTest).
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-b211-holder-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-B211-HOLDER',
            'type'       => 'employee',
            'app_id'     => $appUserId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id'    => $role->id,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $badgeId = (int) DB::table('badges')->insertGetId([
            'name'       => 'qa-b211-badge',
            'type'       => 'role',
            'priority'   => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The catalog row DeleteRoleReward's admin action targets.
        $roleRewardId = (int) DB::table('role_rewards')->insertGetId([
            'role_id'         => $role->id,
            'rewardable_id'   => $badgeId,
            'rewardable_type' => Badge::class,
            'type'            => 'badge',
            'expire'          => 0,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
        $roleReward = RoleReward::findOrFail($roleRewardId);

        // The already-granted reward, in the REAL writer's shape.
        $historyReward = UserHistoryReward::create([
            'user_id'         => $appUserId,
            'sub_type'        => 'roles',
            'receive_type'    => "Role:{$role->id}",
            'rewardable_id'   => $badgeId,
            'rewardable_type' => Badge::class,
            'extra'           => ['expire' => 0],
        ]);

        $userBadge = UserBadge::create([
            'user_id'      => $appUserId,
            'badge_id'     => $badgeId,
            'expire'       => 0,
            'receive_type' => "Role:{$role->id}",
        ]);

        (new DeleteRoleReward())->handle($roleReward);

        $this->assertNull(
            UserHistoryReward::find($historyReward->id),
            'the user history reward row must be revoked when its single role reward is deleted'
        );
        $this->assertNull(
            UserBadge::find($userBadge->id),
            'the actual badge grant must be removed from the user, not just the history row'
        );
        $this->assertNull(
            RoleReward::find($roleRewardId),
            'the catalog role reward row itself must still be deleted'
        );
    }
}
