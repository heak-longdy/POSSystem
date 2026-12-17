<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GeneralTransactionRequest;
use App\Models\GeneralTransaction;
use App\Services\GeneralTransactionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Throwable;

class GeneralTransactionController extends Controller
{
    private string $routeName = 'general-transaction';
    private string $layout = 'admin::pages.generalTransaction.';

    public function __construct(private GeneralTransactionService $service)
    {
    }

    public function index(Request $request, $status = null)
    {
        if ($status === null || $status === '') {
            return redirect()->route('admin-' . $this->routeName . '-list', 1);
        }

        $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $status = $this->normalizeStatus($status);
        $query = $this->filteredQuery($request, $status)
            ->with(['createdBy'])
            ->withCount('items')
            ->withSum('items as items_total_amount', 'amount');
        $transactions = $query->paginate(50)->appends($request->query());
        $transactions->getCollection()->transform(function (GeneralTransaction $transaction) {
            $transaction->setAttribute('display_title', e($transaction->title));
            $transaction->setAttribute('display_creator_name', e($transaction->creator_name));
            $transaction->setAttribute(
                'display_items_total_amount',
                number_format((float) ($transaction->items_total_amount ?? 0), 2)
            );
            $transaction->makeHidden(['title', 'created_by', 'creator_name', 'createdBy']);

            return $transaction;
        });

        return view($this->layout . 'index', [
            'data' => $transactions,
            'status' => $status,
            'routeName' => $this->routeName,
        ]);
    }

    public function onCreate(Request $request)
    {
        return view($this->layout . 'store', [
            'data' => null,
            'id' => null,
            'routeName' => $this->routeName,
            'status' => $this->normalizeStatus($request->query('status', 1)),
        ]);
    }

    public function onEdit(Request $request, $id)
    {
        $transaction = GeneralTransaction::with(['items', 'createdBy'])->findOrFail($id);

        return view($this->layout . 'store', [
            'data' => $transaction,
            'id' => $transaction->id,
            'routeName' => $this->routeName,
            'status' => $this->normalizeStatus($request->query('status', $transaction->status ?? 1)),
        ]);
    }

    public function onView(Request $request, $id)
    {
        $transaction = GeneralTransaction::withTrashed()->with(['items', 'createdBy'])->findOrFail($id);

        return view($this->layout . 'store', [
            'data' => $transaction,
            'id' => $transaction->id,
            'routeName' => $this->routeName,
            'status' => $this->normalizeStatus($request->query('status', $transaction->trashed() ? 'trash' : ($transaction->status ?? 1))),
            'readonly' => true,
        ]);
    }

    public function Save(GeneralTransactionRequest $request, $id = null)
    {
        try {
            $transaction = $this->service->save($request->validated(), $id ? (int) $id : null);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->back()->withInput()->with('error', __('general_transaction.message.save_error'));
        }

        $message = $id
            ? __('general_transaction.message.update_success')
            : __('general_transaction.message.create_success');

        if (!$id && $request->input('save_opt') === 'save_new') {
            return redirect()
                ->route('admin-' . $this->routeName . '-create')
                ->with('success', $message);
        }

        return redirect()
            ->route('admin-' . $this->routeName . '-list', (int) ($transaction->status ?? 1))
            ->with('success', $message);
    }

    public function updateStatus(Request $request, $id, $status)
    {
        $targetStatus = (int) $status;
        if (!in_array($targetStatus, [1, 2], true)) {
            $warning = __('general_transaction.message.status_invalid');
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

        $transaction = GeneralTransaction::findOrFail($id);
        $transaction->update(['status' => $targetStatus]);

        $message = $targetStatus === 2
            ? __('general_transaction.message.disable_success')
            : __('general_transaction.message.enable_success');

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
        $transaction = GeneralTransaction::findOrFail($id);
        $previousStatus = (int) ($transaction->status ?? 1) === 2 ? 2 : 1;
        $transaction->delete();

        $message = __('general_transaction.message.delete_success');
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
        $transaction = GeneralTransaction::onlyTrashed()->findOrFail($id);
        $transaction->restore();

        $message = __('general_transaction.message.restore_success');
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
        $transaction = GeneralTransaction::onlyTrashed()->findOrFail($id);

        DB::transaction(function () use ($transaction) {
            $transaction->items()->delete();
            $transaction->forceDelete();
        });

        $message = __('general_transaction.message.destroy_success');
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

    public function report(Request $request)
    {
        $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:1,2,trash'],
        ]);

        $status = $this->normalizeStatus($request->input('status', 1));
        $transactions = $this->filteredQuery($request, $status)
            ->with(['items', 'createdBy'])
            ->get();

        $rows = $transactions->flatMap(function (GeneralTransaction $transaction) {
            return $transaction->items->map(function ($item) use ($transaction) {
                return [
                    'created_at' => $transaction->created_at?->format('Y-m-d H:i:s'),
                    'title' => $transaction->title,
                    'total_amount' => $transaction->total_amount,
                    'remark' => $item->remark,
                    'item_amount' => $item->amount,
                    'creator_name' => $transaction->creator_name,
                ];
            });
        })->values();

        return response()->json([
            'status' => $status,
            'rows' => $rows,
        ]);
    }

    private function normalizeStatus(mixed $status): int|string
    {
        return match ((string) $status) {
            'trash' => 'trash',
            '2' => 2,
            default => 1,
        };
    }

    private function filteredQuery(Request $request, int|string $status)
    {
        $query = $status === 'trash'
            ? GeneralTransaction::onlyTrashed()
            : GeneralTransaction::query()->where('status', (int) $status);

        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->input('to_date'));
        }
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'LIKE', '%' . $search . '%')
                    ->orWhereHas('items', function ($items) use ($search) {
                        $items->where('remark', 'LIKE', '%' . $search . '%');
                    });
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }
}
