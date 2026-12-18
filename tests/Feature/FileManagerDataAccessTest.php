<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FileManagerDataAccessTest extends TestCase
{
    private User $superAdmin;
    private User $allAccessUser;
    private User $ownUser1;
    private User $ownUser2;
    private User $noPermAllUser;

    /** @var array<int, string> */
    private array $createdDiskFiles = [];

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
            $table->string('data_access')->default('own');
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        (require database_path('migrations/2022_05_10_134009_create_file_managers_table.php'))->up();
        (require database_path('migrations/2022_05_10_134254_create_folders_table.php'))->up();

        (new PermissionSeeder())->run();

        $fileManagerPerms = [
            'file-manager-view',
            'file-manager-create',
            'file-manager-update',
            'file-manager-delete',
        ];

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'role' => 'super_admin',
            'data_access' => 'own',
            'status' => 1,
        ]);

        $this->allAccessUser = User::create([
            'name' => 'All Access User',
            'email' => 'all@example.test',
            'role' => 'admin',
            'data_access' => 'all',
            'status' => 1,
        ]);
        $this->allAccessUser->syncPermissions($fileManagerPerms);

        $this->ownUser1 = User::create([
            'name' => 'Own User 1',
            'email' => 'own1@example.test',
            'role' => 'admin',
            'data_access' => 'own',
            'status' => 1,
        ]);
        $this->ownUser1->syncPermissions($fileManagerPerms);

        $this->ownUser2 = User::create([
            'name' => 'Own User 2',
            'email' => 'own2@example.test',
            'role' => 'staff',
            'data_access' => 'own',
            'status' => 1,
        ]);
        $this->ownUser2->syncPermissions($fileManagerPerms);

        $this->noPermAllUser = User::create([
            'name' => 'No Perm All User',
            'email' => 'noperm@example.test',
            'role' => 'admin',
            'data_access' => 'all',
            'status' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdDiskFiles as $path) {
            if (File::exists($path)) {
                File::delete($path);
            }
        }

        parent::tearDown();
    }

    private function insertFolder(?int $userId, string $name, ?int $parentId = null, bool $trashed = false): int
    {
        return DB::table('folders')->insertGetId([
            'user_id' => $userId,
            'parent_id' => $parentId,
            'name' => $name,
            'is_hidden' => 0,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => $trashed ? now() : null,
        ]);
    }

    private function insertFile(?int $userId, string $name, ?int $folderId = null, bool $trashed = false, string $relativePath = '/nonexistent/sample.png'): int
    {
        return DB::table('file_managers')->insertGetId([
            'user_id' => $userId,
            'folder_id' => $folderId,
            'name' => $name,
            'path' => $relativePath,
            'size' => '100',
            'extension' => 'png',
            'is_hidden' => 0,
            'is_image' => 1,
            'is_audio' => 0,
            'is_video' => 0,
            'is_document' => 0,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => $trashed ? now() : null,
        ]);
    }

    public function test_own_access_user_only_sees_and_searches_own_files_folders_and_trash(): void
    {
        $ownFolder = $this->insertFolder($this->ownUser1->id, 'SharedName');
        $otherFolder = $this->insertFolder($this->ownUser2->id, 'SharedName');
        $legacyFolder = $this->insertFolder(null, 'SharedNameLegacy');

        $ownTrashFolder = $this->insertFolder($this->ownUser1->id, 'OwnTrashFolder', null, true);
        $otherTrashFolder = $this->insertFolder($this->ownUser2->id, 'OtherTrashFolder', null, true);

        $ownRootFile = $this->insertFile($this->ownUser1->id, 'Report-One');
        $otherRootFile = $this->insertFile($this->ownUser2->id, 'Report-Two');
        $legacyRootFile = $this->insertFile(null, 'Report-Legacy');

        $ownSubFile = $this->insertFile($this->ownUser1->id, 'Nested-Own', $ownFolder);
        $otherSubFile = $this->insertFile($this->ownUser2->id, 'Nested-Other', $otherFolder);

        $ownTrashFile = $this->insertFile($this->ownUser1->id, 'Trash-Own', null, true);
        $otherTrashFile = $this->insertFile($this->ownUser2->id, 'Trash-Other', null, true);

        $this->actingAs($this->ownUser1);

        // Root listing (first)
        $rootResp = $this->getJson(route('admin-file-manager-first'))->assertOk()->json();
        $this->assertSame([$ownFolder], array_column($rootResp['folders'], 'id'));
        $this->assertSame([$ownRootFile], array_column($rootResp['files']['data'], 'id'));

        // Search listing (q)
        $searchResp = $this->getJson(route('admin-file-manager-first', ['q' => 'Report']))->assertOk()->json();
        $this->assertSame([$ownRootFile], array_column($searchResp['files']['data'], 'id'));

        $nestedSearchResp = $this->getJson(route('admin-file-manager-first', ['q' => 'Nested']))->assertOk()->json();
        $this->assertSame([$ownSubFile], array_column($nestedSearchResp['files']['data'], 'id'));

        // Paginated files endpoint
        $filesResp = $this->getJson(route('admin-file-manager-files'))->assertOk()->json();
        $this->assertSame([$ownRootFile], array_column($filesResp['files']['data'], 'id'));

        // Folders endpoint (scoped to user_id; excludes other users' and legacy folders)
        $foldersResp = $this->getJson(route('admin-file-manager-folders'))->assertOk()->json();
        $this->assertEqualsCanonicalizing([$ownFolder, $ownTrashFolder], array_column($foldersResp['data'], 'id'));

        // Trash listing (first + files)
        $trashResp = $this->getJson(route('admin-file-manager-first', ['only_trash' => true]))->assertOk()->json();
        $this->assertSame([$ownTrashFolder], array_column($trashResp['folders'], 'id'));
        $this->assertSame([$ownTrashFile], array_column($trashResp['files']['data'], 'id'));

        $trashFilesResp = $this->getJson(route('admin-file-manager-files', ['only_trash' => true]))->assertOk()->json();
        $this->assertSame([$ownTrashFile], array_column($trashFilesResp['files']['data'], 'id'));

        // Direct folder_id / parent_id probing against unowned folder returns 403
        $this->getJson(route('admin-file-manager-first', ['folder_id' => $otherFolder]))->assertForbidden();
        $this->getJson(route('admin-file-manager-files', ['folder_id' => $otherFolder]))->assertForbidden();
        $this->getJson(route('admin-file-manager-folders', ['parent_id' => $otherFolder]))->assertForbidden();
        $this->getJson(route('admin-file-manager-first', ['folder_id' => $legacyFolder]))->assertForbidden();

        // Admin with data_access = 'all' sees all active records including legacy
        $this->actingAs($this->allAccessUser);
        $allResp = $this->getJson(route('admin-file-manager-first'))->assertOk()->json();
        $folderIds = array_column($allResp['folders'], 'id');
        $fileIds = array_column($allResp['files']['data'], 'id');
        $this->assertEqualsCanonicalizing([$ownFolder, $otherFolder, $legacyFolder], $folderIds);
        $this->assertEqualsCanonicalizing([$ownRootFile, $otherRootFile, $legacyRootFile], $fileIds);

        // Super admin always sees all records unconditionally (even with data_access = 'own')
        $this->actingAs($this->superAdmin);
        $superTrashResp = $this->getJson(route('admin-file-manager-first', ['only_trash' => true]))->assertOk()->json();
        $this->assertEqualsCanonicalizing([$ownTrashFolder, $otherTrashFolder], array_column($superTrashResp['folders'], 'id'));
        $this->assertEqualsCanonicalizing([$ownTrashFile, $otherTrashFile], array_column($superTrashResp['files']['data'], 'id'));
        $this->getJson(route('admin-file-manager-first', ['folder_id' => $otherFolder]))->assertOk();
        $this->assertSame([$otherSubFile], array_column(
            $this->getJson(route('admin-file-manager-files', ['folder_id' => $otherFolder]))->assertOk()->json()['files']['data'],
            'id'
        ));
    }

    public function test_own_access_user_folder_creation_uniqueness_and_upload_guards(): void
    {
        $ownFolder = $this->insertFolder($this->ownUser1->id, 'Invoices');
        $otherFolder = $this->insertFolder($this->ownUser2->id, 'Receipts');

        $this->actingAs($this->ownUser1);

        // Own user CAN create a folder with the same name as another user's hidden folder
        $this->postJson(route('admin-file-manager-create-folder'), [
            'name' => 'Receipts',
        ])->assertOk()->assertJsonPath('message', 'folder_created');

        // Own user CANNOT create a duplicate within their own folders at the same parent
        $this->postJson(route('admin-file-manager-create-folder'), [
            'name' => 'Invoices',
        ])->assertUnprocessable();

        // Own user CANNOT create a subfolder inside another user's folder
        $this->postJson(route('admin-file-manager-create-folder'), [
            'name' => 'ChildFolder',
            'parent_id' => $otherFolder,
        ])->assertForbidden();

        // Own user CANNOT upload a file into another user's folder
        $this->postJson(route('admin-file-manager-upload'), [
            'file' => UploadedFile::fake()->image('blocked.png'),
            'folder_id' => $otherFolder,
        ])->assertForbidden();

        // Own user CAN upload into their own folder and creator user_id is recorded
        $this->postJson(route('admin-file-manager-upload'), [
            'file' => UploadedFile::fake()->image('allowed.png'),
            'folder_id' => $ownFolder,
        ])->assertOk()->assertJsonPath('message', 'file_uploaded');

        $uploaded = DB::table('file_managers')->where('folder_id', $ownFolder)->first();
        $this->assertNotNull($uploaded);
        $this->assertSame($this->ownUser1->id, (int) $uploaded->user_id);
        $this->createdDiskFiles[] = public_path('file_manager' . $uploaded->path);

        // All-access user enforces global active uniqueness at shared parent level
        $this->actingAs($this->allAccessUser);
        $this->postJson(route('admin-file-manager-create-folder'), [
            'name' => 'Invoices',
        ])->assertUnprocessable();
    }

    public function test_own_access_user_receives_403_on_unowned_single_item_mutations(): void
    {
        $otherFolder = $this->insertFolder($this->ownUser2->id, 'User2Folder');
        $otherFilePath = '/fm-test-keep-' . uniqid() . '.png';
        $fullOtherPath = public_path('file_manager' . $otherFilePath);
        File::ensureDirectoryExists(dirname($fullOtherPath));
        File::put($fullOtherPath, 'keep-me');
        $this->createdDiskFiles[] = $fullOtherPath;

        $otherFile = $this->insertFile($this->ownUser2->id, 'User2File', $otherFolder, false, $otherFilePath);

        $this->actingAs($this->ownUser1);

        // Rename unowned folder -> 403
        $this->postJson(route('admin-file-manager-rename-folder'), [
            'folder_id' => $otherFolder,
            'name' => 'Hijacked',
        ])->assertForbidden();
        $this->assertSame('User2Folder', DB::table('folders')->where('id', $otherFolder)->value('name'));

        // Soft-delete and permanent-delete unowned file -> 403
        $this->deleteJson(route('admin-file-manager-delete-file'), [
            'file_id' => $otherFile,
            'to_trash' => 'true',
        ])->assertForbidden();
        $this->deleteJson(route('admin-file-manager-delete-file'), [
            'file_id' => $otherFile,
            'to_trash' => 'false',
        ])->assertForbidden();
        $this->assertNull(DB::table('file_managers')->where('id', $otherFile)->value('deleted_at'));
        $this->assertTrue(File::exists($fullOtherPath));

        // Soft-delete and permanent-delete unowned folder -> 403
        $this->deleteJson(route('admin-file-manager-delete-folder'), [
            'folder_id' => $otherFolder,
            'to_trash' => 'true',
        ])->assertForbidden();
        $this->deleteJson(route('admin-file-manager-delete-folder'), [
            'folder_id' => $otherFolder,
            'to_trash' => 'false',
        ])->assertForbidden();
        $this->assertNull(DB::table('folders')->where('id', $otherFolder)->value('deleted_at'));

        // All-access user can rename other user's folder while preserving original creator user_id
        $this->actingAs($this->allAccessUser);
        $this->postJson(route('admin-file-manager-rename-folder'), [
            'folder_id' => $otherFolder,
            'name' => 'RenamedByAdmin',
        ])->assertOk()->assertJsonPath('message', 'folder_updated');
        $updatedFolder = DB::table('folders')->where('id', $otherFolder)->first();
        $this->assertSame('RenamedByAdmin', $updatedFolder->name);
        $this->assertSame($this->ownUser2->id, (int) $updatedFolder->user_id);
    }

    public function test_bulk_trash_delete_and_restore_are_scoped_to_user_data_access(): void
    {
        $ownTrashFolder = $this->insertFolder($this->ownUser1->id, 'OwnTrashFolder', null, true);
        $otherTrashFolder = $this->insertFolder($this->ownUser2->id, 'OtherTrashFolder', null, true);

        $ownDiskRel = '/fm-test-own-' . uniqid() . '.png';
        $otherDiskRel = '/fm-test-other-' . uniqid() . '.png';
        $ownDiskFull = public_path('file_manager' . $ownDiskRel);
        $otherDiskFull = public_path('file_manager' . $otherDiskRel);
        File::ensureDirectoryExists(dirname($ownDiskFull));
        File::put($ownDiskFull, 'own');
        File::put($otherDiskFull, 'other');
        $this->createdDiskFiles[] = $ownDiskFull;
        $this->createdDiskFiles[] = $otherDiskFull;

        $ownTrashFile = $this->insertFile($this->ownUser1->id, 'OwnTrashFile', null, true, $ownDiskRel);
        $otherTrashFile = $this->insertFile($this->ownUser2->id, 'OtherTrashFile', null, true, $otherDiskRel);

        $this->actingAs($this->ownUser1);

        // Selected restore containing unowned item -> 403 and atomic (own item stays trashed)
        $this->putJson(route('admin-file-manager-restore-all'), [
            'all' => '',
            'data' => [
                ['id' => $ownTrashFile, 'folder_id' => null],
                ['id' => $otherTrashFile, 'folder_id' => null],
            ],
        ])->assertForbidden();
        $this->assertNotNull(DB::table('file_managers')->where('id', $ownTrashFile)->value('deleted_at'));
        $this->assertNotNull(DB::table('file_managers')->where('id', $otherTrashFile)->value('deleted_at'));

        // Bulk restore all -> restores ONLY own trashed file and folder
        $this->putJson(route('admin-file-manager-restore-all'), [
            'all' => true,
        ])->assertOk()->assertJsonPath('message', 'all_restored');

        $this->assertNull(DB::table('file_managers')->where('id', $ownTrashFile)->value('deleted_at'));
        $this->assertNull(DB::table('folders')->where('id', $ownTrashFolder)->value('deleted_at'));
        $this->assertNotNull(DB::table('file_managers')->where('id', $otherTrashFile)->value('deleted_at'));
        $this->assertNotNull(DB::table('folders')->where('id', $otherTrashFolder)->value('deleted_at'));

        // Move own items back to trash
        $this->deleteJson(route('admin-file-manager-delete-file'), ['file_id' => $ownTrashFile, 'to_trash' => 'true'])->assertOk();
        $this->deleteJson(route('admin-file-manager-delete-folder'), ['folder_id' => $ownTrashFolder, 'to_trash' => 'true'])->assertOk();

        // Selected delete containing unowned item -> 403 and atomic (neither DB rows nor files deleted)
        $this->deleteJson(route('admin-file-manager-delete-all'), [
            'all' => false,
            'data' => [
                ['id' => $ownTrashFile, 'folder_id' => null, 'path' => $otherDiskRel],
                ['id' => $otherTrashFolder, 'parent_id' => null],
            ],
        ])->assertForbidden();
        $this->assertDatabaseHas('file_managers', ['id' => $ownTrashFile]);
        $this->assertDatabaseHas('folders', ['id' => $otherTrashFolder]);
        $this->assertTrue(File::exists($ownDiskFull));
        $this->assertTrue(File::exists($otherDiskFull));

        // Bulk delete all -> permanently deletes ONLY own trashed items
        $this->deleteJson(route('admin-file-manager-delete-all'), [
            'all' => true,
        ])->assertOk()->assertJsonPath('message', 'all_deleted');

        $this->assertDatabaseMissing('file_managers', ['id' => $ownTrashFile]);
        $this->assertDatabaseMissing('folders', ['id' => $ownTrashFolder]);
        $this->assertFalse(File::exists($ownDiskFull));

        $this->assertDatabaseHas('file_managers', ['id' => $otherTrashFile]);
        $this->assertDatabaseHas('folders', ['id' => $otherTrashFolder]);
        $this->assertTrue(File::exists($otherDiskFull));

        // Selected delete with owned item and forged path uses DB path (never deletes other user's disk file)
        $ownDiskRel2 = '/fm-test-own2-' . uniqid() . '.png';
        $ownDiskFull2 = public_path('file_manager' . $ownDiskRel2);
        File::put($ownDiskFull2, 'own2');
        $this->createdDiskFiles[] = $ownDiskFull2;
        $ownTrashFile2 = $this->insertFile($this->ownUser1->id, 'OwnTrashFile2', null, true, $ownDiskRel2);

        $this->deleteJson(route('admin-file-manager-delete-all'), [
            'all' => '',
            'data' => [
                ['id' => $ownTrashFile2, 'folder_id' => null, 'path' => $otherDiskRel],
            ],
        ])->assertOk()->assertJsonPath('message', 'all_deleted');

        $this->assertDatabaseMissing('file_managers', ['id' => $ownTrashFile2]);
        $this->assertFalse(File::exists($ownDiskFull2));
        $this->assertTrue(File::exists($otherDiskFull));

        // All-access user can permanently delete remaining trashed records across users
        $this->actingAs($this->allAccessUser);
        $this->deleteJson(route('admin-file-manager-delete-all'), [
            'all' => true,
        ])->assertOk()->assertJsonPath('message', 'all_deleted');
        $this->assertDatabaseMissing('file_managers', ['id' => $otherTrashFile]);
        $this->assertDatabaseMissing('folders', ['id' => $otherTrashFolder]);
        $this->assertFalse(File::exists($otherDiskFull));
    }

    public function test_spatie_permissions_still_block_all_data_access_user_without_file_manager_permissions(): void
    {
        $this->actingAs($this->noPermAllUser);

        $this->getJson(route('admin-file-manager-index'))->assertForbidden();
        $this->getJson(route('admin-file-manager-first'))->assertForbidden();
        $this->postJson(route('admin-file-manager-create-folder'), ['name' => 'Blocked'])->assertForbidden();
    }
}
