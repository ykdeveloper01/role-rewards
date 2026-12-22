<?php

namespace Modules\RoleRewards\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\UserHistoryReward;
use Modules\Badge\Entities\Badge;
use Modules\Badge\Entities\UserBadge;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #1340: the routes are role-rewards/{role_id}/{id} and the controller call is positional, so the `$id` of destroy() was the ROLE's: the DELETE
 * of a reward removed the reward whose id equalled the role's id (another role's reward, or none) and left the one on the page. edit and update
 * took the reward off the route but without the role, so any role's URL opened and saved any role's reward.
 */
class RoleRewardsRoutesStayInTheirRoleTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private int $roleId;

    private int $otherRoleId;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::flush();
        $this->actingAs($this->adminUser($this->adminRoleId('administrator')), 'admin');

        $this->roleId = $this->adminRoleId('qa-1340-a-' . uniqid(), ['name' => 'QA 1340 A']);
        $this->otherRoleId = $this->adminRoleId('qa-1340-b-' . uniqid(), ['name' => 'QA 1340 B']);
    }

    private function adminUser(int $roleId): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-1340-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 1340', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function reward(int $roleId, ?int $id = null): int
    {
        $row = [
            'role_id' => $roleId, 'rewardable_id' => 0, 'rewardable_type' => \App\Support\Rewards\PrizeKinds::of('vip')->modelClass(),
            'type' => 'vip', 'expire' => 1, 'created_at' => now(), 'updated_at' => now(),
        ];
        if ($id !== null) {
            DB::table('role_rewards')->where('id', $id)->delete();
            $row['id'] = $id;
        }

        return (int) DB::table('role_rewards')->insertGetId($row);
    }

    public function test_delete_removes_the_reward_of_the_url_and_not_the_one_whose_id_is_the_roles(): void
    {
        $bystander = $this->reward($this->otherRoleId, $this->roleId);
        $mine = $this->reward($this->roleId);
        $this->assertSame($this->roleId, $bystander, 'the bystander has the role id as its own id');

        $this->withHeaders(self::AJAX)->deleteJson("/admin/role-rewards/{$this->roleId}/{$mine}")->assertOk();

        $this->assertDatabaseMissing('role_rewards', ['id' => $mine]);
        $this->assertDatabaseHas('role_rewards', ['id' => $bystander]);
    }

    public function test_delete_of_a_reward_under_another_roles_url_is_a_404_and_removes_nothing(): void
    {
        $theirs = $this->reward($this->otherRoleId);

        $this->withHeaders(self::AJAX)->deleteJson("/admin/role-rewards/{$this->roleId}/{$theirs}")->assertNotFound();

        $this->assertDatabaseHas('role_rewards', ['id' => $theirs]);
    }

    public function test_delete_takes_the_reward_back_from_the_holders_of_the_role(): void
    {
        $appUserId = (int) DB::table('users')->insertGetId([
            'name' => 'qa-1340-u-' . uniqid(), 'uid' => random_int(10000000, 99999999), 'is_super_admin' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $holderId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-1340-holder-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 1340 holder', 'type' => 'employee',
            'app_id' => $appUserId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->roleId, 'user_id' => $holderId, 'created_at' => now(), 'updated_at' => now()]);
        $badgeId = (int) DB::table('badges')->insertGetId(['name' => 'qa-1340-badge', 'type' => 'role', 'priority' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mine = (int) DB::table('role_rewards')->insertGetId([
            'role_id' => $this->roleId, 'rewardable_id' => $badgeId, 'rewardable_type' => Badge::class, 'type' => 'badge', 'expire' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $history = UserHistoryReward::create([
            'user_id' => $appUserId, 'sub_type' => 'roles', 'receive_type' => "Role:{$this->roleId}",
            'rewardable_id' => $badgeId, 'rewardable_type' => Badge::class, 'extra' => ['expire' => 0],
        ]);
        $held = UserBadge::create(['user_id' => $appUserId, 'badge_id' => $badgeId, 'expire' => 0, 'receive_type' => "Role:{$this->roleId}"]);

        $this->withHeaders(self::AJAX)->deleteJson("/admin/role-rewards/{$this->roleId}/{$mine}")->assertOk();

        $this->assertNull(UserHistoryReward::find($history->id), 'the history row of the holder');
        $this->assertNull(UserBadge::find($held->id), 'the badge the holder was given');
        $this->assertDatabaseMissing('role_rewards', ['id' => $mine]);
    }

    public function test_a_user_without_the_delete_permission_is_refused_and_nothing_is_removed(): void
    {
        $mine = $this->reward($this->roleId);
        $this->actingAs($this->adminUser($this->adminRoleId('qa-1340-noperm-' . uniqid())), 'admin');

        $this->withHeaders(self::AJAX)->deleteJson("/admin/role-rewards/{$this->roleId}/{$mine}")->assertForbidden();

        $this->assertDatabaseHas('role_rewards', ['id' => $mine]);
    }

    public function test_the_edit_page_opens_for_the_reward_of_its_role_and_is_a_404_for_another_roles(): void
    {
        $mine = $this->reward($this->roleId);
        $theirs = $this->reward($this->otherRoleId);

        $this->get("/admin/role-rewards/{$this->roleId}/{$mine}/edit")->assertOk();
        $this->get("/admin/role-rewards/{$this->roleId}/{$theirs}/edit")->assertNotFound();
    }

    public function test_a_save_under_another_roles_url_is_a_404_and_changes_nothing(): void
    {
        $theirs = $this->reward($this->otherRoleId);

        $this->withHeaders(self::AJAX)->putJson("/admin/role-rewards/{$this->roleId}/{$theirs}", ['expire' => 9])->assertNotFound();

        $this->assertDatabaseHas('role_rewards', ['id' => $theirs, 'role_id' => $this->otherRoleId, 'expire' => 1]);
    }

    public function test_a_save_does_not_move_the_reward_to_another_role_by_a_role_id_in_the_body(): void
    {
        $mine = $this->reward($this->roleId);

        $this->withHeaders(self::AJAX)->putJson("/admin/role-rewards/{$this->roleId}/{$mine}", ['expire' => 3, 'role_id' => $this->otherRoleId]);

        $this->assertDatabaseHas('role_rewards', ['id' => $mine, 'role_id' => $this->roleId]);
    }
}
