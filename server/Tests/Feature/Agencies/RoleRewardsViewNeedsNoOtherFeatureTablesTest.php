<?php

declare(strict_types=1);

namespace Modules\RoleRewards\Tests\Feature\Agencies;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * RoleRewards is an add-on of agencies: its intermediate rewards view joins the items, VIP and badge tables, so on a server that
 * has none of those features the migration must leave the view alone instead of failing on a table that is not there (the later
 * v2 view, which joins none of them, is the one that stays).
 */
final class RoleRewardsViewNeedsNoOtherFeatureTablesTest extends TestCase
{
    private const MIGRATION = 'Modules/RoleRewards/Database/Migrations/2025_09_18_064777_add_marged_view_user_history_rewards_table.php';

    /** @return array<string, array{0: string}> */
    public static function missingTable(): array
    {
        return ['wares' => ['wares'], 'o_vips' => ['o_vips'], 'badges' => ['badges']];
    }

    /** @dataProvider missingTable */
    public function test_no_view_is_built_when_a_joined_table_is_missing(string $missing): void
    {
        $migration = require base_path(self::MIGRATION);

        Schema::shouldReceive('hasTable')->andReturnUsing(fn (string $table): bool => $table !== $missing);
        Schema::shouldReceive('hasColumn')->andReturn(true);
        DB::shouldReceive('statement')->never();

        $migration->up();

        $this->addToAssertionCount(1);
    }

    public function test_the_view_is_built_when_every_table_is_there(): void
    {
        $migration = require base_path(self::MIGRATION);

        Schema::shouldReceive('hasTable')->andReturn(true);
        Schema::shouldReceive('hasColumn')->with('badges', 'image')->andReturn(true);
        DB::shouldReceive('statement')->once()->withArgs(fn (string $sql): bool => str_contains($sql, 'LEFT JOIN wares'));

        $migration->up();

        $this->addToAssertionCount(1);
    }

    public function test_no_view_is_built_when_badges_is_still_the_old_shape_without_image(): void
    {
        $migration = require base_path(self::MIGRATION);

        Schema::shouldReceive('hasTable')->andReturn(true);
        Schema::shouldReceive('hasColumn')->with('badges', 'image')->andReturn(false);
        DB::shouldReceive('statement')->never();

        $migration->up();

        $this->addToAssertionCount(1);
    }

    public function test_the_guarded_column_is_the_one_the_view_reads(): void
    {
        $sql = '';
        $migration = require base_path(self::MIGRATION);

        Schema::shouldReceive('hasTable')->andReturn(true);
        Schema::shouldReceive('hasColumn')->with('badges', 'image')->andReturn(true);
        DB::shouldReceive('statement')->once()->withArgs(function (string $s) use (&$sql): bool {
            $sql = $s;

            return true;
        });

        $migration->up();

        $this->assertStringContainsString('b.image', $sql);
    }
}
