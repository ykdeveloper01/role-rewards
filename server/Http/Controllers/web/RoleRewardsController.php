<?php

namespace Modules\RoleRewards\Http\Controllers\web;

use App\Models\Role;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Layout\Content;
use App\Services\AppFeatureService;
use App\Admin\Controllers\MainController;

use Modules\RoleRewards\Entities\RoleReward;
use Encore\Admin\Controllers\HasResourceActions;
use Modules\RoleRewards\Actions\DeleteRoleReward;
use Modules\RoleRewards\Helpers\UserRoleRewardHelper;

class RoleRewardsController extends MainController
{
    use HasResourceActions;
    public $permission_name = 'roles-reward';
    public function __construct()
    {
        (new AppFeatureService)->validateStatusEnable("target_events");
    }
    public function index(Content $content, $roleId = null)
    {
        $role = Role::findOrFail($roleId);

        return parent::index($content
            ->header(__('Role') . ': ' . __($role->name))
            ->description(trans('id') . $role->id)
            ->body($this->grid($roleId)));
    }
    public function create(Content $content)
    {
        return parent::create($content
            ->header(trans('admin.create'))
            ->description(trans('admin.description'))
            ->body($this->form()));
    }

    /**
     * The routes are role-rewards/{role_id}/{id} and the controller call is positional: the $id of a method is the ROLE's. A reward is always
     * read off the route by name, and only inside its own role (404 for a reward of another role), for the page, the form, the save and the delete.
     */
    private function rewardOfThisRole(): RoleReward
    {
        return RoleReward::where('role_id', request()->route('role_id'))->findOrFail(request()->route('id'));
    }

    public function update($id)
    {
        $reward = $this->rewardOfThisRole();
        // a reward does not move to another role by a role_id in the body
        request()->merge(['role_id' => $reward->role_id]);

        return $this->form()->update($reward->id);
    }

    public function destroy($id)
    {
        Permission::check('delete-' . $this->permission_name);

        DeleteRoleReward::revokeAndDelete($this->rewardOfThisRole());

        return response()->json(['status' => true, 'message' => trans('admin.delete_succeeded')]);
    }

    public function edit($id, Content $content)
    {
        $id = $this->rewardOfThisRole()->id;
        return parent::edit($id, $content
            ->header(trans('admin.edit'))
            ->description(trans('admin.description'))
            ->body($this->form()->edit($id)));
    }




    protected function title()
    {
        return __('role rewards');
    }

    /**
     * The page of one reward of a role (the grid hides its View button, but the route is there): it shows the reward itself.
     */
    protected function detail($id)
    {
        $reward = $this->rewardOfThisRole();

        $show = new Show($reward);
        $show->panel()->tools(function ($tools) {
            $tools->disableDelete();
        });

        $show->field('id', __('Id'));
        $show->field('role_id', __('Role'))->as(fn ($roleId) => __((string) Role::find($roleId)?->name));
        $show->field('type', __('Type'))->as(fn ($type) => __((string) $type));
        $show->field('rewardable_id', __('Rewards'))->as(fn () => $this->rewardable ? ($this->type === 'ware' ? \App\Support\I18n\Translated::of($this->rewardable, 'name') : $this->rewardable->name) : '-');
        $show->field('expire', __('expire'))->as(fn ($expire) => $expire ?: '-');
        $show->field('created_at', __('Created at'));

        return $show;
    }

    protected function grid($role_id)
    {

        $grid = new Grid(new RoleReward());
        $grid->model()->where('role_id', $role_id);

        // الأعمدة الأساسية
        $grid->column('id', __('Id'));
        if (!request()->filled('_export_')) {
            $grid->column('type', __('Type'))->display(fn ($type) => __((string) $type))->label();
        } else {
            $grid->column('type', __('Type'));
        }
        $grid->column('reward_id', __('Rewards'))->display(function () {
            if ($this->type === "ware") {
                return $this->rewardable ? \App\Support\I18n\Translated::of($this->rewardable, 'name') : "-";
            } elseif ($this->type === "vip") {
                return $this->rewardable?->name ?? "-";
            } elseif ($this->type === "badge") {
                return $this->rewardable?->name ?? "-";
            }
            return "-";
        });
        if (!request()->filled('_export_')) {
            $grid->column('image', __('Image'))->display(function () {
                if ($this->type === "ware") {
                    $path = $this->rewardable?->show_img;
                } elseif ($this->type === "vip") {
                    $path = $this->rewardable?->img;
                } elseif ($this->type === "achievement") {
                    // a removed custom-achievement row: nothing to show, and its rewardable class no longer exists
                    $path = '';
                } elseif ($this->type === "badge") {
                    $path = ($this->rewardable?->stillFor(app()->getLocale()) ?? [''])[0];
                } else {
                    $path = 'coin.png';
                }

                $url = getImagePath($path);
                return \App\Admin\Support\GridImage::product($url, $this->id);
            });
        }
        $grid->column('expire', __('expire'))->display(function ($expire) {
            return $expire ?: '-';
        });

        // $grid->column('created_at', __('Created at'));

        $grid->tools(function (Grid\Tools $tools) {
            $url = url('admin/auth/roles');
            $back = __('back');
            $customButtonHTML = <<<HTML
                <a href="{$url}" class="btn btn-sm btn-info" style="margin-right: 10px;">
                    <i class="fa fa-arrow-left"></i> {$back}
                </a>
            HTML;
            $tools->append($customButtonHTML);
        });

        $grid->actions(function ($actions) {
            $actions->disableView();
            $actions->disableDelete();
            // $actions->disableEdit();
            $actions->add(new DeleteRoleReward());
        });

        return $grid;
    }



    protected function form()
    {
        $form = new Form(new RoleReward());
        $this->disableFormTools($form);
        $this->addHiddenFields($form);


        if (request()->route()->getName() === 'admin.role-rewards.create') {
            $this->addTypeSelector($form);
        }

        $this->addExpireField($form);

        $this->handleSaving($form);
        $this->handleSaved($form);
        $this->handleDeleted($form);

        return $form;
    }


    protected function addHiddenFields(Form $form)
    {
        $form->hidden('role_id')->value(request('role_id'));
    }


    protected function addTypeSelector(Form $form)
    {


        $form->select('type', __('Type'))->options([
            "ware"        => __('ware'),
            "vip"         => __('vip'),
            "badge"       => __('Badge'),
        ])->when("ware", function (Form $form) {
            $form->belongsTo('rewardable_id1', app(\Modules\Mall\Contracts\WareCatalog::class)->picker(\Modules\Mall\Contracts\WareCatalog::PICK_ALL), trans('wares'));
        })->when("vip", function () use ($form) {
            $form->belongsTo('rewardable_id2', \App\Support\Rewards\PrizeKinds::of('vip')->picker(), trans('vips'));
        })
            ->when("badge", function () use ($form) {
                $this->addBadgeField($form);
            });
    }

    protected function addBadgeField(Form $form)
    {
        $prefix = 'badges';
        if ($badgePicker = app(\App\Support\Rewards\RewardPickers::class)->for('badge')) {
            $form->belongsTo('rewardable_id3', $badgePicker['selectable'], __('Badges'));
        }
    }



    protected function addExpireField(Form $form)
    {
        $form->duration('expire', __('expire'))->default(1);
    }


    protected function handleSaving(Form $form)
    {
        $form->saving(function (Form $form) {
            // owner decision 2026-10-07 (#682): a position's reward is a VIP, a store product or a badge - never coins.
            // The form does not offer coins; this is what refuses a request that names them (or any type outside the list) by hand.
            $type = request('type');
            if ($type !== null && ! in_array($type, ['ware', 'vip', 'badge'], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'type' => in_array($type, ['coin', 'coins'], true) ? __('Coins are in event rewards only') : __('Invalid request data.'),
                ]);
            }

            switch (request('type')) {
                case 'ware':

                    $form->rewardable_type = \Modules\Mall\Contracts\WareCatalog::REWARDABLE_TYPE;
                    $form->model()->rewardable_type = \Modules\Mall\Contracts\WareCatalog::REWARDABLE_TYPE;
                    break;
                case 'vip':
                    $form->rewardable_type = \App\Support\Rewards\PrizeKinds::of('vip')->modelClass();
                    $form->model()->rewardable_type = \App\Support\Rewards\PrizeKinds::of('vip')->modelClass();
                    break;
                case 'badge':
                    $form->rewardable_type = \App\Support\FeatureCalls::call('badges.model_class', '');
                    $form->model()->rewardable_type = \App\Support\FeatureCalls::call('badges.model_class', '');
                    break;
            }
        });
    }


    protected function handleSaved(Form $form)
    {
        $form->saved(function (Form $form) {
            $this->syncRewards($form->model());
        });
    }


    protected function handleDeleted(Form $form)
    {
        // $form->deleted(function (Form $form) {
        //     $this->syncRewards($form->model());
        // });
    }


    protected function syncRewards(RoleReward $roleReward)
    {
        $role = \Encore\Admin\Auth\Database\Role::find($roleReward->role_id);
        if (! $role) return;

        $slug = $role->slug;



        UserRoleRewardHelper::syncRewardsForRole(
            $roleReward->role_id,
            $slug
        );
    }
}
