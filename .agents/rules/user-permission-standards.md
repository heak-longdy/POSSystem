# Dynamic User Permission Page Rules

## Activation

These rules apply whenever adding or changing an admin menu/module that needs user-level access, or changing how permissions appear on the User Management permission page.

## Requirements

1. **Use the existing per-user permission flow.** New module permissions must be grantable and revocable for an individual user from **User Management → Permissions**. Do not hard-code access for a specific user or role, and do not create a second permission-management UI.
2. **Seed the permission catalog.** Create a `ModulePermission` entry and its `Permission` records with the `web` guard and correct `module_id`. Add the seeder to the existing permission seeding/synchronization flow so the catalog is available on fresh installs and when the catalog is synchronized.
3. **Connect the menu to its module.** Add the menu item to `config/menu.php` and set its `permission` to the module’s view permission. The existing `PermissionModuleSelection::treeFromMenu()` uses menu entries and seeded permission records to place the module in the dynamic user permission tree. Add the appropriate English and Khmer labels.
4. **Keep route names and permission names aligned.** Use the project’s standard CRUD route prefix and permission names (`{module}-view`, `-create`, `-update`, `-delete`). Register the route prefix in `config/admin_permissions.php` when needed so the standard route resolver can identify it. Reuse the generic CRUD action mapping.
5. **Do not modify `app/Support/AdminPermissions.php`.** Choose the standard route and action conventions so the existing generic permission handling can authorize the module. Do not introduce custom routes or action permissions that depend on changes to that file.
6. **Do not hard-code the permission page.** Do not add module names, permission checkboxes, or special cases directly to `UserController` or `resources/admin/views/pages/user/permission*.blade.php`. The page must discover the module from the menu and permission catalog.
7. **Preserve authorization checks.** Every module route must resolve to the intended permission. The sidebar must hide the module when the user lacks its view permission, and direct requests without the required permission must be denied by the existing admin permission middleware.

## Verification

- Synchronize/seed the permission catalog and confirm the module appears under the expected menu group on a user’s permission page.
- Grant and save view/create/update/delete permissions for a test user, reopen that user’s permission page, and confirm the selections persist.
- Confirm menu visibility and direct route access follow the assigned permissions, including denied access when permissions are removed.
- Confirm `app/Support/AdminPermissions.php` was not modified.
