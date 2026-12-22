<?php

namespace Modules\RoleRewards\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\UserHistoryReward;
use Modules\Badge\Entities\Badge;
use Modules\Badge\Entities\UserBadge;
use Modules\RoleRewards\Helpers\UserRoleRewardHelper;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Custom achievements were removed (Achievement 3.0.0, owner decision 2026-11-11), and with them the Modules\Achievement\Events classes.
 * A role reward row of type 'achievement' that is still in role_rewards used to reach `new AchievementGranted(...)` - a fatal on
 * the admin's save. Such a row is now skipped with a log line, its data stays, and the other rewards of the same role are still granted.
 */
class AchievementRoleRewardRowIsSkippedTest extends TestCase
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

    private array $callsBefore = [];

    protected function tearDown(): void
    {
        $p = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $p->setValue(null, $this->callsBefore);

        parent::tearDown();
    }

    /** what Achievement 2.x answered: the target of an old row exists, so it passed the existence check and reached the removed events */
    private function achievementTargetsExistAsBefore(): void
    {
        $p = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $this->callsBefore = $p->getValue();
        $calls = $this->callsBefore;
        $calls['medals.find'] = ['owner' => 'qa-ach-skip', 'fn' => fn () => (object) ['id' => 987654]];
        $calls['medals.custom_class'] = ['owner' => 'qa-ach-skip', 'fn' => fn () => 'Modules\Achievement\Entities\CustomAchievement'];
        $p->setValue(null, $calls);
        \App\Support\FeatureSwitch::class;
    }

    private function seedRoleWithAchievementRowFirstThenBadge(): array
    {
        $role = \App\Models\Role::findOrFail($this->adminRoleId('qa-ach-skip-' . uniqid(), ['name' => 'QA-ACH-SKIP']));
        $user = User::factory()->create();

        $badgeId = (int) DB::table('badges')->insertGetId([
            'name' => 'qa-ach-skip-badge', 'type' => 'role', 'priority' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // the old row first (lower id), in the shape the removed form wrote; its target no longer exists anywhere
        $achievementRowId = (int) DB::table('role_rewards')->insertGetId([
            'role_id' => $role->id, 'rewardable_id' => 987654, 'rewardable_type' => 'Modules\Achievement\Entities\CustomAchievement',
            'type' => 'achievement', 'expire' => 7, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('role_rewards')->insert([
            'role_id' => $role->id, 'rewardable_id' => $badgeId, 'rewardable_type' => Badge::class,
            'type' => 'badge', 'expire' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$role, $user, $badgeId, $achievementRowId];
    }

    public function test_an_old_achievement_row_does_not_fatal_and_the_other_rewards_of_the_role_are_granted(): void
    {
        $this->achievementTargetsExistAsBefore();
        [$role, $user, $badgeId, $achievementRowId] = $this->seedRoleWithAchievementRowFirstThenBadge();

        \Illuminate\Support\Facades\Log::spy();

        UserRoleRewardHelper::giveRoleRewards($user, $role->id);

        // production runs with LOG_LEVEL=error: the skip has to be written at error level or it is never seen
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains((string) $message, 'custom achievements no longer exist'))->once();

        $this->assertTrue(
            UserBadge::where('user_id', $user->id)->where('badge_id', $badgeId)->where('receive_type', "Role:{$role->id}")->exists(),
            'the badge reward after the achievement row must still be granted'
        );
        $this->assertFalse(
            UserHistoryReward::where('user_id', $user->id)->where('receive_type', "Role:{$role->id}")->where('rewardable_id', 987654)->exists(),
            'the achievement row must not be recorded as given'
        );
        $this->assertTrue(DB::table('role_rewards')->where('id', $achievementRowId)->exists(), 'the old row is data: it is skipped, never deleted');
    }

    public function test_revoking_a_role_does_not_fatal_on_an_old_achievement_history_row(): void
    {
        $this->achievementTargetsExistAsBefore();
        [$role, $user] = $this->seedRoleWithAchievementRowFirstThenBadge();

        DB::table('user_history_rewards')->insert([
            'user_id' => $user->id, 'sub_type' => 'roles', 'receive_type' => "Role:{$role->id}",
            'rewardable_id' => 987654, 'rewardable_type' => 'Modules\Achievement\Entities\CustomAchievement',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        UserRoleRewardHelper::revokeRoleRewards($user, $role->id);

        $this->assertSame(0, UserHistoryReward::where('user_id', $user->id)->where('receive_type', "Role:{$role->id}")->count());
    }
}
