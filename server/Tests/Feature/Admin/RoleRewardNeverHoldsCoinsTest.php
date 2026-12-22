<?php

namespace Modules\RoleRewards\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * #682 (owner decision 2026-10-07): the reward of a position (a role of the dashboard) is a VIP, a store product, a badge or an
 * achievement - never coins. The form does not offer coins; the server refuses a request that names them by hand.
 */
class RoleRewardNeverHoldsCoinsTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    private int $roleId;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::flush();
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-682r-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 682 roles', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');

        $this->roleId = $this->adminRoleId('qa-682-' . uniqid(), ['name' => 'QA 682 ' . uniqid()]);
    }

    private function rows(): int
    {
        return DB::table('role_rewards')->where('role_id', $this->roleId)->count();
    }

    public static function notAllowed(): array
    {
        return ['coin' => ['coin'], 'coins' => ['coins']];
    }

    #[DataProvider('notAllowed')]
    public function test_a_coin_reward_for_a_position_is_refused_with_422_in_words(string $type): void
    {
        $response = $this->postJson("/admin/role-rewards/{$this->roleId}", ['role_id' => $this->roleId, 'type' => $type, 'rewardable_id' => 500, 'expire' => 1]);

        $response->assertStatus(422);
        $this->assertSame(__('Coins are in event rewards only'), $response->json('errors.type.0'));
        $this->assertSame(0, $this->rows());
    }

    public function test_a_type_outside_the_list_is_refused_too(): void
    {
        $this->postJson("/admin/role-rewards/{$this->roleId}", ['role_id' => $this->roleId, 'type' => 'diamonds', 'rewardable_id' => 5, 'expire' => 1])->assertStatus(422);
        $this->assertSame(0, $this->rows());
    }

    public function test_the_create_form_offers_no_coin(): void
    {
        $html = $this->get("/admin/role-rewards/{$this->roleId}/create")->assertOk()->getContent();

        $this->assertStringNotContainsString('value="coin', $html);
        $this->assertStringContainsString('value="vip"', $html);
    }

    public function test_a_vip_reward_for_a_position_is_still_saved(): void
    {
        $vip = $this->fillRow('o_vips', ['name' => 'QA-682-VIP']);

        $this->post("/admin/role-rewards/{$this->roleId}", ['role_id' => $this->roleId, 'type' => 'vip', 'rewardable_id2' => $vip, 'expire' => 3]);

        $this->assertSame(1, $this->rows());
        $this->assertSame('vip', DB::table('role_rewards')->where('role_id', $this->roleId)->value('type'));
    }
}
