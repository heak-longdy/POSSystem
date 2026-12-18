<?php

namespace App\Services;

use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FileManager
{

    private $fileManager;
    private $folder;
    private $fileStorePath;
    private $perPage;
    
    public function __construct()
    {
        $this->fileManager = 'file_managers';
        $this->folder = 'folders';
        $this->fileStorePath = public_path('file_manager');
        $this->perPage = 20;
    }

    public function index()
    {
        return view('admin::file-manager.index');
    }

    private function currentUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    private function applyDataAccessScope(Builder $query, string $column = 'user_id'): Builder
    {
        $user = $this->currentUser();

        if (!$user || $user->hasFullDataAccess()) {
            return $query;
        }

        return $query->where($column, $user->id);
    }

    private function canAccessRecord(?object $record): bool
    {
        $user = $this->currentUser();
        if (!$user) {
            return false;
        }

        if ($user->hasFullDataAccess()) {
            return true;
        }

        return $record !== null
            && $record->user_id !== null
            && (int) $record->user_id === (int) $user->id;
    }

    private function authorizeFolderReference(mixed $folderId, bool $activeOnly = true): object
    {
        $query = DB::table($this->folder)->where('id', $folderId);
        if ($activeOnly) {
            $query->whereNull('deleted_at');
        }

        $folder = $query->first();
        if (!$folder) {
            abort(404, 'folder_not_found');
        }

        if (!$this->canAccessRecord($folder)) {
            abort(403, 'Unauthorized access to folder.');
        }

        return $folder;
    }

    private function buildListingQuery(Request $request, string $table, string $parentColumn, bool $onlyTrash): Builder
    {
        $query = DB::table($table)
            ->when($request->filled('q'), function ($query) use ($request) {
                $query->where('name', 'like', '%' . $request->input('q') . '%');
            })
            ->when(!$onlyTrash, function ($query) use ($request, $parentColumn) {
                $query
                    ->when($request->filled('folder_id'), function ($query) use ($request, $parentColumn) {
                        $query->where($parentColumn, $request->input('folder_id'));
                    })
                    ->when(!$request->filled('folder_id') && !$request->filled('q'), function ($query) use ($parentColumn) {
                        $query->whereNull($parentColumn);
                    })
                    ->whereNull('deleted_at');
            })
            ->when($onlyTrash, function ($query) {
                $query->whereNotNull('deleted_at');
            });

        return $this->applyDataAccessScope($query)
            ->orderByDesc('created_at');
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function first(Request $request)
    {
        $onlyTrash = $request->boolean('only_trash');
        if ($request->filled('folder_id')) {
            $this->authorizeFolderReference($request->input('folder_id'), !$onlyTrash);
        }

        $data['folders'] = $this->buildListingQuery($request, $this->folder, 'parent_id', $onlyTrash)
            ->get();

        $data['files'] = $this->buildListingQuery($request, $this->fileManager, 'folder_id', $onlyTrash)
            ->paginate($this->perPage);

        $data['base_path'] = asset('file_manager');
        return response()->json($data);
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFiles(Request $request)
    {
        $onlyTrash = $request->boolean('only_trash');
        if ($request->filled('folder_id')) {
            $this->authorizeFolderReference($request->input('folder_id'), !$onlyTrash);
        }

        $data['files'] = $this->buildListingQuery($request, $this->fileManager, 'folder_id', $onlyTrash)
            ->paginate($this->perPage);

        return response()->json($data);
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws Exception
     */
    public function getFolders(Request $request)
    {
        if ($request->filled('parent_id')) {
            $this->authorizeFolderReference($request->input('parent_id'), false);
        }

        $folders = $this->applyDataAccessScope(DB::table($this->folder));
        if ($request->has('parent_id')) {
            $folders = $folders->where('parent_id', $request->parent_id);
        }
        return response()->json($folders->paginate($request->per_page ?? 10));
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \Illuminate\Validation\ValidationException
     */
    public function getFile($id)
    {
        $file = DB::table($this->fileManager)->find($id);
        if (!$file) {
            return response()->json(['message' => 'file_not_found'], 404);
        }
        if (!$this->canAccessRecord($file)) {
            abort(403, 'Unauthorized access to file.');
        }
        return response()->file(asset('file_managers/' . $file->path));
    }

    /**
     * Upload file to database
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \Illuminate\Validation\ValidationException
     */

    public function uploadFile(Request $request)
    {
        $validate = Validator::make($request->all(), [
            'file' => 'required',
            'folder_id' => 'nullable|integer',
        ], [
            'file.required' => 'files_required'
        ]);

        if ($validate->fails()) {
            return response()->json(['message' => $validate->errors()], 422);
        }

        if ($request->filled('folder_id')) {
            $this->authorizeFolderReference($request->input('folder_id'), true);
        }

        $folderName = $request->input('folder_name');
        if ($folderName !== null && (str_contains((string) $folderName, '..') || str_contains((string) $folderName, '\\'))) {
            return response()->json(['message' => ['folder_name' => ['Invalid folder name.']]], 422);
        }

        $uploadedFile = $this->upload($request->file('file'), $folderName);
        if ($uploadedFile instanceof \Illuminate\Http\JsonResponse) {
            return $uploadedFile;
        }
        // foreach ($uploadedFile as $file) {
        DB::table($this->fileManager)->insert([
            'user_id' => auth()->id() ?? null,
            'folder_id' => $request->folder_id ?? null,
            'name' => $uploadedFile->name,
            'path' => $uploadedFile->path,
            'size' => $uploadedFile->size,
            'extension' => $uploadedFile->extension,
            'is_image' => $uploadedFile->is_image,
            'is_video' => $uploadedFile->is_video,
            'is_audio' => $uploadedFile->is_audio,
            'is_document' => $uploadedFile->is_document,
            'width' => $uploadedFile->width,
            'height' => $uploadedFile->height,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // }
        return response()->json(['message' => 'file_uploaded']);
    }

    /**
     * Upload file to storage
     * 
     * @param $file 
     * @param $folder_name string
     * @return Collection
     */
    private function upload($file, ?string $folder_name)
    {
        $uploadedFiles = new Collection();
        if ($file == null) return response()->json(['message' => 'files_empty'], 404);
        // foreach ($files as $file) {
        try {
            $fileInfo = $this->fileInfo($file);
            $fullPath = $folder_name ? $this->fileStorePath . "/$folder_name" : $this->fileStorePath;
            $pathWithFolder = ($folder_name ? "/$folder_name" : '') . "/$fileInfo->file_name.$fileInfo->file_extension";
            $file->move($fullPath, "$fileInfo->file_name.$fileInfo->file_extension");
            $uploadedFiles->push((object)[
                'user_id' => auth()->id() ?? null,
                'folder_id' => $folder_id ?? null,
                'name' => $fileInfo->file_name,
                'path' =>  $pathWithFolder,
                'size' => $fileInfo->file_size,
                'extension' => $fileInfo->file_extension,
                'is_image' => $fileInfo->is_image ? 1 : 0,
                'is_video' => $fileInfo->is_video ? 1 : 0,
                'is_audio' => $fileInfo->is_audio ? 1 : 0,
                'is_document' => $fileInfo->is_document ? 1 : 0,
                'width' => $fileInfo->width,
                'height' => $fileInfo->height,
            ]);
            return $uploadedFiles->first();
        } catch (Exception $error) {
            $this->rollback($uploadedFiles->pluck('path'));
            return response()->json(['message' => $error->getMessage()], 500);
        }
        // }
    }

    /**
     * Rollback file from storage
     * 
     * @param $file
     */
    private function rollback($file)
    {
        if ($file == null) return response()->json(['message' => '_rollback_empty'], 404);
        // foreach ($files as $file) {
        try {
            File::delete($file);
        } catch (Exception $error) {
            return response()->json(['message' => $error->getMessage()], 500);
        }
        // }
    }

    /**
     * @return object
     */
    private function fileInfo($file)
    {
        if (!is_file($file)) return response()->json(['message' => 'not_file'], 404);
        // $fileName = $file->getClientOriginalName();
        // $existFileName = DB::table($this->fileManager)->where('name', $fileName)->count();
        // $fullName = $existFileName == 0 ? $fileName : "$fileName($existFileName)";
        $fileExtension = $file->getClientOriginalExtension();
        $fileSize = $file->getSize();
        list($width, $height) = getimagesize($file);
        return (object)[
            'file_name' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) . '-' . Str::uuid(),
            'file_extension' => $fileExtension,
            'file_size' => $fileSize,
            'is_image' => in_array($fileExtension, ['jpg', 'jpeg', 'png', 'gif']),
            'is_video' => in_array($fileExtension, ['mp4', 'avi', 'mkv', 'mov']),
            'is_audio' => in_array($fileExtension, ['mp3', 'wav', 'ogg']),
            'is_document' => in_array($fileExtension, ['doc', 'docx', 'pdf', 'txt', 'xls', 'xlsx', 'ppt', 'pptx']),
            'width' => $width ?? null,
            'height' => $height ?? null,
        ];
    }

    /**
     * Delete File
     */
    public function deleteFile(Request $request)
    {
        $file = DB::table($this->fileManager)->find($request->file_id);
        if ($file == null) return response()->json(['message' => 'file_not_found'], 404);
        if (!$this->canAccessRecord($file)) {
            abort(403, 'Unauthorized access to file.');
        }

        try {
            if ($request->boolean('to_trash')) {
                DB::table($this->fileManager)->whereId($request->file_id)->update([
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table($this->fileManager)->whereId($request->file_id)->delete();
                File::delete($this->fileStorePath . $file->path);
            }
            return response()->json(['message' => 'file_deleted']);
        } catch (Exception $error) {
            return response()->json(['message' => $error->getMessage()], 500);
        }
    }

    private function validateFolderName(Request $request, mixed $parentId, ?int $ignoreFolderId = null)
    {
        $user = $this->currentUser();
        $scopeToOwnUser = $user && $user->hasOwnDataAccessOnly();

        $uniqueRule = Rule::unique('folders')
            ->where(function ($query) use ($parentId, $scopeToOwnUser, $user) {
                $query->whereNull('deleted_at');
                if ($parentId) {
                    $query->where('parent_id', $parentId);
                } else {
                    $query->whereNull('parent_id');
                }
                if ($scopeToOwnUser) {
                    $query->where('user_id', $user->id);
                }
            });

        if ($ignoreFolderId !== null) {
            $uniqueRule->ignore($ignoreFolderId, 'id');
        }

        return Validator::make($request->all(), [
            'name' => ['bail', 'required', $uniqueRule],
        ], [
            'name.required' => __('file-manager.create-folder.message.name_required'),
            'name.unique' => __('file-manager.create-folder.message.name_unique'),
        ]);
    }

    public function createFolder(Request $request)
    {
        if ($request->filled('parent_id')) {
            $this->authorizeFolderReference($request->input('parent_id'), true);
        }

        $validate = $this->validateFolderName($request, $request->input('parent_id'));

        if ($validate->fails()) {
            return response()->json(['message' => $validate->errors()], 422);
        }

        try {
            DB::table($this->folder)->insert([
                'user_id' => auth()->id() ?? null,
                'parent_id' => $request->parent_id ?? null,
                'name' => $request->name,
                'color_code' => $request->color ?? null,
                'shortcut' => $request->shortcut ?? null,
                'is_hidden' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return response()->json(['message' => 'folder_created']);
        } catch (Exception $error) {
            return response()->json(['message' => $error->getMessage()], 500);
        }
    }

    public function renameFolder(Request $request)
    {
        $folder = DB::table($this->folder)
            ->whereNull('deleted_at')
            ->find($request->input('folder_id'));

        if (!$folder) {
            return response()->json(['message' => 'folder_not_found'], 404);
        }

        if (!$this->canAccessRecord($folder)) {
            abort(403, 'Unauthorized access to folder.');
        }

        $validate = $this->validateFolderName($request, $folder->parent_id, (int) $folder->id);

        if ($validate->fails()) {
            return response()->json(['message' => $validate->errors()], 422);
        }

        try {
            DB::table($this->folder)->where('id', $folder->id)->update([
                'name' => $request->name,
                'updated_at' => now(),
            ]);
            return response()->json(['message' => 'folder_updated']);
        } catch (Exception $error) {
            return response()->json(['message' => $error->getMessage()], 500);
        }
    }

    /**
     * Delete Folder
     */
    public function deleteFolder(Request $request)
    {
        $folder = DB::table($this->folder)->find($request->folder_id);
        if ($folder == null) return response()->json(['message' => 'folder_not_found'], 404);
        if (!$this->canAccessRecord($folder)) {
            abort(403, 'Unauthorized access to folder.');
        }

        try {
            if ($request->boolean('to_trash')) {
                DB::table($this->folder)->whereId($request->folder_id)->update([
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table($this->folder)->whereId($request->folder_id)->delete();
            }
            return response()->json(['message' => 'folder_deleted']);
        } catch (Exception $error) {
            return response()->json(['message' => $error->getMessage()], 500);
        }
    }

    private function resolveAuthorizedBulkItems(array $items): array
    {
        $trashedFiles = [];
        $trashedFolderIds = [];

        foreach ($items as $item) {
            $itemArr = is_array($item) ? $item : (array) $item;
            $itemId = $itemArr['id'] ?? null;
            if (!$itemId) {
                continue;
            }

            $isFile = array_key_exists('folder_id', $itemArr)
                || array_key_exists('path', $itemArr)
                || array_key_exists('extension', $itemArr);

            if ($isFile) {
                $file = DB::table($this->fileManager)->where('id', $itemId)->first();
                if ($file) {
                    if (!$this->canAccessRecord($file)) {
                        abort(403, 'Unauthorized access to file.');
                    }
                    if ($file->deleted_at !== null) {
                        $trashedFiles[$file->id] = $file;
                    }
                }
            } else {
                $folder = DB::table($this->folder)->where('id', $itemId)->first();
                if ($folder) {
                    if (!$this->canAccessRecord($folder)) {
                        abort(403, 'Unauthorized access to folder.');
                    }
                    if ($folder->deleted_at !== null) {
                        $trashedFolderIds[] = $folder->id;
                    }
                }
            }
        }

        return [
            'files' => array_values($trashedFiles),
            'folder_ids' => array_values(array_unique($trashedFolderIds)),
        ];
    }

    /**
     * Delete All
     */
    public function deleteAll(Request $request)
    {
        $isAll = $request->boolean('all');
        $items = $request->input('data');

        if (!$isAll && (!is_array($items) || count($items) === 0)) {
            return response()->json(['message' => 'data_not_found'], 404);
        }

        $authorized = $isAll ? null : $this->resolveAuthorizedBulkItems($items);

        DB::beginTransaction();
        try {
            if ($isAll) {
                $files = $this->applyDataAccessScope(
                    DB::table($this->fileManager)->whereNotNull('deleted_at')
                )->get();

                $this->applyDataAccessScope(
                    DB::table($this->fileManager)->whereNotNull('deleted_at')
                )->delete();

                $this->applyDataAccessScope(
                    DB::table($this->folder)->whereNotNull('deleted_at')
                )->delete();
            } else {
                $files = $authorized['files'];
                $fileIds = array_map(fn ($file) => $file->id, $files);
                $folderIds = $authorized['folder_ids'];

                if (!empty($fileIds)) {
                    DB::table($this->fileManager)->whereNotNull('deleted_at')->whereIn('id', $fileIds)->delete();
                }
                if (!empty($folderIds)) {
                    DB::table($this->folder)->whereNotNull('deleted_at')->whereIn('id', $folderIds)->delete();
                }
            }

            DB::commit();

            foreach ($files as $file) {
                if (!empty($file->path)) {
                    File::delete($this->fileStorePath . $file->path);
                }
            }

            return response()->json(['message' => 'all_deleted']);
        } catch (Exception $error) {
            DB::rollBack();
            return response()->json(['message' => $error->getMessage()], 500);
        }
    }

    /**
     * Restore All
     */
    public function restoreAll(Request $request)
    {
        $isAll = $request->boolean('all');
        $items = $request->input('data');

        if (!$isAll && (!is_array($items) || count($items) === 0)) {
            return response()->json(['message' => 'data_not_found'], 404);
        }

        $authorized = $isAll ? null : $this->resolveAuthorizedBulkItems($items);

        DB::beginTransaction();
        try {
            $restoreData = [
                'deleted_at' => null,
                'updated_at' => now(),
            ];

            if ($isAll) {
                $this->applyDataAccessScope(
                    DB::table($this->fileManager)->whereNotNull('deleted_at')
                )->update($restoreData);

                $this->applyDataAccessScope(
                    DB::table($this->folder)->whereNotNull('deleted_at')
                )->update($restoreData);
            } else {
                $fileIds = array_map(fn ($file) => $file->id, $authorized['files']);
                $folderIds = $authorized['folder_ids'];

                if (!empty($fileIds)) {
                    DB::table($this->fileManager)->whereNotNull('deleted_at')->whereIn('id', $fileIds)->update($restoreData);
                }
                if (!empty($folderIds)) {
                    DB::table($this->folder)->whereNotNull('deleted_at')->whereIn('id', $folderIds)->update($restoreData);
                }
            }

            DB::commit();
            return response()->json(['message' => 'all_restored']);
        } catch (Exception $error) {
            DB::rollBack();
            return response()->json(['message' => $error->getMessage()], 500);
        }
    }
}
