<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ModulePermission;
use App\Models\User;
use App\Support\AdminPermissions;
use App\Support\PermissionModuleSelection;
use Database\Seeders\AppSettingPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AppSettingCrudAndPermissionTest extends TestCase
{
    private User $manager;
    private User $staff;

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
            $table->string('image')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        (require database_path('migrations/2026_12_17_000002_create_app_settings_table.php'))->up();
        (new PermissionSeeder())->run();
        (require database_path('migrations/2026_12_17_000003_add_app_setting_permissions.php'))->up();

        $this->manager = User::create([
            'name' => 'Permission Manager',
            'email' => 'manager-app-setting@example.test',
            'role' => 'admin',
            'language_preference' => 'en',
        ]);
        $this->manager->givePermissionTo(['user-view', 'user-update']);

        $this->staff = User::create([
            'name' => 'Setting Operator',
            'email' => 'staff-app-setting@example.test',
            'role' => 'staff',
            'language_preference' => 'en',
        ]);
    }

    public function test_app_setting_permissions_seed_under_setting_and_are_manageable_on_user_permission_page(): void
    {
        // Sync catalog endpoint preserves and registers App Setting permissions
        $this->actingAs($this->manager)
            ->postJson(route('admin-user-permission-sync'))
            ->assertOk()
            ->assertJson(['success' => true]);

        $module = ModulePermission::where('name', 'App Setting')->first();
        $this->assertNotNull($module);
        $this->assertSame('Setting', $module->parent_name);

        $modules = ModulePermission::with('permission')->get();
        $tree = PermissionModuleSelection::treeFromMenu($modules);
        $settingsAppGroup = $tree->first(fn ($item) => ($item['label']['en'] ?? null) === 'Setting & Application');
        $this->assertNotNull($settingsAppGroup);

        $settingGroup = $settingsAppGroup['children']->first(fn ($item) => ($item['label']['en'] ?? null) === 'Setting');
        $this->assertNotNull($settingGroup);
        $this->assertContains('App Setting', PermissionModuleSelection::flatten($settingGroup['children'])->pluck('name')->all());

        // Verify on User Management -> Permissions page (EN & KM)
        $enResponse = $this->actingAs($this->manager)
            ->get(route('admin-user-permission', $this->staff->id))
            ->assertOk();
        $enResponse->assertSee('App Setting');
        $enResponse->assertSee('value="app-setting-view"', false);
        $enResponse->assertSee('value="app-setting-create"', false);
        $enResponse->assertSee('value="app-setting-update"', false);
        $enResponse->assertSee('value="app-setting-delete"', false);

        // Grant and persist through existing permission save endpoint
        $this->postJson(route('admin-user-save-permission', $this->staff->id), [
            'permission' => ['app-setting-view', 'app-setting-create', 'app-setting-update', 'app-setting-delete'],
        ])->assertOk();

        $reopened = $this->get(route('admin-user-permission', $this->staff->id))->assertOk();
        $this->assertEqualsCanonicalizing(
            ['app-setting-view', 'app-setting-create', 'app-setting-update', 'app-setting-delete'],
            $reopened['userPermissions']
        );

        // Khmer permission labels render properly inside Setting group
        $this->manager->update(['language_preference' => 'km']);
        $kmResponse = $this->withSession(['locale' => 'km'])
            ->get(route('admin-user-permission', $this->staff->id))
            ->assertOk();
        $kmResponse->assertSee('ការកំណត់កម្មវិធី');
    }

    public function test_sidebar_and_search_menu_hide_app_setting_without_permission(): void
    {
        $this->actingAs($this->staff);

        $sidebar = view('admin::shared.sidebar')->render();
        $search = str_replace('\\/', '/', view('admin::components.search_menu')->render());

        $this->assertStringNotContainsString('admin/app-setting/list/1', $sidebar);
        $this->assertStringNotContainsString('admin/app-setting/list/1', $search);
        $this->get(route('admin-app-setting-list', 1))->assertForbidden();
        $this->get(route('admin-app-setting-create'))->assertForbidden();
    }

    public function test_sidebar_search_menu_and_route_authorization_respect_app_setting_permissions(): void
    {
        // Grant only view permission: visible in Setting menu & search, can list/view, blocked from write actions
        $this->staff->givePermissionTo('app-setting-view');
        $this->actingAs($this->staff);

        $sidebarWith = view('admin::shared.sidebar')->render();
        $searchWith = str_replace('\\/', '/', view('admin::components.search_menu')->render());
        $this->assertStringContainsString('admin/app-setting/list/1', $sidebarWith);
        $this->assertStringContainsString('App Setting', $sidebarWith);
        $this->assertStringContainsString('admin/app-setting/list/1', $searchWith);

        $setting = AppSetting::create([
            'key' => 'invoice.show_logo',
            'value' => '1',
            'status' => AppSetting::STATUS_ACTIVE,
            'user_id' => $this->manager->id,
        ]);

        $this->get(route('admin-app-setting-list', 1))->assertOk();
        $viewResponse = $this->get(route('admin-app-setting-view', $setting->id))->assertOk();
        $viewResponse->assertSee('<div class="as-detail-value">Active</div>', false);
        $viewResponse->assertSee('<div class="as-detail-value as-detail-value--pre">1</div>', false);
        $this->get(route('admin-app-setting-create'))->assertForbidden();
        $this->get(route('admin-app-setting-edit', $setting->id))->assertForbidden();
        $this->post(route('admin-app-setting-save'), ['key' => 'x', 'status' => 1])->assertForbidden();
        $this->post(route('admin-app-setting-save', $setting->id), ['key' => 'invoice.show_logo', 'status' => 1])->assertForbidden();
        $this->post(route('admin-app-setting-status', ['id' => $setting->id, 'status' => 2]))->assertForbidden();
        $this->post(route('admin-app-setting-delete', $setting->id))->assertForbidden();

        // All app-setting routes map via AdminPermissions::forRequest
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (!$name || !str_starts_with($name, 'admin-app-setting-')) {
                continue;
            }
            $params = array_fill_keys($route->parameterNames(), 1);
            $request = Request::create(route($name, $params), $route->methods()[0]);
            $bound = (clone $route)->bind($request);
            $request->setRouteResolver(fn () => $bound);
            $this->assertNotEmpty(AdminPermissions::forRequest($request), $name);
        }
    }

    public function test_app_setting_crud_validation_search_status_and_trash_lifecycle(): void
    {
        $this->staff->givePermissionTo([
            'app-setting-view',
            'app-setting-create',
            'app-setting-update',
            'app-setting-delete',
        ]);
        $this->actingAs($this->staff);

        // Redirect bare list URL to active status
        $this->get(route('admin-app-setting-list'))->assertRedirect(route('admin-app-setting-list', 1));

        // Create form renders Select2 status and localized controls
        foreach (['en', 'km'] as $locale) {
            $this->staff->language_preference = $locale;
            $createPage = $this->withSession(['locale' => $locale])
                ->get(route('admin-app-setting-create'))
                ->assertOk()
                ->assertViewIs('admin::pages.appSetting.store');

            $createPage->assertSee('class="SelectField select2"', false);
            $createPage->assertSee('name="save_opt" value="save_new"', false);
        }
        $this->staff->language_preference = 'en';

        // Create with save_new redirects back to create form
        $this->post(route('admin-app-setting-save'), [
            'key' => '  invoice.prefix  ',
            'value' => 'INV',
            'status' => 1,
            'save_opt' => 'save_new',
        ])->assertRedirect(route('admin-app-setting-create'));

        $created = AppSetting::where('key', 'invoice.prefix')->first();
        $this->assertNotNull($created);
        $this->assertSame('INV', $created->value);
        $this->assertSame($this->staff->id, $created->user_id);
        $this->assertSame('INV', AppSetting::getValue('invoice.prefix'));

        // Duplicate key (trimmed) fails validation
        $this->post(route('admin-app-setting-save'), [
            'key' => 'invoice.prefix',
            'value' => 'REC',
            'status' => 1,
        ])->assertSessionHasErrors('key');

        // Create setting with HTML characters to ensure escaped display in list
        $this->post(route('admin-app-setting-save'), [
            'key' => 'ui.banner<script>',
            'value' => '<script>alert("xss")</script>',
            'status' => 1,
        ])->assertRedirect(route('admin-app-setting-list', 1));

        $listResponse = $this->get(route('admin-app-setting-list', ['status' => 1, 'search' => 'banner']))
            ->assertOk();
        $listResponse->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $listResponse->assertDontSee('<script>alert("xss")</script>', false);

        // Edit & update
        $this->get(route('admin-app-setting-edit', $created->id))
            ->assertOk()
            ->assertDontSee('name="save_opt" value="save_new"', false);

        $this->actingAs($this->manager);
        $this->manager->givePermissionTo(['app-setting-view', 'app-setting-update']);
        $this->post(route('admin-app-setting-save', $created->id), [
            'key' => 'invoice.prefix',
            'value' => 'POS-INV',
            'status' => 1,
        ])->assertRedirect(route('admin-app-setting-list', 1));

        $created->refresh();
        $this->assertSame('POS-INV', $created->value);
        $this->assertSame($this->manager->id, $created->user_id);

        // Read-only view
        $this->get(route('admin-app-setting-view', $created->id))
            ->assertOk()
            ->assertSee('POS-INV');

        // Toggle status via JSON (disable -> enable) and invalid status guard
        $this->actingAs($this->staff);
        $this->postJson(route('admin-app-setting-status', ['id' => $created->id, 'status' => 99]))
            ->assertStatus(422)
            ->assertJson(['message' => 'unsuccess']);

        $this->postJson(route('admin-app-setting-status', ['id' => $created->id, 'status' => 2]))
            ->assertOk()
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertSame(2, $created->fresh()->status);

        $this->get(route('admin-app-setting-list', 2))
            ->assertOk()
            ->assertSee('invoice.prefix');

        // Soft delete -> Trash -> Restore -> Soft delete -> Permanent destroy
        $this->postJson(route('admin-app-setting-delete', $created->id))
            ->assertOk()
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertSoftDeleted('app_settings', ['id' => $created->id]);

        // Duplicate key validation also blocks creating same key while soft-deleted
        $this->post(route('admin-app-setting-save'), [
            'key' => 'invoice.prefix',
            'value' => 'NEW',
            'status' => 1,
        ])->assertSessionHasErrors('key');

        $this->get(route('admin-app-setting-list', 'trash'))
            ->assertOk()
            ->assertSee('invoice.prefix');

        $this->postJson(route('admin-app-setting-restore', $created->id))
            ->assertOk()
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertNotSoftDeleted('app_settings', ['id' => $created->id]);

        $this->postJson(route('admin-app-setting-delete', $created->id))->assertOk();
        $this->postJson(route('admin-app-setting-destroy', $created->id))
            ->assertOk()
            ->assertJson(['message' => 'success', 'status' => 200]);
        $this->assertDatabaseMissing('app_settings', ['id' => $created->id]);
    }
}
