# مكافآت الأدوار (إضافة الوكالات)

## بتعمل إيه
- مكافآت لمناصب اللوحة والتطبيق (`role_rewards`)، وبتتمنح لما حد ياخد الدور وبتتسحب لما يتشال منه (`UserRoleRewardHelper`)؛ وسجل اللي اتمنح `user_history_rewards` (كيان الأم) وشاشة «سجل المكافآت».

## بتعتمد على إيه
الأم (`agencies@^1`) وبس. الـVIP عبر `VipCatalog` (`findModel`, `modelClass`)، والشارات عبر `BadgeCatalogue`، والإنجازات عبر `MedalCatalogue`، والكوينات عبر المحفظة (`UsersWallet`).

## إزاي تتشال
`php artisan feature:remove role_rewards --apply`: المنح والسحب بيقفوا والسجل بيفضل.

## للمطورين: إزاي تستخدم الميزة دي من ميزتك
**الخلاصة:** الإضافة بتمنح وتسحب مكافآت مناصب اللوحة والتطبيق. مش بتقدّم port ولا مكالمة `FeatureCalls`: الربط بأحداث البيس، فالميزات التانية مش بتنادي عليها.

### 1) استخدم الميزة من ميزتك
- مفيش واجهة تنادي عليها. منح المكافآت بيحصل جوّه `Modules\RoleRewards\Helpers\UserRoleRewardHelper` لما دور اللوحة يتاخد أو يتشال، والسجل في `user_history_rewards` (كيان الأم `Modules\AgencyApp\Entities\UserHistoryReward`).
- أنواع المكافأة: `coins` (من المحفظة `UsersWallet`) و`vip` (`Modules\Vip\Contracts\VipCatalog::findModel`) و`ware` (عنصر) و`badge` (`BadgeCatalogue`) (الأوسمة المخصصة اتشالت من Achievement 3.0.0 بقرار المالك 11-11: صف قديم نوعه achievement بيتخطّى مع log ومابيتمسحش). اللي مش متركّب بيتخطّى.

### 2) الأحداث والأماكن (events / slots)
- **بتسمع** (أحداث البيس): `App\Events\Admin\AdminUserDeleting` (`RevokeRewardsOfDeletedAdminUserRoles`) و`App\Events\Admin\AdminRoleDeleting` (`RevokeRewardsOfDeletedRole`): بتسحب المكافآت لما حساب أو دور يتحذف. **بتطلّع:** مفيش.
- **بتسجّل في:** `HandleActionRegistry` (مالك `agencies`): الأكشن `DeleteRoleReward` وصلاحيات حذف `RoleReward` (`roles-reward`) و`VUserHistoryReward` (`user-reward`).

### 3) اعمل إضافة جوّه الميزة دي
- الإضافة دي مش بتستضيف إضافات. إضافة للوكالات: `"kind": "addon"` و`"parent": "agencies"` و`"requires": ["base:users@1", "agencies@^1"]` زي `Modules/RoleRewards/feature.json` (جدولي `role_rewards` و`user_history_rewards`، ومعاهم `legacy_fk_migrations` لأن عندها مفتاح أجنبي قديم).
- `php artisan feature:install role_rewards --apply` و`php artisan feature:remove role_rewards --apply`.

### 4) الإعدادات والصلاحيات والمنيو
- مفيش مفاتيح إعدادات. مفتاح الـapp switch: `role_rewards`.
- الشاشات: `role-rewards/{role_id}` و`user-history-rewards`. الصلاحيات: `roles-reward` و`user-reward`. مفيش صفوف منيو ولا صلاحيات بتتزرع من الإضافة.
- الـview `v_user_history_rewards` بتتبني بس لو جداول `wares` و`o_vips` و`badges` موجودة (النسخة الأخيرة `v2` مابتلزمش حاجة منهم).
