<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AppSettingRequest;
use App\Models\AppSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Throwable;

class AppSettingController extends Controller
{
    private string $routeName = 'app-setting';
    private string $layout = 'admin::pages.appSetting.';

    public function index(Request $request, $status = null)
    {
        if ($status === null || $status === '') {
            return redirect()->route('admin-' . $this->routeName . '-list', AppSetting::STATUS_ACTIVE);
        }

        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $normalizedStatus = $this->normalizeStatus($status);
        $query = $normalizedStatus === 'trash'
            ? AppSetting::onlyTrashed()
            : AppSetting::query()->where('status', (int) $normalizedStatus);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($builder) use ($search) {
                $builder->where('key', 'LIKE', '%' . $search . '%')
                    ->orWhere('value', 'LIKE', '%' . $search . '%')
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'LIKE', '%' . $search . '%');
                    });
            });
        }

        $settings = $query->with('user')->orderByDesc('id')->paginate(50)->appends($request->query());
        $settings->getCollection()->transform(function (AppSetting $setting) {
            $value = $setting->value;
            $preview = ($value !== null && $value !== '') ? Str::limit($value, 80) : '---';

            $setting->setAttribute('display_key', e($setting->key));
            $setting->setAttribute('display_value', e($preview));
            $setting->setAttribute('display_user_name', e($setting->user?->name ?? '---'));
            $setting->setAttribute('display_updated_at', $setting->updated_at?->format('Y-m-d H:i:s') ?? '---');
            $setting->makeHidden(['user', 'key', 'value']);

            return $setting;
        });

        return view($this->layout . 'index', [
            'data' => $settings,
            'status' => $normalizedStatus,
            'routeName' => $this->routeName,
        ]);
    }

    public function onCreate(Request $request)
    {
        return view($this->layout . 'store', [
            'data' => null,
            'id' => null,
            'routeName' => $this->routeName,
            'status' => $this->normalizeStatus($request->query('status', AppSetting::STATUS_ACTIVE)),
        ]);
    }

    public function onEdit(Request $request, $id)
    {
        $setting = AppSetting::findOrFail($id);

        return view($this->layout . 'store', [
            'data' => $setting,
            'id' => $setting->id,
            'routeName' => $this->routeName,
            'status' => $this->normalizeStatus($request->query('status', $setting->status ?? AppSetting::STATUS_ACTIVE)),
        ]);
    }

    public function onView(Request $request, $id)
    {
        $setting = AppSetting::withTrashed()->with('user')->findOrFail($id);

        return view($this->layout . 'store', [
            'data' => $setting,
            'id' => $setting->id,
            'routeName' => $this->routeName,
            'status' => $this->normalizeStatus($request->query('status', $setting->trashed() ? 'trash' : ($setting->status ?? AppSetting::STATUS_ACTIVE))),
            'readonly' => true,
        ]);
    }

    public function Save(AppSettingRequest $request, $id = null)
    {
        $validated = $request->validated();

        try {
            $setting = DB::transaction(function () use ($validated, $id) {
                $record = $id
                    ? AppSetting::findOrFail($id)
                    : new AppSetting();

                $record->key = $validated['key'];
                $record->value = $validated['value'] ?? null;
                $record->status = (int) $validated['status'];
                $record->user_id = Auth::id();
                $record->save();

                return $record;
            });
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->back()->withInput()->with('error', __('app_setting.message.save_error'));
        }

        $message = $id
            ? __('app_setting.message.update_success')
            : __('app_setting.message.create_success');

        if (!$id && $request->input('save_opt') === 'save_new') {
            return redirect()
                ->route('admin-' . $this->routeName . '-create')
                ->with('success', $message);
        }

        return redirect()
            ->route('admin-' . $this->routeName . '-list', (int) ($setting->status ?? AppSetting::STATUS_ACTIVE))
            ->with('success', $message);
    }

    public function updateStatus(Request $request, $id, $status)
    {
        $targetStatus = (int) $status;
        if (!in_array($targetStatus, [AppSetting::STATUS_ACTIVE, AppSetting::STATUS_DISABLED], true)) {
            $warning = __('app_setting.message.status_invalid');
            Session::flash('warning', $warning);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'unsuccess',
                    'status' => 422,
                    'error' => $warning,
                ], 422);
            }

            return redirect()->back()->with('warning', $warning);
        }

        $setting = AppSetting::findOrFail($id);
        $setting->update([
            'status' => $targetStatus,
            'user_id' => Auth::id(),
        ]);

        $message = $targetStatus === AppSetting::STATUS_DISABLED
            ? __('app_setting.message.disable_success')
            : __('app_setting.message.enable_success');

        Session::flash('success', $message);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'success',
                'status' => 200,
                'successMessage' => $message,
            ]);
        }

        return redirect()
            ->route('admin-' . $this->routeName . '-list', $targetStatus)
            ->with('success', $message);
    }

    public function delete(Request $request, $id)
    {
        $setting = AppSetting::findOrFail($id);
        $previousStatus = (int) ($setting->status ?? AppSetting::STATUS_ACTIVE) === AppSetting::STATUS_DISABLED
            ? AppSetting::STATUS_DISABLED
            : AppSetting::STATUS_ACTIVE;

        DB::transaction(function () use ($setting) {
            $setting->user_id = Auth::id();
            $setting->save();
            $setting->delete();
        });

        $message = __('app_setting.message.delete_success');
        Session::flash('success', $message);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'success',
                'status' => 200,
                'successMessage' => $message,
            ]);
        }

        return redirect()
            ->route('admin-' . $this->routeName . '-list', $previousStatus)
            ->with('success', $message);
    }

    public function restore(Request $request, $id)
    {
        $setting = AppSetting::onlyTrashed()->findOrFail($id);

        DB::transaction(function () use ($setting) {
            $setting->user_id = Auth::id();
            $setting->restore();
        });

        $message = __('app_setting.message.restore_success');
        Session::flash('success', $message);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'success',
                'status' => 200,
                'successMessage' => $message,
            ]);
        }

        return redirect()
            ->route('admin-' . $this->routeName . '-list', 'trash')
            ->with('success', $message);
    }

    public function destroy(Request $request, $id)
    {
        $setting = AppSetting::onlyTrashed()->findOrFail($id);
        $setting->forceDelete();

        $message = __('app_setting.message.destroy_success');
        Session::flash('success', $message);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'success',
                'status' => 200,
                'successMessage' => $message,
            ]);
        }

        return redirect()
            ->route('admin-' . $this->routeName . '-list', 'trash')
            ->with('success', $message);
    }

    private function normalizeStatus(mixed $status): int|string
    {
        return match ((string) $status) {
            'trash' => 'trash',
            (string) AppSetting::STATUS_DISABLED => AppSetting::STATUS_DISABLED,
            default => AppSetting::STATUS_ACTIVE,
        };
    }
}
