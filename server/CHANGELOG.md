# Changelog: role_rewards

## [1.1.42] - 2026-12-02
- The label of the position-rewards key reads "Role Earnings" / «مكتسبات المناصب»; the add-on has no market listing of its own any more (owner 12-01: the position rewards are the one rewards system). Refs voice-room/meow-live-backend#1345.

## [1.1.41] - 2026-12-01
- The title of a role's rewards page reads "Role: Country" ("الدور: الدولة"), not "Role-:-Country" (the separator was a stray `-:-`). Test: `RoleRewardsAdminPagesTest`.

## [1.1.40] - 2026-12-01
- the migration inventory records the guarded content of 2025_09_18_064777 (a guard for fresh installs; no effect where it already ran), #1320

## [1.1.39] - 2026-11-30
- A badge in the rewards grid of a role is drawn through the badge's own picture rule (`stillFor`: the panel language, then `default`, then any; an animated badge by its still), not the picture of the panel language only (an empty square for a badge with just a `default` picture). Test: `RoleRewardsAdminPagesTest`.

## [1.1.38] - 2026-11-30
- #1340: delete, edit and save of a reward of a role read the reward off the route by name and inside its own role (404 for another role's reward). `destroy` took the positional `$id`, which is the role's, so the DELETE of a reward removed the reward whose id equalled the role's id and left the one on the page; edit and save took any role's reward under any role's URL, and a role_id in the body no longer moves a reward to another role. Delete takes the reward back from the holders of the role, like the button of the grid (`DeleteRoleReward::revokeAndDelete`). Tests: `RoleRewardsRoutesStayInTheirRoleTest`.

## [1.1.37] - 2026-11-30
- The rewards grid of a role (and the page of one reward) draws a ware with its `show_img` (png), not `img2 ?? show_img` (a `.svga` an `<img>` does not draw), and writes its name in the panel language (`Translated::of`), not the raw column. Test: `RoleRewardsAdminPagesTest`.

## [1.1.36] - 2026-11-30
- `/admin/role-rewards/{role}/{id}` shows the reward itself (its role, type, reward, expiry and date) under the title of the feature in the panel language, not an empty page titled "Role Rewards"; a reward of another role is a 404. Test: `RoleRewardsAdminPagesTest`.

## [1.1.35] - 2026-11-30
- `/admin/role-rewards/{role}/{id}` no longer answers 500: the controller's `show()` called a `detail()` it never had (and the grid hides the View button), so the override is gone and the base answers. The list of a role writes the type badge (`ware`, `vip`, `badge`) and the role name (`Region`, `Country`) in the panel language, not the raw words; the keys are in `en.json` and `ar.json`. A role that does not exist is a 404, not a 500. Tests: `RoleRewardsAdminPagesTest`.

## [1.1.34] - 2026-11-27
- Two stale tests fixed, no code change: the badge row of `DeleteRoleRewardRevokesRealWriterFormatTest` no longer writes `image` / `image_type` (Badge dropped those columns in 2026_10_21_110000; images live in `badge_images`), and `RewardExpireDaysRealPathsTest` is removed (`WeeklyCpRewards::assignAchievement()` no longer exists, the weekly CP pays through `WeeklyCpRewards::pay()`, covered by EventWeeklyCp's `WeeklyCpRewardsPayTest`).

## [1.1.33] - 2026-11-27
- `migrate` no longer fails with `Unknown column 'b.image'` on a database whose `badges` table is still the old shape (`default_image`, no `image`): the intermediate rewards view is skipped there (the later v2 view is the one that stays), a database that already ran it is untouched. Test: `RoleRewardsViewNeedsNoOtherFeatureTablesTest`.

## [1.1.32] - 2026-11-26
- The feature passes its contract (Ammar: `feature:validate --all` refused it). Its name and description in English and Arabic (`Resources/lang/{en,ar}/feature.php`: Role rewards / مكافآت الأدوار). No style or script written by PHP: the table-responsive scripts of the role rewards and history grids are gone, and so is the history grid's `Admin::style` of two retired helpers that print nothing (`adminUserCardStyles`, `gridStyles`: the kit has those classes). Test: `RoleRewardsPassesTheFeatureContractTest`.

## [1.1.31] - 2026-11-20
- The skip of an old achievement role reward row is logged at error level: servers run with LOG_LEVEL=error, so the warning was never written.

## [1.1.30] - 2026-11-20
- Custom achievements no longer exist (Achievement 3.0.0): the form does not offer the achievement type, and an old role reward row of that type is skipped with a log line instead of firing the removed AchievementGranted/AchievementRevoked events (fatal). The row is kept; the role's other rewards are still granted.

## [1.1.29] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour); the migrations inventory is regenerated.

## [1.1.28] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour)

## [1.1.27] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.26] - 2026-10-29
- Round 13: portal roles registered again, login/UrlValidator/array-input hardening, generic naming

## [1.1.25] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.1.24] - 2026-10-29
- Laravel 13: migrations and builders no longer use the removed Doctrine schema manager, unsignedDecimal or the old firstOrCreate signature

## [1.1.23] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.1.22] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.21] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.1.20] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.1.19] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Base clean: public calls and slots in place of base-owned user-hub code (badge.grant, balance column and card, events winner card, no-family filter, level image)
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.

## [1.1.16] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.1.15] - 2026-10-27
- The User History Rewards menu row is planted by this feature (panel_menu) and an existing row without a permission gets browse-user-reward.

## [1.1.14] - 2026-10-27
- A comment no longer names the deleted Images screen as its example.

## [1.1.13] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.1.12] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.1.11] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.1.10] - 2026-10-27
- The badge and medal stored class names come from the catalogue ports.

## [1.1.9] - 2026-10-26
- The feature's tests moved from tests/ into Modules/RoleRewards/Tests (file names and test names identical; only the namespace and paths changed).

## [1.1.8] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.7] - 2026-10-26
- References to the classes that moved from the base into the inventory, vip and achievement features follow their new names; behaviour is the same.

## [1.1.6] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.1.5] - 2026-10-25
- Its tests moved into the module (Modules/RoleRewards/Tests) from the base's tests/ folder; same tests, no code change.

## [1.1.4] - 2026-10-23
- Translation keys only this feature uses (some newly, as classes moved out of the base) moved here from the base's resources/lang/<code>.json; same texts.

## [1.1.3] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.1.2] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.1] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.1.0] - 2026-10-22
- Declares its role-editor permissions (`slots.panel_permissions`, legacy names: `browse-roles-reward`, `create-roles-reward`, `delete-roles-reward`, `edit-roles-reward`, `browse-user-reward`) instead of the core's `PermissionTypeSeeder` planting them; a server that already has them records them as this feature's (migration `2026_10_22_230100`, a record only: nobody gains or loses a right).

## [1.0.0] - 2026-10-21
- First version as an add-on of `agencies` (the module had no manifest). The history entity `UserHistoryReward` is the core's now; the VIP tier goes through `VipCatalog`; the unused `EventTargets` imports are gone. Names only the core. Scaffolding removed.
- The app switch row `role_rewards` is planted by `2026_10_21_130000_seed_the_role_rewards_switch_row` (same rule). The intermediate rewards view migration `2025_09_18_064777` is skipped when `wares`, `o_vips` or `badges` is missing (the later v2 view, which joins none of them, stays). Market listing (12 languages) and the developer section of FEATURE.md added.
- Items (wares) are read through the `\App\Contracts\WareCatalog` port (find, exists, picker, the stored reward type): the module names nothing of the bag.
