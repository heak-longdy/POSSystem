# Implementation Plan: Supplier Partial & Full Payments for Consolidated Product Quantity Report (`Other Income` Integration)

## 1. Executive Summary & Objectives

In the **Consolidated Product Quantity** report (`/admin/report/consolidated-product-quantity`), the **`TOTAL INCOME AMOUNT`** column represents the income amount that the supplier is required to pay to the company for products sold during the filtered period (`SUM((price - cost) * qty)`).

This plan defines how to add **partial and full supplier payment tracking** to the Consolidated Product Quantity report and integrate every payment transaction into **`other_incomes` / `other_income_payments`** while keeping payment records, outstanding balances, and Other Income records consistent and free of duplicate transactions.

### Core Objectives
1. Support **partial** and **full** supplier payments against each product row in the Consolidated Product Quantity report.
2. Accurately track **Total Paid Amount**, **Outstanding Balance**, and **Payment Status** (`Unpaid`, `Partially Paid`, `Fully Paid`).
3. Maintain a complete chronological **Payment History** per settlement (amount, date, method, supplier, reference #, note, receipt attachment, recorded user).
4. Record every supplier payment transaction automatically in **`other_incomes`** (and **`other_income_payments`**) as **Other Income**.
5. Guarantee **atomic consistency**, **idempotency**, **concurrency safety**, and **duplicate/overlap prevention** across both modules.
6. Preserve all existing report calculations, filters, MDI tab isolation, Excel exports, and existing `OtherIncome` workflows.

---

## 2. Current Architecture & Codebase Review

### 2.1 Consolidated Product Quantity Report
- **Controller:** `app/Http/Controllers/Admin/Report/ConsolidatedProductQuantityReportController.php`
- **Views & Script:**
  - `resources/admin/views/pages/report/consolidatedProductQuantity/index.blade.php`
  - `resources/admin/views/pages/report/consolidatedProductQuantity/script.blade.php`
- **Routes (`routes/admin.php`):**
  - `GET /admin/report/consolidated-product-quantity` (`admin-report-consolidated-product-quantity-index`)
  - `GET /admin/report/consolidated-product-quantity/report` (`admin-report-consolidated-product-quantity-report`)
  - `GET /admin/report/consolidated-product-quantity/details` (`admin-report-consolidated-product-quantity-details`)
- **Permissions (`database/seeders/ConsolidatedProductQuantityPermissionSeeder.php`, `app/Support/AdminPermissions.php`):**
  - `report-consolidated-product-quantity-view`
  - `report-consolidated-product-quantity-excel`
- **How `total_income_amount` is calculated:**
  - `filteredQuery()` scopes non-deleted `order_details` (excluding services and `product_id IS NULL`) joined to non-cancelled, non-deleted `orders` within `from_date`..`to_date` and optional `shop_id`, `category_id`, `product_id`, and `search`.
  - `groupedQuery()` groups by `detail.product_id`.
  - `totalAmounts()` computes in cents:
    $$\text{incomeCents} = \text{ROUND}((\text{detail.price} - \text{product.cost}) \times \text{qty} \times 100)$$
    summed per `product_id` and divided by `100` after consolidation.

### 2.2 Product & Supplier Relationship
- `app/Models/Product.php` (`products` table) contains `id`, `code`, `category_id`, `uom_id`, `name`, `cost`, `price`, `image`, `status`, `commission`. **No `supplier_id` column will be added to `products`.**
- Suppliers (`app/Models/Supplier.php`, `suppliers` table) remain independent of `products` (referenced in `purchases`, `stock_ins`, and `other_incomes`).
- When recording a payment from the Consolidated Product Quantity report, the user **manually selects the supplier** (`supplier_id`) in the payment modal before clicking **Partial Payment** or **Full Payment**. That selected `supplier_id` is stored on `consolidated_product_income_payments` (and updated on the settlement's `supplier_id` reference) and propagated to `other_incomes.supplier_id`.

### 2.3 `other_incomes` & `other_income_payments` Architecture
- **Models & Service:**
  - `app/Models/OtherIncome.php` (`other_incomes`)
  - `app/Models/OtherIncomePayment.php` (`other_income_payments`)
  - `app/Models/OtherIncomeCategory.php` (`other_income_categories`)
  - `app/Services/OtherIncomeService.php`
  - `app/Http/Controllers/Admin/OtherIncomeController.php`
  - `app/Http/Controllers/Admin/Report/OtherIncomeReportController.php`
- **Important Schema Observation:**
  - Migration `2026_10_26_000004_drop_expected_and_remaining_from_other_incomes_table.php` dropped `expected_amount` and `remaining_amount` from `other_incomes`.
  - Currently, `OtherIncomeService::syncIncomeBalances()` updates `received_amount` to the sum of `other_income_payments.amount` and sets `payment_status = 'paid'`.
  - `OtherIncomeReportController` aggregates `other_incomes.received_amount` grouped by `other_incomes.income_date` (`daily` / `monthly`).
  - Therefore, `other_incomes` operates as a **cash-basis received income transaction ledger**. Recording **one `other_incomes` row + one `other_income_payments` row per supplier payment transaction** (with `income_date = payment_date`) integrates cleanly without breaking `OtherIncomeService`, `OtherIncomeReportController`, or existing tests (`tests/Feature/OtherIncomeCreationTest.php`).

### 2.4 Gap Analysis

| Area | Current Behavior | Required Behavior |
| :--- | :--- | :--- |
| **Receivable / Settlement Tracking** | None; `total_income_amount` is computed purely on the fly per query. | Persist settlement headers scoped by `(product_id, shop_scope_id, period_start, period_end)`. |
| **Installment Payments** | No supplier payment recording from the report. | Record partial or full payments in `consolidated_product_income_payments`. |
| **Other Income Integration** | Manual entry only via `OtherIncomeController`. | Atomically create a linked `other_incomes` + `other_income_payments` record on every supplier payment. |
| **Payment History** | None for Consolidated Product Quantity. | Modal displaying chronological installments, receipts, Other Income link, and void/delete action. |
| **Balances & Statuses** | Only `total_income_amount` shown. | Display `total_paid_amount`, `outstanding_balance`, and `payment_status` (`unpaid`, `partial`, `paid`) in UI, JSON, and Excel. |
| **Duplicate Prevention** | N/A | Idempotency key (`payment_request_key` + `payment_payload_hash`), DB `lockForUpdate()`, unique DB links to `other_incomes`, and overlapping-period guard. |

---

## 3. Database Schema Changes

Create a new migration (e.g., `2026_12_xx_000001_create_consolidated_product_income_payment_tables.php`) with the following schema changes.

### 3.1 New Table: `consolidated_product_income_settlements`
Tracks the receivable/payable summary for a product within a specific period and shop scope.

| Column | Type | Attributes / Notes |
| :--- | :--- | :--- |
| `id` | `bigIncrements` | Primary key |
| `product_id` | `unsignedBigInteger` | FK -> `products.id` (`restrict`), indexed |
| `supplier_id` | `unsignedBigInteger` | Nullable FK -> `suppliers.id` (`set null`), indexed |
| `shop_id` | `unsignedBigInteger` | Nullable FK -> `shops.id` (`set null`); `NULL` = All Shops |
| `shop_scope_id` | `unsignedBigInteger` | Default `0` (`0` when `shop_id` is `NULL`, else `shop_id`) so MySQL `UNIQUE` constraints work reliably |
| `period_start` | `date` | Report `from_date` |
| `period_end` | `date` | Report `to_date` |
| `expected_income_amount` | `decimal(15,2)` | Default `0.00` (synced snapshot of period `total_income_amount`) |
| `paid_amount` | `decimal(15,2)` | Default `0.00` (sum of active payments) |
| `remaining_amount` | `decimal(15,2)` | Default `0.00` (`max(0, expected - paid)`) |
| `payment_status` | `string(20)` | Default `'unpaid'`, indexed (`unpaid`, `partial`, `paid`) |
| `last_payment_date` | `date` | Nullable |
| `created_by` | `unsignedBigInteger` | Nullable FK -> `users.id` (`set null`) |
| `updated_by` | `unsignedBigInteger` | Nullable FK -> `users.id` (`set null`) |
| `timestamps()` | `timestamp` | `created_at`, `updated_at` |
| `softDeletes()` | `timestamp` | `deleted_at` |

**Indexes:**
- `UNIQUE` (`product_id`, `shop_scope_id`, `period_start`, `period_end`, `deleted_at`) — or a generated/application-maintained `active_scope_key` unique column when `deleted_at IS NULL` so soft-deleted rows never conflict on MySQL.
- Composite index on (`product_id`, `period_start`, `period_end`).
- Index on (`payment_status`, `period_start`, `period_end`).

### 3.2 New Table: `consolidated_product_income_payments`
Stores every partial or full payment installment and links 1:1 to `other_incomes`.

| Column | Type | Attributes / Notes |
| :--- | :--- | :--- |
| `id` | `bigIncrements` | Primary key |
| `settlement_id` | `unsignedBigInteger` | FK -> `consolidated_product_income_settlements.id` (`cascade`) |
| `payment_number` | `string(50)` | Unique, e.g. `PAY-CPQ-2612-0001` |
| `supplier_id` | `unsignedBigInteger` | FK -> `suppliers.id` (`restrict`), indexed |
| `product_id` | `unsignedBigInteger` | FK -> `products.id` (`restrict`), indexed |
| `shop_id` | `unsignedBigInteger` | Nullable FK -> `shops.id` (`set null`) |
| `other_income_id` | `unsignedBigInteger` | Nullable FK -> `other_incomes.id` (`set null`), **UNIQUE** |
| `other_income_payment_id` | `unsignedBigInteger` | Nullable FK -> `other_income_payments.id` (`set null`), **UNIQUE** |
| `amount` | `decimal(15,2)` | Positive payment amount (`> 0`) |
| `payment_date` | `date` | Indexed |
| `payment_method` | `string(50)` | Default `'Cash'` (`Cash`, `Bank Transfer`, `ABA Pay`, `Cheque`, `Credit Note`, `Other`) |
| `reference_no` | `string(100)` | Nullable |
| `receipt_path` | `string(500)` | Nullable |
| `receipt_name` | `string(255)` | Nullable |
| `note` | `text` | Nullable |
| `payment_request_key` | `char(36)` | Nullable, **UNIQUE** (idempotency UUID) |
| `payment_payload_hash` | `char(64)` | Nullable (SHA-256 request fingerprint) |
| `created_by` | `unsignedBigInteger` | FK -> `users.id` (`restrict`) |
| `timestamps()` | `timestamp` | `created_at`, `updated_at` |
| `softDeletes()` | `timestamp` | `deleted_at` |

### 3.3 Alter `other_incomes` Table
Add source-tracking columns so system-generated Other Income rows are identifiable, strictly 1:1, and protected against manual drift:
- `source_type` (`string(64)`, nullable, after `description`) — `'consolidated_product_income'`
- `source_id` (`unsignedBigInteger`, nullable, after `source_type`) — `consolidated_product_income_payments.id`
- `UNIQUE` index on (`source_type`, `source_id`) — guarantees at the DB layer that one payment can never produce duplicate `other_incomes` rows.

### 3.4 Entity Relationship Diagram

```mermaid
erDiagram
    products ||--o{ consolidated_product_income_settlements : "has settlements"
    shops ||--o{ consolidated_product_income_settlements : "optional scope"
    suppliers ||--o{ consolidated_product_income_payments : "pays"
    consolidated_product_income_settlements ||--o{ consolidated_product_income_payments : "has installments"
    consolidated_product_income_payments ||--|| other_incomes : "1:1 sync"
    other_incomes ||--o{ other_income_payments : "has receipt row"
    other_income_categories ||--o{ other_incomes : "categorized as"
```

### 3.5 Seeders & Permissions
1. **Other Income Category (`database/seeders/OtherIncomeCategorySeeder.php`):**
   - Add a system category:
     - `code`: `'consolidated_product_income'`
     - `name`: `'Supplier Product Income'`
     - `requires_supplier`: `true`
     - `is_system`: `true`
     - `status`: `1`
   - Ensure the payment service also lazily resolves/creates this category via `firstOrCreate(['code' => 'consolidated_product_income'], ...)` if the seeder has not been run yet in a test or fresh DB.
2. **Permissions (`database/seeders/ConsolidatedProductQuantityPermissionSeeder.php` & `app/Support/AdminPermissions.php`):**
   - Add `'payment' => 'Payment'` -> permission `'report-consolidated-product-quantity-payment'`.
   - Map `store-payment` and `delete-payment` routes in `AdminPermissions` to `report-consolidated-product-quantity-payment`, and `payment-history` to `report-consolidated-product-quantity-view`.

---

## 4. Partial & Full Payment Processing

### 4.1 Recording a Payment
1. **Supplier Selection Prerequisite:**
   - Before submitting either **Partial Payment** or **Full Payment**, the user must manually select a **Supplier** (`supplier_id`) in the payment modal. Both client-side and server-side validation require `supplier_id`.
2. **Full Payment:**
   - After selecting the supplier, the user clicks **Full Payment** (which auto-fills/submits the full `outstanding_balance`).
   - Backend validates `supplier_id` and `amountCents === remainingCents` (or `<= remainingCents`), records the installment, creates the linked `other_incomes` + `other_income_payments` rows, and sets `remaining_amount = 0.00`, `payment_status = 'paid'`.
3. **Partial Payment:**
   - After selecting the supplier and entering a partial amount `0.01 <= amount < outstanding_balance`, the user clicks **Partial Payment**.
   - Backend validates `supplier_id` and `amountCents`, records the installment, creates the linked `other_incomes` + `other_income_payments` rows, and sets `remaining_amount = expected - paid`, `payment_status = 'partial'`.
4. **Multiple Installments:**
   - Subsequent partial or final payments append new rows to `consolidated_product_income_payments` under the same `settlement_id` (supporting paying by the same or different supplier per installment if needed), summing all non-deleted payments until `paid_amount >= expected_income_amount`.
5. **Zero / Negative Income Guard:**
   - If live `total_income_amount <= 0` (e.g., `price <= cost`), payment creation is rejected with `422` and the **Record Payment** button is hidden/disabled in the UI.
6. **Voiding / Deleting a Payment:**
   - Authorized users can void a mistakenly entered installment from the **Payment History** modal.
   - Inside `DB::transaction()`, the system soft-deletes the `ConsolidatedProductIncomePayment`, soft-deletes its linked `OtherIncomePayment` and `OtherIncome`, and recalculates `paid_amount`, `remaining_amount`, and `payment_status` on the parent settlement.

---

## 5. Integration with the `other_incomes` Table

### 5.1 Atomic Transaction Flow

```mermaid
sequenceDiagram
    autonumber
    actor User as Admin / Accountant
    participant UI as Report Modal (Alpine.js)
    participant Ctrl as ConsolidatedProductQuantityReportController
    participant Svc as ConsolidatedProductIncomePaymentService
    participant DB as MySQL Transaction

    User->>UI: Submits Payment (amount, supplier_id, date, method, request_key)
    UI->>Ctrl: POST /admin/report/consolidated-product-quantity/payments
    Ctrl->>Svc: recordPayment(validated, receiptFile)
    Svc->>DB: BEGIN TRANSACTION
    Svc->>DB: Check payment_request_key (idempotency)
    Svc->>DB: Check overlapping settled periods for (product_id, shop_scope)
    Svc->>DB: Find/Create & lockForUpdate() Settlement row
    Svc->>Svc: Recompute live expected_income_cents from orders
    Svc->>Svc: Verify 0 < amount_cents <= outstanding_cents
    Svc->>DB: Insert consolidated_product_income_payments
    Svc->>DB: Insert other_incomes (source_type + source_id, status=1, payment_status='paid')
    Svc->>DB: Insert other_income_payments
    Svc->>DB: Link other_income_id & other_income_payment_id on payment row
    Svc->>DB: Recalculate settlement paid_amount, remaining_amount, payment_status
    Svc->>DB: COMMIT
    Svc-->>Ctrl: Return payment + updated settlement summary
    Ctrl-->>UI: 200 OK JSON (update row & summary KPIs)
```

### 5.2 Field Mapping (`Consolidated Payment` -> `other_incomes`)
- `category_id`: ID of `consolidated_product_income` category.
- `supplier_id`: selected `supplier_id`.
- `shop_id`: settlement's `shop_id` (`null` if All Shops).
- `title`: `"Supplier Income: {product_code ? product_code . ' - ' : ''}{product_name} ({period_start} to {period_end})"`
- `income_date`: `payment_date` (ensures daily/monthly Other Income reports show income on the exact payment receipt date).
- `calculation_period_start`: `period_start`
- `calculation_period_end`: `period_end`
- `received_amount`: `amount`
- `payment_status`: `'paid'` (matching `OtherIncomeService::syncIncomeBalances()`)
- `reference_no`: user-supplied `reference_no` or fallback to `payment_number`
- `description`: optional user note + system reference (e.g. `Product ID, Payment #, Period`)
- `source_type`: `'consolidated_product_income'`
- `source_id`: `consolidated_product_income_payments.id`
- `status`: `1` (active)
- **Child `other_income_payments` row:** Created simultaneously using `OtherIncomeService::generatePaymentNumber()` (or `PAY-INC-...` format), storing `amount`, `payment_date`, `payment_method`, `reference_no`, `receipt_path`, `receipt_name`, `note`, `created_by`.

### 5.3 Protecting `other_incomes` from Manual Drift
- In `OtherIncomeController` (`onEdit`, `Save`, `storePayment`, `deletePayment`, `delete`, `destroy`, `updateStatus`) and `OtherIncomeService`:
  - Check `$income->isSystemLinked()` (`$income->source_type === 'consolidated_product_income'`).
  - Block direct edits to `received_amount`, adding/deleting installments, or deleting the row from the generic Other Income module (return `422` / redirect with localized message directing the user to manage it via the Consolidated Product Quantity report's Payment History).
  - In `resources/admin/views/pages/otherIncome/index.blade.php` (optional UX polish), display a badge or note on system-generated rows while still allowing viewing/exporting them in Other Income Listing and Other Income Reports.

---

## 6. Payment History Tracking

- **Endpoint:** `GET /admin/report/consolidated-product-quantity/payments`
  - Query params: `product_id`, `from_date`, `to_date`, `shop_id` (optional).
  - Returns:
    - `settlement`: `{ id, product_id, product_code, product_name, shop_id, shop_name, period_start, period_end, total_income_amount, total_paid_amount, outstanding_balance, overpaid_amount, payment_status }`
    - `payments`: ordered list (`payment_date DESC`, `id DESC`) with `id`, `payment_number`, `supplier_id`, `supplier_name`, `amount`, `payment_date`, `payment_method`, `reference_no`, `note`, `receipt_url`, `receipt_name`, `other_income_id`, `created_by_name`, `created_at_formatted`.
- **Auditability:** Because payments and linked Other Income rows use `SoftDeletes`, voided payments remain auditable in the database without counting toward active `paid_amount` or `OtherIncomeReport` totals.

---

## 7. Outstanding Balance Calculation

All balance calculations are performed in **integer cents** to eliminate floating-point rounding drift:

1. **Authoritative Expected Income (in cents):**
   - Computed using the exact order/detail rules of `ConsolidatedProductQuantityReportController::totalAmounts()` scoped to `(product_id, from_date, to_date, shop_id)`.
   - **Important:** When the report table has an active `search` keyword (e.g. searching by a single `invoice_number`), the displayed row reflects the filtered orders, whereas the settlement balance check **always evaluates the full `(product_id, shop_id, from_date, to_date)` period** so partial keyword filters cannot distort a product's true payable balance. The UI will display a clear notice if `search` is active when opening the payment modal.
   - $\text{expectedCents} = \max(0, \text{liveTotalIncomeCents})$
2. **Total Paid (in cents):**
   - $\text{paidCents} = \sum \text{ROUND}(\text{amount} \times 100)$ across active (`deleted_at IS NULL`) rows in `consolidated_product_income_payments` for the settlement.
3. **Outstanding Balance (in cents):**
   - $\text{outstandingCents} = \max(0, \text{expectedCents} - \text{paidCents})$
   - $\text{overpaidCents} = \max(0, \text{paidCents} - \text{expectedCents})$ (non-zero only if orders in a paid period were later cancelled/edited/cost increased).
4. **Report Row & Summary Fields:**
   - Each row gains: `settlement_id`, `total_paid_amount`, `outstanding_balance`, `overpaid_amount`, `payment_status`.
   - `$summary` gains: `total_paid_amount`, `outstanding_balance`.

---

## 8. Payment Statuses (`Unpaid`, `Partially Paid`, `Fully Paid`)

Evaluated consistently in both backend (`ConsolidatedProductIncomeSettlement::resolvePaymentStatus()`) and display helpers:

| Status Code | Label (EN) | Condition (in cents) | Badge Style |
| :--- | :--- | :--- | :--- |
| `unpaid` | `Unpaid` | `paidCents <= 0` | Neutral/Red (`badge-unpaid`) |
| `partial` | `Partially Paid` | `paidCents > 0 && paidCents < expectedCents` | Amber (`badge-partial`) |
| `paid` | `Fully Paid` | `expectedCents > 0 && paidCents >= expectedCents` | Green (`badge-paid`) |

- **Post-Payment Order Changes:** Because report rendering compares persisted `paidCents` against live `expectedCents`:
  - If new orders for that product are placed within the same period after a `paid` status was reached, `expectedCents > paidCents`, so the status automatically shifts to `partial` and exposes the new `outstanding_balance` for follow-up collection.

---

## 9. Backend API & Business Logic Changes

### 9.1 New Files
- `database/migrations/2026_12_xx_000001_create_consolidated_product_income_payment_tables.php`
- `app/Models/ConsolidatedProductIncomeSettlement.php`
- `app/Models/ConsolidatedProductIncomePayment.php`
- `app/Services/ConsolidatedProductIncomePaymentService.php`
- `app/Http/Requests/Admin/Report/StoreConsolidatedProductIncomePaymentRequest.php`

### 9.2 Updated Files
- `app/Models/OtherIncome.php`: add `source_type`, `source_id` to `$fillable` and `isSystemLinked()` helper + `consolidatedPayment()` relation.
- `app/Services/OtherIncomeService.php`: add guard preventing manual edits/deletes on `isSystemLinked()` records; expose `generatePaymentNumber()` (or reuse cleanly).
- `app/Http/Controllers/Admin/OtherIncomeController.php`: block manual update/payment/delete on `isSystemLinked()` records with user-friendly message.
- `app/Http/Controllers/Admin/Report/ConsolidatedProductQuantityReportController.php`:
  - Inject `ConsolidatedProductIncomePaymentService`.
  - Update `index()` and `report()` to merge `total_paid_amount`, `outstanding_balance`, `payment_status`, and optional `payment_status` filter (`all | unpaid | partial | paid`).
  - Add methods:
    - `storePayment(StoreConsolidatedProductIncomePaymentRequest $request)`
    - `paymentHistory(Request $request)`
    - `deletePayment(Request $request, int $paymentId)`
- `routes/admin.php`: register `payments` (`GET`/`POST`) and `payments/{paymentId}` (`DELETE`) under `admin-report-consolidated-product-quantity-*`.
- `app/Support/AdminPermissions.php` & `database/seeders/ConsolidatedProductQuantityPermissionSeeder.php`: register `report-consolidated-product-quantity-payment`.
- `database/seeders/OtherIncomeCategorySeeder.php`: seed `consolidated_product_income` category.

---

## 10. Frontend UI & Excel Export Changes

All UI updates must adhere to `AGENTS.md`, `.agents/rules/datepicker-standards.md`, and `.agents/rules/report-standards.md`:

1. **Filter Bar (`resources/admin/views/pages/report/consolidatedProductQuantity/index.blade.php`):**
   - Add `Payment Status` filter (`All`, `Unpaid`, `Partially Paid`, `Fully Paid`) using standard `.select2Group` + `.select2Reset` + `window.$select2FocusInputSearch()`.
   - Add KPI summary cards (or summary metrics) for **Total Income Amount**, **Total Paid Amount**, and **Outstanding Balance**.
2. **Main Report Table (`index.blade.php`):**
   - Preserve existing columns (`No`, `Product Code`, `Product`, `Category`, `Unit`, `Orders`, `Total Quantity`, `Total Amount`, `Total Income Amount`).
   - Add columns: `Total Paid`, `Outstanding Balance`, `Payment Status`.
   - Update `tfoot` totals row to include `summary->total_paid_amount` and `summary->outstanding_balance`.
   - Update `Actions` cell per row (`d-print-none`):
     - **View Details** (existing)
     - **Record Payment** (`@can('report-consolidated-product-quantity-payment')`, shown when `outstanding_balance > 0`)
     - **Payment History** (shown when `total_paid_amount > 0` or `settlement_id` exists)
3. **Record Payment Modal (`index.blade.php` & `script.blade.php`):**
   - Summary boxes: Product, Period (`from_date` – `to_date`), Shop, `Total Income Amount`, `Already Paid`, `Outstanding Balance`.
   - Search-filter warning banner when `filters.search` is non-empty.
   - Controls:
     - **Supplier** (`select2` backed by `admin-select-supplier`, **required**, starts empty with no `supplier_id` column on `products` — the user manually selects the supplier first before clicking **Partial Payment** or **Full Payment**, using standard `43px` height, `7px` radius, `#cbd5e1` border, and `window.$select2FocusInputSearch()`).
     - **Payment Amount** (`number`, `step="0.01"`, `min="0.01"`, `:max="paymentModal.outstanding_balance"`).
     - **Payment Date** (jQuery UI datepicker initialized in `$nextTick` with `yy-mm-dd`, `changeMonth: true`, `changeYear: true`, `gotoCurrent: true`, `yearRange: '-50:+10'`, scoped popup class `z-index: 9999 !important`).
     - **Payment Method** (`select2`: Cash, Bank Transfer, ABA Pay, Cheque, Credit Note, Other).
     - **Reference No**, **Note**, optional **Receipt File**.
     - **Action Buttons (`Partial Payment` / `Full Payment`):**
       - **Partial Payment**: validates that a supplier is selected and `0 < amount < outstanding_balance`, then submits the partial amount.
       - **Full Payment**: validates that a supplier is selected, auto-sets `amount = outstanding_balance`, and submits full settlement.
       - Both buttons are disabled (or trigger inline validation) if `supplier_id` is empty or while `submittingPayment` is `true`.
   - Hidden/state `payment_request_key` (UUID v4) generated on modal open and retained across retry attempts until success.
   - On success: close modal and reload current MDI tab / page URL so table, KPIs, and pagination reflect the updated payment status.
4. **Payment History Modal (`index.blade.php` & `script.blade.php`):**
   - Displays settlement summary + installment table + Other Income reference link + Void/Delete button (with confirmation prompt and loading guard).
5. **Excel Export (`script.blade.php`):**
   - Preserve `getExportParams()` (including `payment_status` in `allowed` keys), `excel()`, `exportExcel()` alias, local `excel-assets`, and `excel-request` error handling.
   - Append `total_paid_amount`, `outstanding_balance`, and `payment_status` columns and footer totals to `runExcelExport(reportData)` with `$#,##0.00` formatting.
6. **Translations:**
   - Add EN and KM strings to `lang/en/consolidated_product_quantity.php` and `lang/km/consolidated_product_quantity.php` (status labels, modal labels, buttons, validation messages, overlap errors).

---

## 11. Transaction Consistency & Duplicate Payment Prevention

1. **Idempotency (`payment_request_key` + `payment_payload_hash`):**
   - Client generates a UUID `payment_request_key` per payment form open.
   - Backend hashes canonical payload (`product_id`, `supplier_id`, `shop_id`, `from_date`, `to_date`, `amount_cents`, `payment_date`, `payment_method`, `reference_no`).
   - Re-sending the same `payment_request_key` + identical hash returns the already-created payment (`200 OK`) without inserting a second payment or second `other_incomes` row.
   - Re-sending the same `payment_request_key` with a different hash returns `409 Conflict`.
2. **Pessimistic Concurrency Locking (`lockForUpdate()`):**
   - `ConsolidatedProductIncomePaymentService::recordPayment()` creates/fetches the settlement row inside `DB::transaction()` and locks it with `->lockForUpdate()` before checking `outstandingCents` and inserting the payment. Concurrent double-submits cannot overpay.
3. **Database-Level 1:1 Uniqueness:**
   - `UNIQUE(source_type, source_id)` on `other_incomes` + `UNIQUE(other_income_id)` on `consolidated_product_income_payments` + `UNIQUE(payment_request_key)` on `consolidated_product_income_payments`.
4. **Overlapping Period Guard:**
   - Before creating/paying a settlement for `(product_id, shop_scope_id, period_start, period_end)`:
     - Query `consolidated_product_income_settlements` for the same `product_id` where `paid_amount > 0`, `id != currentSettlementId`, `period_start <= requested_period_end`, and `period_end >= requested_period_start`.
     - Treat `shop_scope_id = 0` (All Shops) as overlapping any `shop_scope_id` (and vice versa).
     - If an overlap exists, abort with `422` showing the conflicting settled date range so the same order income cannot be paid twice under overlapping filter ranges.
5. **Atomic Rollback:**
   - All writes (`settlement`, `consolidated_payment`, `other_income`, `other_income_payment`) occur inside one `DB::transaction()`. File storage for uploaded receipts happens inside or cleans up on failure so orphan files/rows are avoided.

---

## 12. Validation & Testing Scenarios

### 12.1 Request & Domain Validation
- `product_id`: required, integer, exists in `products`.
- `supplier_id`: required, integer, exists in `suppliers`.
- `shop_id`: nullable, integer, exists in `shops`.
- `from_date`, `to_date`: required, `date_format:Y-m-d`, `to_date >= from_date`.
- `amount`: required, numeric, `min:0.01`, `multiple_of:0.01`, `<= outstanding_balance` (verified in cents under lock).
- `payment_date`: required, `date_format:Y-m-d`.
- `payment_method`: required, string, `in:Cash,Bank Transfer,ABA Pay,Cheque,Credit Note,Other`.
- `reference_no`: nullable, string, max 100.
- `note`: nullable, string, max 1000.
- `receipt`: nullable, file, max 10MB, `mimes:pdf,jpg,jpeg,png,webp`.
- `payment_request_key`: nullable/required UUID.

### 12.2 Automated Test Scenarios
1. **PHPUnit Feature Suite (`tests/Feature/ConsolidatedProductIncomePaymentTest.php`):**
   - Full payment in a single transaction -> status becomes `paid`, `outstanding_balance = 0.00`, 1 `other_incomes` + 1 `other_income_payments` row created.
   - Sequential partial payments -> `$40` (`partial`, `$60` left) then `$60` (`paid`, `$0` left); `other_incomes` has 2 rows on their respective `payment_date`s; `OtherIncomeReportController` daily/monthly totals match.
   - Missing `supplier_id` validation -> returns `422` when attempting Partial Payment or Full Payment without selecting a supplier.
   - Overpayment attempt (`> outstanding_balance`) -> returns `422`, zero rows written.
   - Zero or negative `total_income_amount` (`price <= cost`) -> payment rejected with `422`.
   - Idempotent retry with same `payment_request_key` + payload -> returns existing record, no duplicate payment or `other_incomes` row.
   - Reused `payment_request_key` with altered amount -> returns `409`/`422`.
   - Overlapping date range / shop scope guard -> blocks paying an overlapping period that already has active payments.
   - Void/delete payment -> soft-deletes payment + linked `OtherIncome` + `OtherIncomePayment`, recalculates settlement back to `partial` or `unpaid`.
   - Direct edit/delete attempt on system-linked `OtherIncome` via `OtherIncomeController` -> blocked (`422` / error).
   - New order added after `paid` settlement -> live `total_income_amount` increases and settlement status reverts to `partial` with the delta as `outstanding_balance`.
   - `payment_status` report filter (`unpaid`, `partial`, `paid`) and `report-consolidated-product-quantity-payment` permission enforcement (`403` when missing).
2. **Existing Regressions & Browser Tests:**
   - Update & run `tests/Feature/ConsolidatedProductQuantityReportTest.php` and `tests/Feature/OtherIncomeCreationTest.php`.
   - Update & run `tests/JavaScript/consolidated-product-quantity.browser.mjs` (verify new table/Excel columns, payment modal datepicker, manual Select2 supplier selection before clicking Partial Payment / Full Payment, payment history modal, MDI tab isolation, and EN/KM localization).

---

## 13. Design Decisions & Confirmation

1. **Product & Supplier Relationship (Confirmed):** No `supplier_id` column will be added to `products`. When making a payment, the user manually selects the supplier in the payment modal before clicking **Partial Payment** or **Full Payment**.
2. **`other_incomes` Granularity (Pending Approval):** Confirm creating **one `other_incomes` row per payment transaction** (recommended because `other_incomes` is cash-basis by `income_date` after `expected_amount`/`remaining_amount` were dropped), rather than one header `other_incomes` row per settlement.
