<?php

namespace Tests\Feature;

use App\Models\GeneralTransaction;
use App\Models\User;
use Database\Seeders\GeneralTransactionPermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GeneralTransactionFormTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        require_once database_path('migrations/2026_08_02_231335_create_permission_tables.php');
        (new \CreatePermissionTables())->up();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->string('language_preference')->default('en');
            $table->string('data_access')->default('all');
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        foreach ([
            '2026_12_16_000001_create_general_transactions_table.php',
            '2026_12_16_000002_create_general_transaction_items_table.php',
            '2026_12_17_000001_add_status_to_general_transactions_table.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }

        (new GeneralTransactionPermissionSeeder())->run();

        $user = User::create([
            'name' => 'GT Admin',
            'email' => 'gt-admin@example.test',
            'role' => 'super_admin',
            'language_preference' => 'en',
        ]);
        $user->givePermissionTo([
            'general-transaction-view',
            'general-transaction-create',
            'general-transaction-update',
            'general-transaction-delete',
        ]);
        $this->actingAs($user);
    }

    public function test_create_form_renders_consistent_layout_and_action_buttons(): void
    {
        foreach (['en', 'km'] as $locale) {
            $this->app['auth']->user()->language_preference = $locale;
            $response = $this->withSession(['locale' => $locale])
                ->get(route('admin-general-transaction-create'))
                ->assertOk()
                ->assertViewIs('admin::pages.generalTransaction.store');

            $html = $response->getContent();
            $xpath = $this->xpath($html);

            $this->assertSame(1, $xpath->query('//form[@id="form" and contains(@class, "form-wrapper") and contains(@class, "general-transaction-form")]')->length);
            $this->assertSame(1, $xpath->query('//div[contains(@class, "form-admin")]//div[@class="form-header"]/h3')->length);
            $this->assertSame(1, $xpath->query('//div[@class="form-body"]//div[@class="form-button"]')->length);
            $this->assertSame(1, $xpath->query('//div[@class="form-footer"]')->length);

            $submitBtn = $xpath->query('//div[@class="form-button"]/button[@type="submit" and @color="primary" and not(@name)]')->item(0);
            $this->assertNotNull($submitBtn);
            $this->assertSame(__('global.button.submit'), trim($submitBtn->textContent));

            $saveNewBtn = $xpath->query('//div[@class="form-button"]/button[@type="submit" and @name="save_opt" and @value="save_new" and @color="success"]')->item(0);
            $this->assertNotNull($saveNewBtn);
            $this->assertSame(__('global.button.save_new'), trim($saveNewBtn->textContent));

            $cancelBtn = $xpath->query('//div[@class="form-button"]/button[@type="button" and @color="danger"]')->item(0);
            $this->assertNotNull($cancelBtn);
            $this->assertSame(__('global.button.cancel'), trim($cancelBtn->textContent));

            $statusSelect = $xpath->query('//div[contains(@class, "gt-status-field")]//div[contains(@class, "select2Group")]/select[@name="status" and contains(@class, "select2")]')->item(0);
            $this->assertNotNull($statusSelect);
            $selectedOption = $xpath->query('.//option[@selected]', $statusSelect)->item(0);
            $this->assertNotNull($selectedOption);
            $this->assertSame('1', $selectedOption->getAttribute('value'));
        }
    }

    public function test_edit_form_renders_update_and_cancel_without_save_and_new(): void
    {
        $transaction = GeneralTransaction::create([
            'title' => 'Office Supplies',
            'total_amount' => '25.50',
            'status' => 2,
            'created_by' => auth()->id(),
        ]);
        $transaction->items()->create([
            'remark' => 'Paper reams',
            'amount' => '25.50',
        ]);

        foreach (['en', 'km'] as $locale) {
            $this->app['auth']->user()->language_preference = $locale;
            $response = $this->withSession(['locale' => $locale])
                ->get(route('admin-general-transaction-edit', $transaction->id))
                ->assertOk()
                ->assertViewIs('admin::pages.generalTransaction.store');

            $xpath = $this->xpath($response->getContent());

            $updateBtn = $xpath->query('//div[@class="form-button"]/button[@type="submit" and @color="primary" and not(@name)]')->item(0);
            $this->assertNotNull($updateBtn);
            $this->assertSame(__('global.button.update'), trim($updateBtn->textContent));

            $this->assertSame(0, $xpath->query('//div[@class="form-button"]/button[@name="save_opt"]')->length);

            $cancelBtn = $xpath->query('//div[@class="form-button"]/button[@type="button" and @color="danger"]')->item(0);
            $this->assertNotNull($cancelBtn);
            $this->assertSame(__('global.button.cancel'), trim($cancelBtn->textContent));

            $statusSelect = $xpath->query('//div[contains(@class, "gt-status-field")]//div[contains(@class, "select2Group")]/select[@name="status" and contains(@class, "select2")]')->item(0);
            $this->assertNotNull($statusSelect);
            $selectedOption = $xpath->query('.//option[@selected]', $statusSelect)->item(0);
            $this->assertNotNull($selectedOption);
            $this->assertSame('2', $selectedOption->getAttribute('value'));
        }
    }

    public function test_view_page_renders_edit_and_back_buttons(): void
    {
        $transaction = GeneralTransaction::create([
            'title' => 'Utility Bill',
            'total_amount' => '100.00',
            'status' => 2,
            'created_by' => auth()->id(),
        ]);
        $transaction->items()->create([
            'remark' => 'Electricity',
            'amount' => '100.00',
        ]);

        $response = $this->get(route('admin-general-transaction-view', $transaction->id))
            ->assertOk()
            ->assertViewIs('admin::pages.generalTransaction.store');

        $html = $response->getContent();
        $xpath = $this->xpath($html);

        $this->assertStringContainsString(__('global.form.status.disable'), $html);

        $editBtn = $xpath->query('//div[@class="form-body"]//div[@class="form-button"]/button[@type="button" and @color="primary"]')->item(0);
        $this->assertNotNull($editBtn);
        $this->assertSame(__('global.action.edit'), trim($editBtn->textContent));

        $backBtn = $xpath->query('//div[@class="form-body"]//div[@class="form-button"]/button[@type="button" and @color="danger"]')->item(0);
        $this->assertNotNull($backBtn);
        $this->assertSame(__('global.button.back'), trim($backBtn->textContent));
    }

    public function test_save_and_new_creates_transaction_and_redirects_to_create(): void
    {
        $this->post(route('admin-general-transaction-save'), [
            'title' => 'Petty Cash Refill',
            'status' => 1,
            'items' => [
                ['remark' => 'Water & Coffee', 'amount' => '12.50'],
                ['remark' => 'Adjustment', 'amount' => '-2.50'],
            ],
            'save_opt' => 'save_new',
        ])
            ->assertRedirect(route('admin-general-transaction-create'))
            ->assertSessionHas('success', __('general_transaction.message.create_success'));

        $transaction = GeneralTransaction::sole();
        $this->assertSame('Petty Cash Refill', $transaction->title);
        $this->assertSame(1, $transaction->status);
        $this->assertSame('10.00', (string) $transaction->total_amount);
        $this->assertCount(2, $transaction->items);
    }

    public function test_save_and_update_redirect_to_listing_and_persist_status(): void
    {
        $this->post(route('admin-general-transaction-save'), [
            'title' => 'Delivery Fee',
            'status' => 2,
            'items' => [
                ['remark' => 'Courier', 'amount' => '15.00'],
            ],
        ])
            ->assertRedirect(route('admin-general-transaction-list', 2))
            ->assertSessionHas('success', __('general_transaction.message.create_success'));

        $transaction = GeneralTransaction::sole();
        $this->assertSame(2, $transaction->status);

        $this->post(route('admin-general-transaction-save', $transaction->id), [
            'title' => 'Updated Delivery Fee',
            'status' => 1,
            'items' => [
                ['remark' => 'Courier Updated', 'amount' => '20.00'],
            ],
            'save_opt' => 'save_new',
        ])
            ->assertRedirect(route('admin-general-transaction-list', 1))
            ->assertSessionHas('success', __('general_transaction.message.update_success'));

        $transaction->refresh();
        $this->assertSame('Updated Delivery Fee', $transaction->title);
        $this->assertSame(1, $transaction->status);
        $this->assertSame('20.00', (string) $transaction->total_amount);
    }

    public function test_validation_failure_renders_error_labels_with_old_input(): void
    {
        $response = $this->from(route('admin-general-transaction-create'))
            ->followingRedirects()
            ->post(route('admin-general-transaction-save'), [
                'title' => '',
                'status' => 99,
                'items' => [
                    ['remark' => 'Kept remark', 'amount' => '12.50'],
                ],
            ])
            ->assertOk();

        $xpath = $this->xpath($response->getContent());
        $titleError = $xpath->query('//div[contains(@class, "gt-title-field")]//label[contains(@class, "error")]')->item(0);
        $this->assertNotNull($titleError);
        $this->assertSame(__('general_transaction.validation.title_required'), trim($titleError->textContent));

        $statusError = $xpath->query('//div[contains(@class, "gt-status-field")]//label[contains(@class, "error")]')->item(0);
        $this->assertNotNull($statusError);
        $this->assertSame(__('general_transaction.validation.status_required'), trim($statusError->textContent));
    }

    public function test_listing_tabs_filter_active_disable_and_trash(): void
    {
        $active = GeneralTransaction::create([
            'title' => 'Active Rent Expense',
            'total_amount' => '50.00',
            'status' => 1,
            'created_by' => auth()->id(),
        ]);
        $active->items()->create(['remark' => 'Active item', 'amount' => '50.00']);

        $disabled = GeneralTransaction::create([
            'title' => 'Disabled Stationery Expense',
            'total_amount' => '30.00',
            'status' => 2,
            'created_by' => auth()->id(),
        ]);
        $disabled->items()->create(['remark' => 'Disabled item', 'amount' => '30.00']);

        $trashed = GeneralTransaction::create([
            'title' => 'Trashed Travel Expense',
            'total_amount' => '40.00',
            'status' => 1,
            'created_by' => auth()->id(),
        ]);
        $trashed->items()->create(['remark' => 'Trashed item', 'amount' => '40.00']);
        $trashed->delete();

        $activeResponse = $this->get(route('admin-general-transaction-list', 1))->assertOk();
        $activeHtml = $activeResponse->getContent();
        $activeXpath = $this->xpath($activeHtml);
        $tabs = $activeXpath->query('//div[contains(@class, "header-tab")]//div[@class="tabs"]/a');
        $this->assertSame(3, $tabs->length);
        $this->assertSame(__('global.tab.active'), trim($tabs->item(0)->textContent));
        $this->assertStringContainsString('tabActive', $tabs->item(0)->getAttribute('class'));
        $this->assertSame(__('global.tab.disable'), trim($tabs->item(1)->textContent));
        $this->assertSame(__('global.tab.trash'), trim($tabs->item(2)->textContent));
        $this->assertStringContainsString('Active Rent Expense', $activeHtml);
        $this->assertStringNotContainsString('Disabled Stationery Expense', $activeHtml);
        $this->assertStringNotContainsString('Trashed Travel Expense', $activeHtml);
        $this->assertSame(1, $activeXpath->query('//ul[contains(@class, "dropdown-menu")]//span[normalize-space()="' . __('global.action.disable') . '"]')->length);
        $this->assertSame(0, $activeXpath->query('//ul[contains(@class, "dropdown-menu")]//span[normalize-space()="' . __('global.action.enable') . '"]')->length);

        $disableResponse = $this->get(route('admin-general-transaction-list', 2))->assertOk();
        $disableHtml = $disableResponse->getContent();
        $disableXpath = $this->xpath($disableHtml);
        $disableTabs = $disableXpath->query('//div[contains(@class, "header-tab")]//div[@class="tabs"]/a');
        $this->assertStringContainsString('tabActive', $disableTabs->item(1)->getAttribute('class'));
        $this->assertStringContainsString('Disabled Stationery Expense', $disableHtml);
        $this->assertStringNotContainsString('Active Rent Expense', $disableHtml);
        $this->assertStringNotContainsString('Trashed Travel Expense', $disableHtml);
        $this->assertSame(1, $disableXpath->query('//ul[contains(@class, "dropdown-menu")]//span[normalize-space()="' . __('global.action.enable') . '"]')->length);
        $this->assertSame(0, $disableXpath->query('//ul[contains(@class, "dropdown-menu")]//span[normalize-space()="' . __('global.action.disable') . '"]')->length);

        $trashResponse = $this->get(route('admin-general-transaction-list', 'trash'))->assertOk();
        $trashHtml = $trashResponse->getContent();
        $trashXpath = $this->xpath($trashHtml);
        $trashTabs = $trashXpath->query('//div[contains(@class, "header-tab")]//div[@class="tabs"]/a');
        $this->assertStringContainsString('tabActive', $trashTabs->item(2)->getAttribute('class'));
        $this->assertStringContainsString('Trashed Travel Expense', $trashHtml);
        $this->assertStringNotContainsString('Active Rent Expense', $trashHtml);
        $this->assertStringNotContainsString('Disabled Stationery Expense', $trashHtml);
        $this->assertSame(1, $trashXpath->query('//ul[contains(@class, "dropdown-menu")]//span[normalize-space()="' . __('global.action.restore') . '"]')->length);
        $this->assertSame(1, $trashXpath->query('//ul[contains(@class, "dropdown-menu")]//span[normalize-space()="' . __('global.action.destroy') . '"]')->length);

        $this->getJson(route('admin-general-transaction-report', ['status' => 2]))
            ->assertOk()
            ->assertJsonPath('status', 2)
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.title', 'Disabled Stationery Expense');
    }

    public function test_status_delete_restore_and_destroy_actions_support_json_and_redirects(): void
    {
        $transaction = GeneralTransaction::create([
            'title' => 'Maintenance Bill',
            'total_amount' => '75.00',
            'status' => 1,
            'created_by' => auth()->id(),
        ]);
        $transaction->items()->create(['remark' => 'AC service', 'amount' => '75.00']);

        $this->postJson(route('admin-general-transaction-status', [$transaction->id, 2]))
            ->assertOk()
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertSame(2, $transaction->fresh()->status);

        $this->postJson(route('admin-general-transaction-status', [$transaction->id, 99]))
            ->assertStatus(422)
            ->assertJson(['message' => 'unsuccess']);

        $this->post(route('admin-general-transaction-status', [$transaction->id, 1]))
            ->assertRedirect(route('admin-general-transaction-list', 1));
        $this->assertSame(1, $transaction->fresh()->status);

        $this->postJson(route('admin-general-transaction-delete', $transaction->id))
            ->assertOk()
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertSoftDeleted('general_transactions', ['id' => $transaction->id]);

        $this->postJson(route('admin-general-transaction-restore', $transaction->id))
            ->assertOk()
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertDatabaseHas('general_transactions', ['id' => $transaction->id, 'deleted_at' => null]);

        $this->post(route('admin-general-transaction-delete', $transaction->id))
            ->assertRedirect(route('admin-general-transaction-list', 1));

        $this->postJson(route('admin-general-transaction-destroy', $transaction->id))
            ->assertOk()
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertDatabaseMissing('general_transactions', ['id' => $transaction->id]);
        $this->assertDatabaseCount('general_transaction_items', 0);
    }

    public function test_index_renders_and_applies_search_and_date_filters(): void
    {
        $early = GeneralTransaction::create([
            'title' => 'December Water Bill',
            'total_amount' => '15.00',
            'status' => 1,
            'created_by' => auth()->id(),
        ]);
        $early->items()->create(['remark' => 'Office pantry', 'amount' => '15.00']);
        $early->forceFill(['created_at' => '2026-12-01 09:00:00'])->save();

        $mid = GeneralTransaction::create([
            'title' => 'December Power Bill',
            'total_amount' => '45.00',
            'status' => 1,
            'created_by' => auth()->id(),
        ]);
        $mid->items()->create(['remark' => 'Generator fuel', 'amount' => '45.00']);
        $mid->forceFill(['created_at' => '2026-12-10 14:30:00'])->save();

        $late = GeneralTransaction::create([
            'title' => 'December Internet Bill',
            'total_amount' => '30.00',
            'status' => 1,
            'created_by' => auth()->id(),
        ]);
        $late->items()->create(['remark' => 'Fiber renewal', 'amount' => '30.00']);
        $late->forceFill(['created_at' => '2026-12-20 18:00:00'])->save();

        foreach (['en', 'km'] as $locale) {
            $this->app['auth']->user()->language_preference = $locale;
            $baseHtml = $this->withSession(['locale' => $locale])
                ->get(route('admin-general-transaction-list', 1))
                ->assertOk()
                ->getContent();

            $baseXpath = $this->xpath($baseHtml);
            $this->assertSame(1, $baseXpath->query('//form[contains(@class, "filter") and @method="GET"]//input[@name="search" and @type="search"]')->length);
            $this->assertSame(1, $baseXpath->query('//form[contains(@class, "filter")]//input[@name="from_date" and @type="text" and @x-ref="fromDate" and @autocomplete="off"]')->length);
            $this->assertSame(1, $baseXpath->query('//form[contains(@class, "filter")]//input[@name="to_date" and @type="text" and @x-ref="toDate" and @autocomplete="off"]')->length);
            $this->assertSame(1, $baseXpath->query('//form[contains(@class, "filter")]//button[@type="submit" and contains(@class, "btnSearch")]')->length);
            $this->assertSame(0, $baseXpath->query('//a[contains(@class, "btn-clear-filter")]')->length);
        }

        $filteredHtml = $this->get(route('admin-general-transaction-list', [
            'status' => 1,
            'search' => 'fuel',
            'from_date' => '2026-12-05',
            'to_date' => '2026-12-15',
        ]))->assertOk()->getContent();

        $filteredXpath = $this->xpath($filteredHtml);
        $this->assertSame('fuel', $filteredXpath->query('//input[@name="search"]')->item(0)?->getAttribute('value'));
        $this->assertSame('2026-12-05', $filteredXpath->query('//input[@name="from_date"]')->item(0)?->getAttribute('value'));
        $this->assertSame('2026-12-15', $filteredXpath->query('//input[@name="to_date"]')->item(0)?->getAttribute('value'));

        $clearLink = $filteredXpath->query('//a[contains(@class, "btn-clear-filter")]')->item(0);
        $this->assertNotNull($clearLink);
        $this->assertSame(route('admin-general-transaction-list', 1), $clearLink->getAttribute('href'));

        $this->assertStringContainsString('December Power Bill', $filteredHtml);
        $this->assertStringNotContainsString('December Water Bill', $filteredHtml);
        $this->assertStringNotContainsString('December Internet Bill', $filteredHtml);

        $invalidDateHtml = $this->from(route('admin-general-transaction-list', 1))
            ->followingRedirects()
            ->get(route('admin-general-transaction-list', [
                'status' => 1,
                'from_date' => 'not-a-date',
            ]))
            ->assertOk()
            ->getContent();

        $invalidXpath = $this->xpath($invalidDateHtml);
        $this->assertSame(1, $invalidXpath->query('//span[contains(@class, "gt-filter-error")]')->length);
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);

        return new \DOMXPath($document);
    }
}
