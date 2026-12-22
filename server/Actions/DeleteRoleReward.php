<?php

namespace Modules\RoleRewards\Actions;

use App\Http\Middleware\AuthenticateWeb;
use Modules\RoleRewards\Entities\RoleReward;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Modules\RoleRewards\Helpers\UserRoleRewardHelper;

class DeleteRoleReward extends RowAction
{
    public function name(): string
    {
        return __('Delete'); 
    }

    /**
     * _handle_action_ takes this action's row from the request's _model/_key and
     * never passes through the controller that drew the button, so the grid's
     * own permission check and row scope do not apply here (#129).
     */
    public function authorize($user, $model = null): bool
    {
        return $user
            && $model instanceof RoleReward
            && AuthenticateWeb::panelOwnsType('admin', $user->type)
            && $user->can('delete-roles-reward');
    }

    public function handle(Model $model)
    {
        self::revokeAndDelete($model);

        return $this->response()->success('Deleted successfully')->refresh();
    }

    /**
     * What deleting a reward of a role means, for the button of the grid and for the DELETE route alike: the reward is taken back from
     * every holder of the role, then the catalog row goes.
     */
    public static function revokeAndDelete(RoleReward $model): void
    {
        $role = \Encore\Admin\Auth\Database\Role::find($model->role_id);

        if ($role) {
            UserRoleRewardHelper::revokeSpecificRewardFromAllUsers(
                $model->role_id,
                $role->slug,
                $model->id,
                $model->rewardable_type,
                $model->rewardable_id
            );
        }

        $model->delete();
    }
}
