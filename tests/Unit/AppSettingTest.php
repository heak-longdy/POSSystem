<?php

namespace Tests\Unit;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class AppSettingTest extends TestCase
{
    protected object $migration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique()->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        $this->migration = require database_path('migrations/2026_12_17_000002_create_app_settings_table.php');
        $this->migration->up();
    }

    public function test_migration_creates_expected_columns_and_supports_rollback(): void
    {
        $this->assertTrue(Schema::hasTable('app_settings'));
        $this->assertTrue(Schema::hasColumns('app_settings', [
            'id',
            'key',
            'value',
            'status',
            'user_id',
            'created_at',
            'updated_at',
            'deleted_at',
        ]));

        $this->migration->down();
        $this->assertFalse(Schema::hasTable('app_settings'));

        $this->migration->up();
        $this->assertTrue(Schema::hasTable('app_settings'));
    }

    public function test_model_fillable_casts_and_default_status(): void
    {
        $setting = new AppSetting();

        $this->assertSame('app_settings', $setting->getTable());
        $this->assertSame(['key', 'value', 'status', 'user_id'], $setting->getFillable());
        $this->assertSame('integer', $setting->getCasts()['status'] ?? null);
        $this->assertSame('integer', $setting->getCasts()['user_id'] ?? null);
        $this->assertSame(AppSetting::STATUS_ACTIVE, $setting->status);
    }

    public function test_create_populates_authenticated_user_and_resolves_user_relationship(): void
    {
        $user = User::create([
            'name' => 'Config Admin',
            'email' => 'config-admin@example.test',
        ]);

        $this->actingAs($user);

        $setting = AppSetting::create([
            'key' => '  pos.currency_rate  ',
            'value' => '4100',
        ]);

        $this->assertSame('pos.currency_rate', $setting->key);
        $this->assertSame('4100', $setting->value);
        $this->assertSame(AppSetting::STATUS_ACTIVE, $setting->status);
        $this->assertSame($user->id, $setting->user_id);
        $this->assertTrue($setting->isActive());
        $this->assertFalse($setting->isDisabled());
        $this->assertTrue($setting->user->is($user));

        // Relationship still resolves soft-deleted users.
        $user->delete();
        $setting->refresh();
        $this->assertNotNull($setting->user);
        $this->assertSame('Config Admin', $setting->user->name);
    }

    public function test_key_is_globally_unique(): void
    {
        AppSetting::create([
            'key' => 'invoice.prefix',
            'value' => 'INV',
        ]);

        $this->expectException(QueryException::class);

        AppSetting::create([
            'key' => 'invoice.prefix',
            'value' => 'REC',
        ]);
    }

    public function test_empty_key_throws_invalid_argument_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AppSetting::setValue('   ', 'something');
    }

    public function test_invalid_status_throws_invalid_argument_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AppSetting::setValue('invoice.prefix', 'INV', null, 99);
    }

    public function test_get_value_respects_status_soft_deletes_and_falsy_values(): void
    {
        $this->assertSame('default-val', AppSetting::getValue('missing.key', 'default-val'));

        AppSetting::setValue('invoice.separator', '');
        $this->assertSame('', AppSetting::getValue('invoice.separator', '-'));

        AppSetting::setValue('pos.tax_rate', '0');
        $this->assertSame('0', AppSetting::getValue('pos.tax_rate', '10'));

        AppSetting::setValue('optional.note', null);
        $this->assertSame('fallback', AppSetting::getValue('optional.note', 'fallback'));

        $disabled = AppSetting::setValue('feature.beta', 'enabled', null, AppSetting::STATUS_DISABLED);
        $this->assertTrue($disabled->isDisabled());
        $this->assertFalse($disabled->isActive());
        $this->assertSame('off', AppSetting::getValue('feature.beta', 'off'));
        $this->assertFalse(AppSetting::hasKey('feature.beta'));
        $this->assertTrue(AppSetting::hasKey('feature.beta', false));

        // Re-enable
        $disabled->update(['status' => AppSetting::STATUS_ACTIVE]);
        $this->assertSame('enabled', AppSetting::getValue('feature.beta', 'off'));

        // Soft-delete hides the key, and setValue restores + updates without unique key collision.
        $this->assertTrue(AppSetting::removeKey('feature.beta'));
        $this->assertSame('off', AppSetting::getValue('feature.beta', 'off'));
        $this->assertFalse(AppSetting::hasKey('feature.beta', false));

        $restored = AppSetting::setValue('feature.beta', 're-enabled');
        $this->assertSame($disabled->id, $restored->id);
        $this->assertFalse($restored->trashed());
        $this->assertSame('re-enabled', AppSetting::getValue('feature.beta'));
    }

    public function test_typed_getters_and_batch_helpers(): void
    {
        $user1 = User::create(['name' => 'User One', 'email' => 'u1@example.test']);
        $user2 = User::create(['name' => 'User Two', 'email' => 'u2@example.test']);

        AppSetting::setValue('app.name', 'POS Store', $user1->id);
        AppSetting::setValue('exchange.rate', 4100, $user1->id);
        AppSetting::setValue('pin.code', '007', $user1->id);
        AppSetting::setValue('tax.rate', 10.5, $user1->id);
        AppSetting::setValue('invoice.show_logo', true, $user1->id);
        AppSetting::setValue('invoice.auto_print', false, $user1->id);
        AppSetting::setValue('pos.columns', ['sku', 'qty', 'total'], $user2->id);
        AppSetting::setValue('empty.bool', '', $user1->id);
        AppSetting::setValue('bad.bool', 'not-a-bool', $user1->id);
        AppSetting::setValue('bad.int', '4100.5', $user1->id);
        AppSetting::setValue('bad.float', 'abc', $user1->id);
        AppSetting::setValue('bad.array', 'not-json', $user1->id);
        AppSetting::setValue('disabled.key', 'hidden', $user1->id, AppSetting::STATUS_DISABLED);

        $this->assertSame('POS Store', AppSetting::getString('app.name'));
        $this->assertSame(4100, AppSetting::getInt('exchange.rate'));
        $this->assertSame(7, AppSetting::getInt('pin.code'));
        $this->assertSame(-1, AppSetting::getInt('bad.int', -1));
        $this->assertSame(10.5, AppSetting::getFloat('tax.rate'));
        $this->assertSame(1.25, AppSetting::getFloat('bad.float', 1.25));
        $this->assertTrue(AppSetting::getBool('invoice.show_logo'));
        $this->assertFalse(AppSetting::getBool('invoice.auto_print'));
        $this->assertTrue(AppSetting::getBool('empty.bool', true));
        $this->assertFalse(AppSetting::getBool('bad.bool', false));
        $this->assertSame(['sku', 'qty', 'total'], AppSetting::getArray('pos.columns'));
        $this->assertSame(['fallback'], AppSetting::getArray('bad.array', ['fallback']));
        $this->assertSame(['fallback'], AppSetting::getArray('missing.arr', ['fallback']));

        $many = AppSetting::getMany(
            ['app.name', 'exchange.rate', 'disabled.key', 'missing.key'],
            ['disabled.key' => 'def-disabled', 'missing.key' => 'def-missing']
        );
        $this->assertSame([
            'app.name' => 'POS Store',
            'exchange.rate' => '4100',
            'disabled.key' => 'def-disabled',
            'missing.key' => 'def-missing',
        ], $many);

        $all = AppSetting::allActive();
        $this->assertArrayHasKey('app.name', $all);
        $this->assertArrayNotHasKey('disabled.key', $all);

        $this->assertSame(12, AppSetting::active()->count());
        $this->assertSame(1, AppSetting::disabled()->count());
        $this->assertSame(1, AppSetting::forKey(' app.name ')->count());
        $this->assertSame(2, AppSetting::forKeys(['app.name', 'pos.columns', 'disabled.key'])->active()->count());
        $this->assertSame(0, AppSetting::forKeys([])->count());
        $this->assertFalse(AppSetting::removeKey('   '));
        $this->assertFalse(AppSetting::removeKey('nonexistent.key'));
    }

    public function test_set_value_updates_user_id_when_provided_or_authenticated(): void
    {
        $user1 = User::create(['name' => 'First', 'email' => 'first@example.test']);
        $user2 = User::create(['name' => 'Second', 'email' => 'second@example.test']);

        $this->actingAs($user1);
        $setting = AppSetting::setValue('receipt.footer', 'Thank you');
        $this->assertSame($user1->id, $setting->user_id);

        $this->actingAs($user2);
        $updated = AppSetting::setValue('receipt.footer', 'See you again');
        $this->assertSame($setting->id, $updated->id);
        $this->assertSame('See you again', $updated->value);
        $this->assertSame($user2->id, $updated->user_id);

        // Explicit user_id overrides authenticated user.
        $explicit = AppSetting::setValue('receipt.footer', 'Override', $user1->id);
        $this->assertSame($user1->id, $explicit->user_id);

        // Unauthenticated update without explicit user_id preserves existing user_id.
        auth()->logout();
        $cliUpdated = AppSetting::setValue('receipt.footer', 'CLI Update');
        $this->assertSame($user1->id, $cliUpdated->user_id);
        $this->assertSame('CLI Update', AppSetting::getValue('receipt.footer'));
    }

    public function test_global_app_setting_helpers_query_dynamically_by_key(): void
    {
        AppSetting::setValue('SHOP_CURRENCY', 'KHR');
        AppSetting::setValue('DISABLED_SETTING', 'secret', null, AppSetting::STATUS_DISABLED);
        AppSetting::setValue('DYNAMIC_TYPES', "Salary* ប្រាក់ខែ\nBonus* ប្រាក់លើកទឹកចិត្ត\nOT:Overtime");

        $this->assertSame('KHR', app_setting('SHOP_CURRENCY'));
        $this->assertSame('USD', app_setting('MISSING_KEY', 'USD'));
        $this->assertSame('fallback', app_setting('DISABLED_SETTING', 'fallback'));

        $options = app_setting_options('DYNAMIC_TYPES');
        $this->assertCount(3, $options);
        $this->assertSame('Salary', $options[0]->value);
        $this->assertSame('ប្រាក់ខែ', $options[0]->label());
        $this->assertSame('Bonus', $options[1]->value);
        $this->assertSame('ប្រាក់លើកទឹកចិត្ត', $options[1]->label());
        $this->assertSame('OT', $options[2]->value);
        $this->assertSame('Overtime', $options[2]->label());

        $this->assertSame('ប្រាក់ខែ', app_setting_label('DYNAMIC_TYPES', 'Salary'));
        $this->assertSame('Overtime', app_setting_label('DYNAMIC_TYPES', 'ot'));
        $this->assertSame('--', app_setting_label('DYNAMIC_TYPES', null));

        // Falls back cleanly to defaults when table does not exist or key is disabled.
        $fallbackOptions = app_setting_options('MISSING_OPTIONS', ['A', 'B'], ['a' => 'Alpha']);
        $this->assertSame('Alpha', $fallbackOptions[0]->label());
        $this->assertSame('B', $fallbackOptions[1]->label());

        Schema::dropIfExists('app_settings');
        $this->assertSame('USD', app_setting('SHOP_CURRENCY', 'USD'));
        $tableMissingOptions = app_setting_options('DYNAMIC_TYPES', ['Default']);
        $this->assertCount(1, $tableMissingOptions);
        $this->assertSame('Default', $tableMissingOptions[0]->value);
    }
}
