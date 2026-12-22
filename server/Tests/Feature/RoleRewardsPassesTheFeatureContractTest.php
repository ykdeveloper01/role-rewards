<?php

declare(strict_types=1);

namespace Modules\RoleRewards\Tests\Feature;

use App\Features\FeatureContract;
use App\Features\FeatureRegistry;
use Tests\TestCase;

/**
 * The feature is signed only while it passes the contract of a feature (feature:contract role_rewards): no style or script written by PHP on its
 * screens (the kit draws them, and the confirmation of a form is the kit's data-confirm), and its name and description in English and Arabic.
 * This reads the contract the way the command does (as HostLevelPassesTheFeatureContractTest), so a gap that comes back fails here first.
 */
final class RoleRewardsPassesTheFeatureContractTest extends TestCase
{
    public function test_no_required_item_of_the_contract_has_a_gap(): void
    {
        $contract = new FeatureContract(base_path('Modules'), base_path());

        $this->assertSame([], $contract->violations('RoleRewards'));
    }

    /** @return array<string,array{0:string,1:string}> */
    public static function languages(): array
    {
        return ['English' => ['en', 'Role rewards'], 'Arabic' => ['ar', 'مكافآت الأدوار']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('languages')]
    public function test_the_panel_lists_the_feature_by_its_name_and_not_by_its_slug(string $locale, string $name): void
    {
        app()->setLocale($locale);
        $manifest = json_decode((string) file_get_contents(base_path('Modules/RoleRewards/feature.json')), true);

        $this->assertSame($name, FeatureRegistry::displayName($manifest, 'role_rewards'));
        $this->assertNotSame($manifest['description']['key'], trans($manifest['description']['key']), 'the description is read as text, not as its key');
    }
}
