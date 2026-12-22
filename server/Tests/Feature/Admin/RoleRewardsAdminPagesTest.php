<?php

namespace Modules\RoleRewards\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Appgo-test 2026-11-30 (Ayman): /admin/role-rewards/5/1 answered 500 (the show() of the controller called a detail() it never had), and the list
 * of a role printed the raw words "ware" and "Region" in an Arabic panel. The page opens, and the type badge and the role name are the words of the
 * language in force.
 */
class RoleRewardsAdminPagesTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private int $roleId;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::flush();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-rr-pages-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA role rewards pages', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');

        $this->roleId = $this->adminRoleId('qa-rr-pages-' . uniqid(), ['name' => 'Region']);
    }

    private function reward(string $type, string $rewardableType): int
    {
        return (int) DB::table('role_rewards')->insertGetId([
            'role_id' => $this->roleId, 'rewardable_id' => 0, 'rewardable_type' => $rewardableType, 'type' => $type, 'expire' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_page_of_one_reward_opens_and_does_not_answer_500(): void
    {
        $id = $this->reward('vip', \App\Support\Rewards\PrizeKinds::of('vip')->modelClass());

        $this->get("/admin/role-rewards/{$this->roleId}/{$id}")->assertOk();
    }

    public function test_the_page_of_one_reward_shows_the_reward_and_its_title_in_arabic(): void
    {
        $id = $this->reward('vip', \App\Support\Rewards\PrizeKinds::of('vip')->modelClass());

        $html = $this->withHeaders(['X-Locale' => 'ar'])->get("/admin/role-rewards/{$this->roleId}/{$id}")->assertOk()->getContent();

        $this->assertStringContainsString('هدايا القواعد', $html, 'the title of the page is in Arabic');
        $this->assertStringContainsString('المنطقة', $html, 'the role of the reward');
        $this->assertStringContainsString('عضوية مميزة', $html, 'the type of the reward');
        $this->assertStringContainsString('الانتهاء', $html, 'the label of the expiry field');
    }

    /**
     * An Ajax request without X-PJAX: the refusal of a missing permission is an abort(403), not the exit() of a Pjax page that kills phpunit.
     */
    public function test_a_user_without_the_permission_to_show_a_reward_is_refused_with_403(): void
    {
        $id = $this->reward('vip', \App\Support\Rewards\PrizeKinds::of('vip')->modelClass());
        $userId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-rr-noperm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA no permission', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('qa-rr-noperm-' . uniqid()), 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($userId), 'admin');

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get("/admin/role-rewards/{$this->roleId}/{$id}")->assertForbidden();
    }

    public function test_the_page_of_a_reward_of_another_role_is_404(): void
    {
        $id = $this->reward('vip', \App\Support\Rewards\PrizeKinds::of('vip')->modelClass());
        $other = $this->adminRoleId('qa-rr-other-' . uniqid(), ['name' => 'Country']);

        $this->get("/admin/role-rewards/{$other}/{$id}")->assertNotFound();
    }

    public function test_the_list_in_arabic_has_the_role_and_the_type_in_arabic(): void
    {
        $this->reward('ware', \Modules\Mall\Contracts\WareCatalog::REWARDABLE_TYPE);
        $this->reward('vip', \App\Support\Rewards\PrizeKinds::of('vip')->modelClass());

        $html = $this->withHeaders(['X-Locale' => 'ar'])->get("/admin/role-rewards/{$this->roleId}")->assertOk()->getContent();

        $this->assertStringContainsString('المنطقة', $html, 'the role name is in Arabic');
        $this->assertStringContainsString('سلعة', $html, 'the ware badge is in Arabic');
        $this->assertDoesNotMatchRegularExpression('/>\s*ware\s*</', $html, 'a raw "ware" badge');
        $this->assertDoesNotMatchRegularExpression('/-:-\s*Region\b/', $html, 'a raw "Region" in the header');
        $this->assertStringNotContainsString('-:-', $html, 'the header separator is ": ", not "-:-"');
        $this->assertMatchesRegularExpression('/الدور:\s*المنطقة/u', $html, 'the header reads Role: Region in Arabic');
    }

    public function test_the_list_shows_the_png_of_a_ware_and_its_arabic_name_not_the_animation_and_the_raw_name(): void
    {
        $wareId = $this->animatedWare();
        DB::table('role_rewards')->insert([
            'role_id' => $this->roleId, 'rewardable_id' => $wareId, 'rewardable_type' => \Modules\Mall\Contracts\WareCatalog::REWARDABLE_TYPE,
            'type' => 'ware', 'expire' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ware = DB::table('wares')->where('id', $wareId)->first();

        $ar = $this->withHeaders(['X-Locale' => 'ar'])->get("/admin/role-rewards/{$this->roleId}")->assertOk()->getContent();
        $this->assertStringContainsString('ممشى النافورة QA', $ar, 'the name in the language of the panel');
        $this->assertStringNotContainsString('Fountain Walk QA', $ar, 'the raw name');
        $this->assertStringContainsString($ware->show_img, $ar, 'the png');
        $this->assertStringNotContainsString($ware->img2, $ar, 'the .svga animation, which an <img> does not draw');

        $en = $this->withHeaders(['X-Locale' => 'en'])->get("/admin/role-rewards/{$this->roleId}")->assertOk()->getContent();
        $this->assertStringContainsString('Fountain Walk QA', $en);
    }

    public function test_the_list_in_english_keeps_the_english_words(): void
    {
        $this->reward('ware', \Modules\Mall\Contracts\WareCatalog::REWARDABLE_TYPE);

        $html = $this->withHeaders(['X-Locale' => 'en'])->get("/admin/role-rewards/{$this->roleId}")->assertOk()->getContent();

        $this->assertStringContainsString('Region', $html);
        $this->assertStringContainsString('ware', $html);
    }
    /** a ware whose name has an Arabic translation and whose animation (.svga) a <img> cannot draw: the grid shows the png and the Arabic name */
    private function animatedWare(): int
    {
        $id = (int) DB::table('wares')->insertGetId([
            'name' => 'Fountain Walk QA', 'img2' => 'qa/anim-' . uniqid() . '.svga', 'show_img' => 'qa/pic-' . uniqid() . '.png',
            'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 7, 'num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = \App\Support\I18n\ContentKeys::ensure('wares', $id, 'name', 'Fountain Walk QA');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'ar', 'text' => 'ممشى النافورة QA',
            'origin' => 2, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
    public function test_a_badge_with_only_a_default_picture_is_drawn_on_the_arabic_panel_and_an_animated_one_by_its_still(): void
    {
        $plain = $this->badgeWithImages(['default' => ['qa/badge-default-plain.png', 'image', null]]);
        $animated = $this->badgeWithImages(['default' => ['qa/badge-anim.svga', 'svga', 'qa/badge-still.png']]);
        foreach ([$plain, $animated] as $badge) {
            DB::table('role_rewards')->insert([
                'role_id' => $this->roleId, 'rewardable_id' => $badge, 'rewardable_type' => \Modules\Badge\Entities\Badge::class,
                'type' => 'badge', 'expire' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $html = $this->withHeaders(['X-Locale' => 'ar'])->get("/admin/role-rewards/{$this->roleId}")->assertOk()->getContent();

        $this->assertStringContainsString('badge-default-plain.png', $html, 'the badge has only a default picture: it is the one shown');
        $this->assertStringContainsString('badge-still.png', $html, 'an animated badge shows its still');
        $this->assertStringNotContainsString('badge-anim.svga', $html, 'an <img> does not draw the animation');
    }
    /** a badge whose pictures sit in badge_images: [language => [image, image_type, show_image]] (no row for the language of the panel) */
    private function badgeWithImages(array $rows): int
    {
        $id = (int) DB::table('badges')->insertGetId(['name' => 'qa-badge-' . uniqid(), 'type' => 'role', 'priority' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($rows as $language => [$image, $type, $still]) {
            DB::table('badge_images')->insert([
                'badge_id' => $id, 'language' => $language, 'image' => $image, 'show_image' => $still, 'image_type' => $type,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }
}
