# General Transaction Recording — Implementation Plan

**Status:** Proposed plan for review; no application code has been changed.

## 1. Goal

Add a permission-controlled admin menu where an authorized user can record a transaction with a title and one or more items. Each item has a remark and amount. The screen shows the running total, and the server calculates and saves the authoritative total from the submitted items.

## 2. Proposed MVP scope

- Add a **General Transaction Recording** menu entry in `config/menu.php`.
- Provide a transaction list and create, view, and edit screens. Use the existing admin navigation and form conventions.
- Let users add and remove item rows. Require at least one item before saving.
- Show the total updating as item amounts change.
- Save the transaction and all its items together. Editing a transaction updates its items and recalculates its total.
- Use the creation timestamp as the transaction date; do not add a separate date or shop assignment.
- Treat this as a neutral record. Do not include it in income/expense calculations or any other existing report.
- Make item remarks optional. Default each amount to `0` and allow zero and negative values.
- Support soft delete and restore, list search, creation-date range filters, and Excel export.

The first version records the title, item remarks, signed item amounts, calculated total, creator, and timestamps. It does not add transaction categories, payment tracking, attachments, shop assignment, or income/expense report integration.

## 3. Data model proposal

Create two tables:

| Table | Proposed fields | Purpose |
|---|---|---|
| `general_transactions` | `id`, `title`, `total_amount` (`decimal(15,2)`, default `0`), `created_by`, timestamps, `deleted_at` | Transaction header and server-calculated total; `created_at` is the transaction date |
| `general_transaction_items` | `id`, `general_transaction_id`, nullable `remark`, `amount` (`decimal(15,2)`, default `0`), timestamps | The transaction’s individual entries |

Use a foreign key from each item to its transaction. Items are managed through the parent transaction. Soft-delete the parent and provide a restore action; deleting the parent should retain its items for restoration.

`total_amount` is a cached value for efficient listing. Recalculate it as the signed sum of item amounts on every create or edit and save the header and items inside one database transaction. Never accept a client-submitted total as authoritative. Use two-decimal precision; zero and negative totals are valid.

## 4. Application changes

1. **Migration and models**
   - Add the header and item migrations, `GeneralTransaction` and `GeneralTransactionItem` models, and their `hasMany` / `belongsTo` relationships.
   - Add the creator relationship and cast monetary values consistently with existing models.

2. **Validation and save flow**
   - Add a Form Request for the header title and `items` array.
   - Require a non-empty title and at least one item. Allow an empty remark and any numeric amount, including zero and negative values; default omitted item amounts to `0`.
   - In the save service/controller, validate, recalculate the signed total from item amounts, and persist the header and rows atomically. On edit, replace or synchronize rows within that same transaction.

3. **Routes and controller**
   - Register a `general-transaction` route group in `routes/admin.php` using the project’s named-route convention.
   - Add list, create, edit, save, detail, soft-delete, restore, and a filtered export-data action exposed through the standard module `report` route action.
   - Filter the list by `created_at` date range and search transaction titles and item remarks. Ensure export uses the same filters and record status as the list.
   - Eager-load items for detail/edit/export and use a database aggregate for list totals.

4. **Views and menu**
   - Add views under `resources/admin/views/pages/generalTransaction/` for list, form, and detail.
   - Add the sidebar entry in `config/menu.php` with English and Khmer labels, placed alongside the transaction-related admin menus.
   - Keep item-row controls accessible and preserve validation errors and old input after a failed save. Use the existing date picker standard for the created-date range filters. No Select2 is needed.
   - Implement export using the established two-stage Excel flow: `excel()` with the full-screen loading overlay, `getExportParams()` collecting active MDI tab/form filters and removing `page`, then `runExcelExport(reportData)`; keep `exportExcel()` as an alias. Use the local Excel assets and shared request helper. Export one row per transaction item, repeating the transaction title, creation date, and total so every item is represented.
   - The export-data endpoint is only for this module’s filtered export; it must not feed or change any existing report calculations.

5. **Permissions and translations**
   - Add a dedicated `General Transaction Recording` permission module with only the standard actions: `general-transaction-view`, `-create`, `-update`, and `-delete`.
   - Add a dedicated permission seeder and wire it into the existing permission catalog synchronization flow. Create a `ModulePermission` named `General Transaction` (whose slug matches the `general-transaction` route prefix) plus `general-transaction-view`, `-create`, `-update`, and `-delete` permissions. This lets the existing dynamic route resolver and user permission page discover the module from the seeded catalog. The filtered export-data action uses the view permission.
   - Put `general-transaction-view` on the menu entry so the existing permission tree can associate the menu with this module. The user permission page will display the menu's bilingual label.
   - Use the existing generic CRUD action mapping: list/detail/report use view, create uses create, save uses create for new records and update for edits, delete uses delete, and restore uses update. Do not add custom permission actions or routes.
   - Do not add a separate permission screen or hard-code access to a role. Grant and revoke access through the existing per-user permission UI.
   - Add English and Khmer strings under `lang/en` and `lang/km` for menu, form, validation, list, detail, and success/error messages.

## 5. Acceptance checks

- An administrator can find the module under a target user's **User Management → Permissions**, grant/revoke view/create/update/delete, and save those selections.
- A user with view permission sees the menu and can only access permitted module actions; a user without permission cannot access module routes directly.
- A transaction cannot be saved without a title or at least one item; an empty remark and zero or negative item amounts are accepted, with new amount inputs defaulting to zero.
- Adding, editing, and removing item rows updates the displayed total immediately.
- The saved total equals the signed sum of saved item amounts even if the browser submits a forged total.
- A failed item save leaves no partial transaction or orphaned rows.
- Editing preserves the header, updates the item set, and recalculates the total correctly.
- The displayed transaction date is its creation timestamp; no shop assignment is collected.
- Date filters use creation time; search covers title and item remarks. Export includes the full filtered set, ignores pagination, preserves every item, and respects active/trash status.
- Deleting a transaction hides it from the active list; restore returns its header and items. General transactions do not change income/expense values or appear in existing reports.
- English and Khmer labels and validation messages render correctly.

## 6. Confirmed business rules

- The creation timestamp is the transaction date; there is no shop assignment.
- This is a neutral record and is excluded from income/expense calculations and all other existing reports.
- Item remarks are optional. Item amounts default to zero, and zero or negative amounts are allowed.
- Users need soft delete and restore, title/remark search, creation-date range filters, and filtered Excel export.
