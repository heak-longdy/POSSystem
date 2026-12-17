<?php

namespace App\Services;

use Exception;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class Tools
{
    public function onSave($table, $req, $id = "", $routerName, $redirect = null, array $messages = [])
    {
        $status = $id ? "Update success." : "Create success.";
        DB::beginTransaction();
        try {
            $item = $req->all();
            $item["user"] = Auth::user()->id;
            if ($id) {
                $table::updateOrCreate(['id' => $id], $item);
            } else {
                $table::create($item);
            }
            DB::commit();
            Session::flash('success', $messages['success'] ?? $status);
            if ($redirect == 'back') {
                return redirect()->back();
            }
            return redirect()->route('admin-'.$routerName.'-list', 1);
        } catch (\Exception $e) {
            DB::rollback();
            Session::flash('warning', $messages['warning'] ?? $status);
            return redirect()->back();
        }
    }
    /**
     * Flash a success message for full-page reloads and return it in JSON for MDI actions.
     */
    private function flashSuccessResponse(string $message)
    {
        Session::flash('success', $message);

        return response()->json([
            'message' => 'success',
            'status' => 200,
            'successMessage' => $message,
        ]);
    }

    public function onUpdateStatus($table, $id, $status, array $messages = []){
        DB::beginTransaction();
        try {
            $item = [
                "status" => $status,
                "user"=>Auth::user()->id
            ];
            $defaultMessage = (int) $status === 2
                ? __('global.message.disable_success')
                : __('global.message.enable_success');
            $successMessage = $messages['success'] ?? $defaultMessage;
            $table::where("id", $id)->update($item);
            DB::commit();
            return $this->flashSuccessResponse($successMessage);
        } catch (\Exception $e) {
            DB::rollback();
            $warningMessage = $messages['warning'] ?? __('global.message.status_failed');
            Session::flash('warning', $warningMessage);
            return response()->json([
                'message'=>'unsuccess',
                'status'=>404,
                'error'=>$messages['warning'] ?? $e->getMessage()
            ], 400);
        }
    }
    private function usesSoftDeletes($table): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($table), true);
    }

    public function onRestore($table, $id, array $messages = [])
    {
        DB::beginTransaction();
        try {
            $query = $this->usesSoftDeletes($table) ? $table::withTrashed() : $table::query();
            $record = $query->findOrFail($id);
            if ($this->usesSoftDeletes($table)) {
                $record->restore();
            }
            DB::commit();
            return $this->flashSuccessResponse($messages['success'] ?? __('global.message.restore_success'));
        } catch (\Exception $e) {
            DB::rollback();
            $warningMessage = $messages['warning'] ?? __('global.message.restore_failed');
            Session::flash('warning', $warningMessage);
            return response()->json([
                'message'=>'unsuccess',
                'status'=>404,
                'error'=>$warningMessage
            ]);
        }
    }
    public function onDelete($table, $id, array $messages = []){
        DB::beginTransaction();
        try {
            $record = $table::findOrFail($id);
            $record->delete();
            DB::commit();
            return $this->flashSuccessResponse($messages['success'] ?? __('global.message.delete_success'));
        } catch (\Exception $e) {
            DB::rollback();
            $warningMessage = $messages['warning'] ?? __('global.message.delete_failed');
            Session::flash('warning', $warningMessage);
            return response()->json([
                'message'=>'unsuccess',
                'status'=>404,
                'error'=>$warningMessage
            ]);
        }
    }
    public function onDestroy($table, $id, array $messages = []){
        DB::beginTransaction();
        try {
            $query = $this->usesSoftDeletes($table) ? $table::withTrashed() : $table::query();
            $record = $query->findOrFail($id);
            $record->forceDelete();
            DB::commit();
            return $this->flashSuccessResponse($messages['success'] ?? __('global.message.delete_success'));
        } catch (\Exception $e) {
            DB::rollback();
            $warningMessage = $messages['warning'] ?? __('global.message.delete_failed');
            Session::flash('warning', $warningMessage);
            return response()->json([
                'message'=>'unsuccess',
                'status'=>404,
                'error'=>$warningMessage
            ]);
        }
    }
}
