<?php

namespace Modules\RoleRewards\Helpers;

use Carbon\Carbon;
use App\Models\User;
use App\Helpers\Common;
use App\Helpers\UserCommon;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\RoleRewards\Entities\RoleReward;
use Modules\AgencyApp\Entities\UserHistoryReward;

class UserRoleRewardHelper
{


    public static function giveRoleRewards(User $user, int $roleId, $slug = null): void
    {
        $rewards = RoleReward::where('role_id', $roleId)->get();

        foreach ($rewards as $reward) {
            $exists = UserHistoryReward::where([
                'user_id'         => $user->id,
                'receive_type'    => "Role:$roleId",
                'rewardable_id'   => $reward->rewardable_id,
                'rewardable_type' => $reward->rewardable_type,
            ])->where('is_deleted', 0)->exists();

            if ($exists) {
                continue;
            }

            // custom achievements were removed (Achievement 3.0.0, owner decision 2026-11-11): an old 'achievement' row is skipped, never granted.
            // Its row stays as data; the other rewards of the role are still granted.
            if ($reward->type === 'achievement') {
                \Log::error('UserRoleRewardHelper: role reward skipped, custom achievements no longer exist', ['role_id' => $roleId, 'reward_id' => $reward->id]);

                continue;
            }

            // a vip, ware or badge that no longer exists is not granted: it used to reach addVipToUser()/addEvintsWareToUser() as
            // null (a 500 on the admin's save) or be recorded as given with nothing behind it. The other rewards of the role still are.
            if (!self::targetExists($reward)) {
                \Log::warning('UserRoleRewardHelper: role reward skipped, its target is gone', ['role_id' => $roleId, 'reward_id' => $reward->id, 'type' => $reward->type, 'target' => $reward->rewardable_id]);

                continue;
            }

            // voice-room/meow-live-backend#305: two requests landing at the
            // same instant (a real scenario - AdminUserController's form
            // `saving` AND `saved` hooks both call giveRoleRewards() for the
            // same role on one admin save, and nothing stops two admins
            // saving the same user concurrently) can each see the exists()
            // check above as false before either has committed. The unique
            // index on user_history_rewards (uniq_user_rewards) is the real
            // guard against a double grant - it cannot let both inserts
            // succeed - but before this fix nothing caught the loser's
            // collision, so it crashed the whole request instead of quietly
            // recognizing the reward as already granted. Same idiom as
            // Modules/Milestones/Helpers/MilestoneHelper.php's
            // claimCoinPayout().
            try {
                UserHistoryReward::create([
                    'user_id'         => $user->id,
                    'sub_type'         => 'roles',
                    'receive_type'    => "Role:$roleId",
                    'rewardable_id'   => $reward->rewardable_id,
                    'rewardable_type' => $reward->rewardable_type,
                    'extra'           => ['expire' => $reward->expire],
                ]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            self::applyReward($user, $reward, "Role:$roleId");
        }
    }


    protected static function targetExists($reward): bool
    {
        return match ($reward->type) {
            'vip' => \App\Support\Rewards\PrizeKinds::of('vip')->findModel((int) $reward->rewardable_id) !== null,
            'ware' => app(\Modules\Mall\Contracts\WareCatalog::class)->exists($reward->rewardable_id),
            'badge' => \App\Support\FeatureCalls::call('badges.exists', false, $reward->rewardable_id),
            default => false,
        };
    }

    public static function revokeRoleRewards(User $user, int $roleId, $slug = null): void
    {
        $rewards = UserHistoryReward::where('user_id', $user->id)
            ->where('receive_type', "Role:$roleId")
            ->get();

        foreach ($rewards as $reward) {
            self::removeReward($user, $reward);
            $reward->update([
                'is_deleted' => 1
            ]);
            $reward->delete();
        }
    }




    public static function revoke(User $user, string $receiveType): void
    {
        $rewards = UserHistoryReward::where('user_id', $user->id)
            ->where('receive_type', $receiveType)
            ->get();

        foreach ($rewards as $reward) {
            self::removeReward($user, $reward);
            $reward->delete();
        }
    }


    protected static function applyReward(User $user, $reward, $receiveType): void
    {
        if ($reward->type === "vip") {
            $vip = \App\Support\Rewards\PrizeKinds::of('vip')->findModel((int) $reward->rewardable_id);
            if ($vip) {
                \App\Support\Rewards\PrizeKinds::of('vip')->grant($user, $vip, $reward->expire, null, $receiveType);
            }
        } elseif ($reward->type === "ware") {
            $ware = app(\Modules\Mall\Contracts\WareCatalog::class)->find($reward->rewardable_id);
            app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $ware, $reward->expire, null, $receiveType);
        } elseif ($reward->type === "badge") {
            \App\Support\FeatureCalls::call('badge.grant', \App\Services\Rewards\GrantOutcome::skipped(\App\Services\Rewards\SkipReason::FeatureClosed), $user->id, $reward->rewardable_id, $reward->expire, $receiveType);
        }
    }


    protected static function removeReward(User $user, UserHistoryReward $reward): void
    {
        if ($reward->rewardable_type === self::mapTypeToModel('vip')) {
            \App\Support\Rewards\PrizeKinds::of('vip')->revoke($user, $reward->rewardable_id, $reward->receive_type);
        } elseif ($reward->rewardable_type === self::mapTypeToModel('ware')) {
            app(\Modules\Mall\Support\Packs\PackGrant::class)->removeEventsWareFromUser($user, $reward->rewardable_id, $reward->receive_type, app(\Modules\Mall\Contracts\WareCatalog::class)->valueOf($reward->rewardable_id, 'type'));
        } elseif ($reward->rewardable_type === self::mapTypeToModel('badge')) {
            if ($reward->rewardable_id !== null && $reward->rewardable_id !== '') {
                app(\App\Services\Rewards\RewardGrant::class)->for('badge')->revoke((int) $user->id, $reward->rewardable_id, \App\Services\Rewards\RewardSource::stored((string) $reward->receive_type));
            }
        }
    }



    protected static function mapTypeToModel(string $type): string
    {
        return match ($type) {
            'coins'       => 'coins',
            'vip'         => \App\Support\Rewards\PrizeKinds::of('vip')->modelClass(),
            'ware'        => \Modules\Mall\Contracts\WareCatalog::REWARDABLE_TYPE,
            'badge'       => \App\Support\FeatureCalls::call('badges.model_class', ''),
            default       => $type,
        };
    }



    /**
     * The app users the dashboard accounts' app_id values name - canonical ids only. app_id is a string with a UNIQUE index, and MySQL reads
     * '0971' as 971 while the index sees two strings: a whereIn over the raw values reached the REAL user of 971 (App\Support\LinkedAppUser).
     *
     * @param  \Illuminate\Support\Collection<int, mixed>  $appIds
     * @return \Illuminate\Support\Collection<int, User>
     */
    protected static function holders($appIds)
    {
        $ids = $appIds
            ->filter(fn ($appId) => \App\Support\Ids::one($appId) !== null && (string) \App\Support\Ids::one($appId) === (string) $appId)
            ->map(fn ($appId) => (int) $appId)
            ->unique()
            ->values();

        return $ids->isEmpty() ? collect() : User::whereIn('id', $ids)->get();
    }

    public static function revokeRewardsFromAllUsersForRole(int $roleId, string $slug = null): void
    {
        $dashboardUsers = \Encore\Admin\Auth\Database\Administrator::whereHas('roles', function ($q) use ($roleId) {
            $q->where('id', $roleId);
        })->get();

        $appIds = $dashboardUsers->pluck('app_id')->filter()->unique();


        if ($appIds->isEmpty()) {
            return;
        }

        $users = self::holders($appIds);

        foreach ($users as $user) {
            self::revokeRoleRewards($user, $roleId, $slug);
        }
    }





    public static function syncRewardsForRole(int $roleId, string $slug = null): void
    {
        $dashboardUsers = \Encore\Admin\Auth\Database\Administrator::whereHas('roles', function ($q) use ($roleId) {
            $q->where('id', $roleId);
        })->get();

        $appIds = $dashboardUsers->pluck('app_id')->filter()->unique();
        if ($appIds->isEmpty()) return;

        $users = self::holders($appIds);

        foreach ($users as $user) {
            self::giveRoleRewards($user, $roleId, $slug);
        }
    }


    public static function revokeSpecificRewardFromAllUsers(
        int $roleId,
        string $slug,
        int $rewardId,
        string $rewardableType,
        int $rewardableId
    ): void {
        $dashboardUsers = \Encore\Admin\Auth\Database\Administrator::whereHas('roles', function ($q) use ($roleId) {
            $q->where('id', $roleId);
        })->get();

        $appIds = $dashboardUsers->pluck('app_id')->filter()->unique();

        if ($appIds->isEmpty()) {
            return;
        }

        $users = self::holders($appIds);

        foreach ($users as $user) {
            self::revokeOneReward($user, $roleId, $slug, $rewardableType, $rewardableId);
        }
    }

    protected static function revokeOneReward($user, int $roleId, string $slug, string $rewardableType, int $rewardableId): void
    {
        // voice-room/meow-live-backend#211: every writer here
        // (giveRoleRewards) keys receive_type as "Role:$roleId" — no slug.
        // This reader used to search "Role:$slug:$roleId" and never matched
        // a single row, so a single-reward revoke silently no-op'd (#129
        // Delete button reported success, the reward stayed forever). $slug
        // is kept in the signature (still needed by revokeSpecificRewardFromAllUsers's
        // other callers) but must not be part of the key.
        $rewards = UserHistoryReward::where('user_id', $user->id)
            ->where('receive_type', "Role:$roleId")
            ->where('rewardable_type', $rewardableType)
            ->where('rewardable_id', $rewardableId)
            ->get();

        foreach ($rewards as $reward) {
            self::removeReward($user, $reward);
            $reward->delete();
        }
    }
}
