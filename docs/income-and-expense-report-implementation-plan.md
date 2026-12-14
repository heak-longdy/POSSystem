# Income and Expense Report: Analysis and Implementation Plan

**Status:** Implemented; no database migration required.  
**Prepared:** 2026-12-12

## 1. Purpose

Add an Income and Expense Report to Report Management that gives a date-filtered view of business money received and paid, with daily and monthly summaries, itemized transactions, and Excel export.

This plan recommends a **cash movement** basis. It uses payment dates and payment amounts where the system stores payment transactions. It is a management cash summary; the inspected data model does not provide a unified accounting ledger or enough information to represent formal profit and loss reliably.

## 2. Existing implementation

The application has reusable daily/monthly report patterns with grouped and itemized rows, summary metrics, filters, period details, and JSON export endpoints. The closest references are:

- `resources/admin/views/pages/report/sales/index.blade.php`
- `resources/admin/views/pages/report/otherIncome/index.blade.php`
- `resources/admin/views/pages/report/staffExpense/index.blade.php`
- `app/Http/Controllers/Admin/Report/SalesReportController.php`
- `app/Http/Controllers/Admin/Report/OtherIncomeReportController.php`
- `app/Http/Controllers/Admin/Report/StaffExpenseReportController.php`

Report routes are grouped under `/admin/report/...` in `routes/admin.php`. The Report Management menu and report permissions are defined through `config/menu.php`, `config/admin_permissions.php`, `app/Support/AdminPermissions.php`, and permission seeders.

Excel exports must follow `.agents/rules/report-standards.md`: local ExcelJS/FileSaver assets, the shared request helper, the Order-style loading overlay, active MDI-tab filter harvesting, removal of the `page` parameter, a dedicated workbook builder, and an `exportExcel()` compatibility alias.

## 3. Data sources and proposed treatment

| Source | Tables and useful fields | Proposed treatment |
|---|---|---|
| Sales receipts | `order_payments`: `amount`, `payment_date`, `order_id`; related `orders` provide shop and cancellation state | Income on payment date. Use the payment ledger instead of the Sales Report’s order-date/cumulative-paid summary so installment receipts land in the period they were collected. |
| Other income receipts | `other_income_payments`: `amount`, `payment_date`, `other_income_id`; related `other_incomes` provide title, category, shop, and status | Income on payment date. Include active, non-deleted parent records and non-deleted payments. Preserve signed adjustment entries when calculating totals. |
| Staff expenses | `staff_expenses`: `amount`, `expense_date`, `type`, `shop_id`, `status` | Expense on expense date. Follow the existing convention: Salary + Bonus + Other − Deduction. Recommend active status (`1`) by default. |
| Stock purchase payments | `purchase_payments`: `amount`, `payment_date`, `purchase_id`; related `purchases` provide supplier and shop | Show as a separate “Stock Purchases” cash outflow. Do not combine it with staff operating expenses in the breakdown. |

### Duplicate and date handling

Consolidated Product Income payments are synchronized one-to-one to Other Income and Other Income Payment records. Count the Other Income Payment representation once; do not add `consolidated_product_income_payments` to the same income total. This avoids double-counting.

Other Income Report currently groups parent records by `income_date` and displays cumulative `received_amount`. That is appropriate to its current report behavior, but cash movement should use the payment rows and `payment_date` so installments are attributed to their receipt dates.

Order payments also have their own `payment_date`. Sales Report currently groups orders by `order_date` and summarizes `total_price` and cumulative `paid_amount`; that is a sales view and does not establish when each installment was collected.

### Scope and data caveats

- Purchase payments are cash outflows for inventory. Keep them separately labeled so users can distinguish inventory purchases from staff expense categories.
- The inspected application has no general-purpose expense ledger beyond Staff Expenses and stock purchase payments. The report therefore cannot include costs that have not been recorded in either source.
- `StaffExpenseReportController` only applies a status filter when a status is submitted, despite its comment describing active as the default. The new report should state and enforce its own default. This plan recommends active status `1`.
- `Order::forUser()` provides a record-level data-access scope, while report queries need to apply their access rules explicitly. The implementation should verify the intended data-access policy for every included source, not rely solely on menu permissions.
- Do not call the net result “profit.” It is the selected-period net cash movement based on the included sources.

## 4. Proposed user experience

### Filters

- Daily view: From and To dates, with existing-style quick date presets where appropriate.
- Monthly view: Year, From Month, and To Month.
- Shop/branch.
- Source: Sales Receipt, Other Income, Staff Expense, Stock Purchase.
- Payment method for payment-backed sources.
- Expense type and keyword search where those filters can be applied consistently.

Use date fields and Select2 controls only where useful. Date fields must follow `.agents/rules/datepicker-standards.md`; Select2 controls must reuse the project’s established Select2 initialization, styling, and `window.$select2FocusInputSearch()` helper.

### Summary and rows

Summary cards:

1. Total Income = sales receipts + other income receipts.
2. Staff Expenses = Salary + Bonus + Other − Deduction.
3. Stock Purchase Payments, shown separately.
4. Total Cash Outflow = staff expenses + stock purchase payments, subject to the selected scope.
5. Net Cash Movement = total income − total cash outflow.
6. Transaction count.

Grouped daily/monthly rows should show period, income, staff expenses, stock purchases, total outflow, and net movement. Itemized rows should show date, source, reference, description, shop, payment method, income, expense, and signed net movement. Period details should retain all active filters.

### Defaults

- Open the daily view, defaulting to today, consistent with existing report behavior.
- Monthly view defaults to the current month.
- Include no pagination in export requests; the on-screen itemized table may remain paginated.

## 5. Proposed implementation structure

1. **Service:** Add an income/expense report service that queries each source separately and normalizes records into one row shape. Keep source-specific joins, status handling, data access, and filters explicit. Use the normalized rows for summary calculations and grouping to prevent the table and KPI totals from drifting apart.
2. **Controller:** Add `IncomeExpenseReportController` with index redirect, daily, monthly, JSON report/export, and period details actions. Reuse the same resolved date range and source filters across each action.
3. **Routes:** Add a route group under `report/income-expense`, using the project’s named-route convention, including daily, monthly, report, and details endpoints.
4. **View:** Add `resources/admin/views/pages/report/incomeExpense/index.blade.php`, following the existing report page structure and workspace/Alpine lifecycle conventions.
5. **Navigation and access:** Add a Report Management menu entry and dedicated `report-income-expense-view` and `report-income-expense-excel` permissions. Register the report view and export route in `AdminPermissions`, and wire permission creation into the project’s seeding path.
6. **Translations:** Add English and Khmer translations for the title, filters, source labels, summary cards, table, empty state, and export errors.
7. **Excel:** Include the shared local Excel assets and request helper. Implement `getExportParams()` to merge MDI tab URL, form controls, Select2 state, and datepicker values; remove `page`; use the shared loading/error workflow; implement `runExcelExport(reportData)` and the `exportExcel()` alias.

### Database impact

No migration is recommended for the scope above. The existing payment and expense tables contain the fields needed to construct the normalized report. A new ledger table or expense-category model would be a separate accounting feature.

## 6. Verification plan

### Backend and report behavior

- Validate date boundaries for daily custom ranges, presets, and monthly ranges.
- Cover installment payments whose order/income date differs from payment date.
- Verify each source filter, shop filter, payment method, expense type, and keyword behavior.
- Verify soft-deleted records, disabled records, cancelled orders, and signed adjustment amounts follow the documented rules.
- Confirm consolidated product income appears once.
- Compare grouped totals, itemized totals, KPI totals, and exported totals.
- Verify restricted and full-data-access users receive only records permitted by the application policy.
- Verify view and Excel permissions independently and export returns the complete filtered dataset without pagination.

### Browser and export behavior

- Confirm daily/monthly navigation, grouping, detail modal, and loading states.
- Verify datepicker selection, manual entry, linked From/To limits, month/year navigation, visibility, and workspace-tab isolation.
- Open the exported workbook and inspect all columns, totals, date formatting, currency formatting, and active-filter fidelity.

## 7. Implemented scope and decisions

The implementation follows the documented recommendations: cash movement is dated by receipt/payment date; stock purchase payments are shown as a distinct outflow; and only active (`status = 1`) staff expenses and other-income parents are included. Staff deductions reduce staff expense and net outflow. The report includes daily and monthly grouped/itemized views, period details, filters, data-access scoping, and a two-sheet Excel export.

No source report’s existing calculations or behavior were changed. No schema or migration changes were made.

## 8. Implementation record

- Added `IncomeExpenseReportService` to normalize sales payment, other-income payment, staff expense, and stock purchase payment rows, then derive summary and period totals from that same filtered query.
- Added daily/monthly, JSON export, and period-detail endpoints with named routes and report view/export permission mappings.
- Added the Report Management menu item, permission seeder integration, and English/Khmer labels.
- Added the report view with source/shop/method/type/search filters, date presets, grouped and itemized tables, period details, and the standard shared Excel export workflow.
- Added feature coverage for payment-date accounting, source/status/cancellation handling, CPQ no-double-counting, signed deductions, grouped/monthly/detail output, page-independent exports, and own-data access.

## 9. Verification record

- `vendor/bin/phpunit tests/Feature/IncomeExpenseReportTest.php`: passed (4 tests, 37 assertions).
- PHP syntax checks, Blade fixture rendering, and `node --check` for both the report-export browser harness and rendered report JavaScript: passed.
- Added Income and Expense export, filter synchronization, and date-picker interaction coverage to `tests/JavaScript/report-export.browser.mjs`; it could not be executed here because no Chromium/Chrome browser endpoint was available at `127.0.0.1:9235`. Calendar visibility/interaction and downloaded workbook inspection therefore remain browser verification items.
- Related existing regression suites were also attempted: `ReportExportTest` has 3 failures for the existing `order-transaction` route returning 404; `StaffExpenseExportTest` has 2 failures because its SQLite fixture lacks the `users` table. These are outside the new report code and should be addressed in their own test setup/module work.
- `php artisan route:list` could not be used because Artisan attempted to open the configured MySQL connection in the restricted environment; named routes were exercised through the isolated SQLite feature tests.
