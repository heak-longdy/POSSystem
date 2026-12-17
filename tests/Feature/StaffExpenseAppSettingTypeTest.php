<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Staff;
use App\Models\StaffExpense;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StaffExpenseAppSettingTypeTest extends TestCase
{
    private User $admin;
    private Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique()->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->string('language_preference')->default('en');
            $table->string('data_access')->default('all');
            $table->string('image')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        (require database_path('migrations/2026_08_02_000002_create_staffs_table.php'))->up();
        (require database_path('migrations/2026_08_03_000001_create_staff_expenses_table.php'))->up();
        (require database_path('migrations/2026_12_17_000002_create_app_settings_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_seed_default_expense_type_app_setting.php'))->up();

        (new PermissionSeeder())->run();

        $this->admin = User::create([
            'name' => 'Expense Admin',
            'email' => 'expense-admin@example.test',
            'role' => 'admin',
            'language_preference' => 'en',
        ]);
        $this->admin->givePermissionTo([
            'staff-expense-view',
            'staff-expense-create',
            'staff-expense-update',
            'staff-expense-delete',
            'staff-expense-excel',
        ]);

        $this->staff = Staff::create([
            'name' => 'Dara Sok',
            'phone_number' => '012999888',
            'status' => 1,
        ]);

        $this->actingAs($this->admin);
    }

    public function test_default_expense_type_migration_seeds_app_setting_without_overwriting_existing(): void
    {
        $seeded = AppSetting::where('key', StaffExpense::EXPENSE_TYPE_SETTING_KEY)->first();
        $this->assertNotNull($seeded);
        $this->assertSame(AppSetting::STATUS_ACTIVE, $seeded->status);
        $this->assertSame(['Salary', 'Bonus', 'Deduction', 'Other'], AppSetting::getArray(StaffExpense::EXPENSE_TYPE_SETTING_KEY));

        // Re-running the seeder migration must preserve administrator changes.
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, ['Salary', 'Overtime'], $this->admin->id);
        (require database_path('migrations/2026_12_17_000004_seed_default_expense_type_app_setting.php'))->up();

        $this->assertSame(['Salary', 'Overtime'], AppSetting::getArray(StaffExpense::EXPENSE_TYPE_SETTING_KEY));
    }

    public function test_expense_type_options_parse_supported_app_setting_formats_and_fallback(): void
    {
        // 1. JSON array of strings (with Khmer translation preserved for built-in types)
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, ['Salary', 'Overtime', 'Allowance'], $this->admin->id);
        $this->assertSame(['Salary', 'Overtime', 'Allowance'], StaffExpense::expenseTypeValues());

        app()->setLocale('km');
        $kmOptions = StaffExpense::expenseTypeOptions();
        $this->assertSame('ប្រាក់ខែ', $kmOptions[0]->label());
        $this->assertSame('Overtime', $kmOptions[1]->label());
        app()->setLocale('en');

        // 2. JSON key-value object
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, ['Salary' => 'Monthly Salary', 'OT' => 'Overtime Pay'], $this->admin->id);
        $mapOptions = StaffExpense::expenseTypeOptions();
        $this->assertSame('Salary', $mapOptions[0]->value);
        $this->assertSame('Monthly Salary', $mapOptions[0]->label());
        $this->assertSame('OT', $mapOptions[1]->value);
        $this->assertSame('Overtime Pay', $mapOptions[1]->label());

        // 3. JSON list of objects
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, [
            ['value' => 'Travel', 'label' => 'Travel Allowance'],
            ['value' => 'Meal', 'label' => 'Meal Support'],
        ], $this->admin->id);
        $objOptions = StaffExpense::expenseTypeOptions();
        $this->assertSame(['Travel', 'Meal'], StaffExpense::expenseTypeValues());
        $this->assertSame('Travel Allowance', $objOptions[0]->label());

        // 4. Asterisk (*) key-label separator, comma / newline delimited strings, and JSON list items
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, "Salary* ប្រាក់ខែ, Bonus*ប្រាក់លើកទឹកចិត្ត\nOvertime* Overtime Pay", $this->admin->id);
        $asteriskOptions = StaffExpense::expenseTypeOptions();
        $this->assertSame(['Salary', 'Bonus', 'Overtime'], StaffExpense::expenseTypeValues());
        $this->assertSame('ប្រាក់ខែ', $asteriskOptions[0]->label());
        $this->assertSame('ប្រាក់លើកទឹកចិត្ត', $asteriskOptions[1]->label());
        $this->assertSame('Overtime Pay', $asteriskOptions[2]->label());

        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, ['Salary* ប្រាក់ខែ', 'Deduction* ការកាត់ប្រាក់'], $this->admin->id);
        $jsonAsterisk = StaffExpense::expenseTypeOptions();
        $this->assertSame(['Salary', 'Deduction'], StaffExpense::expenseTypeValues());
        $this->assertSame('ប្រាក់ខែ', $jsonAsterisk[0]->label());
        $this->assertSame('ការកាត់ប្រាក់', $jsonAsterisk[1]->label());

        // 5. Colon / equals delimited string
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, "Salary, Bonus\nOvertime:Overtime Pay", $this->admin->id);
        $delimited = StaffExpense::expenseTypeOptions();
        $this->assertSame(['Salary', 'Bonus', 'Overtime'], StaffExpense::expenseTypeValues());
        $this->assertSame('Overtime Pay', $delimited[2]->label());

        // 6. Global dynamic helper queries EXPENSE_TYPE by key
        $globalRaw = app_setting(StaffExpense::EXPENSE_TYPE_SETTING_KEY);
        $this->assertSame("Salary, Bonus\nOvertime:Overtime Pay", $globalRaw);
        $globalOptions = app_setting_options(StaffExpense::EXPENSE_TYPE_SETTING_KEY);
        $this->assertCount(3, $globalOptions);
        $this->assertSame('Overtime Pay', $globalOptions[2]->label());

        // 7. Disabled or soft-deleted EXPENSE_TYPE falls back to built-in defaults
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, ['CustomOnly'], $this->admin->id, AppSetting::STATUS_DISABLED);
        $this->assertSame(StaffExpense::DEFAULT_EXPENSE_TYPES, StaffExpense::expenseTypeValues());

        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, ['CustomOnly'], $this->admin->id, AppSetting::STATUS_ACTIVE);
        $this->assertSame(['CustomOnly'], StaffExpense::expenseTypeValues());
        AppSetting::removeKey(StaffExpense::EXPENSE_TYPE_SETTING_KEY);
        $this->assertSame(StaffExpense::DEFAULT_EXPENSE_TYPES, StaffExpense::expenseTypeValues());
    }

    public function test_staff_expense_forms_filters_validation_and_export_use_app_setting_expense_type(): void
    {
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, [
            'Salary' => 'Salary',
            'Deduction' => 'Deduction',
            'Overtime' => 'Overtime Pay',
        ], $this->admin->id);

        // Create form shows EXPENSE_TYPE options
        $createRes = $this->get(route('admin-staff-expense-create'))->assertOk();
        $createRes->assertSee('value="Overtime"', false);
        $createRes->assertSee('Overtime Pay');
        $createRes->assertDontSee('value="Bonus"', false);

        // List filter popover shows EXPENSE_TYPE options
        $listRes = $this->get(route('admin-staff-expense-list', 1))->assertOk();
        $listRes->assertSee('value="Overtime"', false);
        $listRes->assertSee('Overtime Pay');
        $listRes->assertDontSee('value="Bonus"', false);

        // Validation rejects value not in EXPENSE_TYPE
        $this->post(route('admin-staff-expense-save'), [
            'staff_id' => $this->staff->id,
            'type' => 'Bonus',
            'amount' => '25.00',
            'expense_date' => '2026-12-17',
            'status' => 1,
        ])->assertSessionHasErrors('type');

        // Saving custom EXPENSE_TYPE succeeds and renders properly across list, history, and export
        $this->post(route('admin-staff-expense-save'), [
            'staff_id' => $this->staff->id,
            'type' => 'Overtime',
            'amount' => '45.50',
            'expense_date' => '2026-12-17',
            'description' => 'Weekend shift',
            'status' => 1,
        ])->assertRedirect(route('admin-staff-expense-list', 1));

        $expense = StaffExpense::where('type', 'Overtime')->first();
        $this->assertNotNull($expense);
        $this->assertSame('Overtime Pay', $expense->type_label);
        $this->assertStringContainsString('Overtime Pay', $expense->type_badge);
        $this->assertStringContainsString('+$45.50', $expense->formatted_amount);

        // Staff history page renders dynamic type filter and row without enum crash
        $historyRes = $this->get(route('admin-staff-expense-staff-history', $this->staff->id))->assertOk();
        $historyRes->assertSee('Overtime Pay');

        // CSV export uses configured label
        $csv = $this->get(route('admin-staff-expense-export', ['status' => 1, 'type' => 'Overtime']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Overtime Pay', $csv);

        // If Overtime is later removed from EXPENSE_TYPE, editing the old record preserves its selected option
        AppSetting::setValue(StaffExpense::EXPENSE_TYPE_SETTING_KEY, ['Salary', 'Deduction'], $this->admin->id);
        $editRes = $this->get(route('admin-staff-expense-edit', $expense->id))->assertOk();
        $editRes->assertSee('<option value="Overtime" selected>', false);
    }

    public function test_staff_expense_uses_key_and_label_from_asterisk_format(): void
    {
        AppSetting::setValue(
            StaffExpense::EXPENSE_TYPE_SETTING_KEY,
            "Salary* ប្រាក់ខែ\nBonus* ប្រាក់លើកទឹកចិត្ត",
            $this->admin->id
        );

        $createRes = $this->get(route('admin-staff-expense-create'))->assertOk();
        $createRes->assertSee('<option value="Salary" >', false);
        $createRes->assertSee('ប្រាក់ខែ');
        $createRes->assertSee('<option value="Bonus" >', false);
        $createRes->assertSee('ប្រាក់លើកទឹកចិត្ត');

        $this->post(route('admin-staff-expense-save'), [
            'staff_id' => $this->staff->id,
            'type' => 'Salary',
            'amount' => '300.00',
            'expense_date' => '2026-12-17',
            'status' => 1,
        ])->assertRedirect(route('admin-staff-expense-list', 1));

        $saved = StaffExpense::where('type', 'Salary')->first();
        $this->assertNotNull($saved);
        $this->assertSame('Salary', $saved->type);
        $this->assertSame('ប្រាក់ខែ', $saved->type_label);
        $this->assertStringContainsString('ប្រាក់ខែ', $saved->type_badge);
    }
}
