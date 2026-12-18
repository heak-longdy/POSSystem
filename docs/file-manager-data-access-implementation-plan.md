# Implementation Plan: User Data Access Permission for File Manager

**Date:** 18 December 2026  
**Status:** Implemented & Verified  
**Target Module:** File Manager (`file-manager`) — full-page workspace and embedded popup picker  
**Security Scope:** Enforce record-level visibility and ownership checks in [FileManager.php](../app/Services/FileManager.php) using the existing User **Data Access Permission** (`users.data_access`: `'all'` vs `'own'`), layered underneath Spatie module permissions (`file-manager-view`, `file-manager-create`, `file-manager-update`, `file-manager-delete`).

---

## 1. Objective & Access Rules

1. **Users with `hasFullDataAccess() === true`** (`role === 'super_admin'` or `data_access === 'all'`):
   - Retain full visibility and management access across all folders and files (active, search, and trash bin), including legacy (`user_id IS NULL`) and seeded (`user_id = 1`) items, subject to their assigned Spatie `file-manager-*` permissions.
   - Editing/renaming or restoring another user's folder/file preserves its original `user_id` without overwriting it.

2. **Users with `hasOwnDataAccessOnly() === true`** (`role !== 'super_admin'` and `data_access === 'own'`):
   - Listings, searches (`q`), infinite-scroll pagination (`files`), folder lookups (`folders`), and Trash Bin (`only_trash`) are strictly restricted to records where `user_id = Auth::id()`.
   - Legacy or seeded items with `user_id IS NULL` or another user's `user_id` are excluded.
   - Direct requests referencing an unowned `folder_id` or `parent_id`, or attempting to rename, trash, restore, or permanently delete another user's file or folder, abort with **`403 Forbidden`** (or `404` when missing).
   - Folder-name uniqueness checks for `own` users are scoped to active (`deleted_at IS NULL`) folders owned by that user at the same `parent_id`, preventing cross-user collisions or folder-name enumeration.

3. **Unchanged Boundaries:**
   - Static public image URLs served from `public/file_manager/...` remain untouched so POS, product thumbnails, customer photos, and invoice shop logos continue rendering normally.
   - [AdminPermissions.php](../app/Support/AdminPermissions.php), [menu.php](../config/menu.php), [FileAndInvoicePermissionSeeder.php](../database/seeders/FileAndInvoicePermissionSeeder.php), and the User Management permission pages were not modified.
   - The pre-existing unimplemented `admin-file-manager-rename-file` route in [admin.php](../routes/admin.php#L426) has no UI callers and remains out of scope.

---

## 2. Summary of Code Changes

| File | Changes |
| --- | --- |
| [FileManager.php](../app/Services/FileManager.php) | Added `currentUser()`, `applyDataAccessScope()`, `canAccessRecord()`, `authorizeFolderReference()`, `buildListingQuery()`, `validateFolderName()`, and `resolveAuthorizedBulkItems()`. Enforced ownership and `data_access` scoping across `first()`, `getFiles()`, `getFolders()`, `getFile()`, `uploadFile()`, `createFolder()`, `renameFolder()`, `deleteFile()`, `deleteFolder()`, `deleteAll()`, and `restoreAll()`. Updated `deleteAll()` selected-item deletion to verify ownership atomically before mutation and unlink physical files using the database record's `path` rather than client-supplied paths. |
| [FileManagerDataAccessTest.php](../tests/Feature/FileManagerDataAccessTest.php) | Added 5 feature tests verifying `own` vs `all` vs `super_admin` visibility/search/trash isolation, `403` guards on unowned `folder_id`/`parent_id`/mutations, per-user vs global active folder uniqueness, atomic bulk restore/delete scoping and DB-path safety, creator `user_id` preservation, and Spatie permission enforcement. |

---

## 3. Verification Results

Executed after the final edit:

- `php artisan test tests/Feature/FileManagerDataAccessTest.php` — **5 passed**
- `php artisan test tests/Feature/ModuleSoftDeletionTest.php` — **8 passed**
- `php artisan test tests/Feature/UserPermissionTest.php` — **37 passed**
