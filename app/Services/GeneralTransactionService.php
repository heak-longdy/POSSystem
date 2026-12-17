<?php

namespace App\Services;

use App\Models\GeneralTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GeneralTransactionService
{
    private const MAX_TOTAL_CENTS = 999999999999999;

    public function save(array $data, ?int $id = null): GeneralTransaction
    {
        $items = array_values($data['items']);
        $itemCents = [];
        $totalCents = 0;

        foreach ($items as $index => $item) {
            $cents = $this->amountToCents((string) $item['amount']);
            $totalCents += $cents;
            $itemCents[$index] = $cents;
        }

        if (abs($totalCents) > self::MAX_TOTAL_CENTS) {
            throw ValidationException::withMessages([
                'items' => __('general_transaction.validation.total_out_of_range'),
            ]);
        }

        return DB::transaction(function () use ($data, $id, $items, $itemCents, $totalCents) {
            $transaction = $id
                ? GeneralTransaction::withTrashed()->lockForUpdate()->findOrFail($id)
                : new GeneralTransaction();

            if ($transaction->trashed()) {
                abort(404);
            }

            $transaction->title = $data['title'];
            $transaction->total_amount = $this->centsToAmount($totalCents);
            $transaction->status = (int) ($data['status'] ?? ($transaction->exists ? $transaction->status : 1));
            if (!$transaction->exists) {
                $transaction->created_by = auth()->id();
            }
            $transaction->save();

            if ($id) {
                $transaction->items()->delete();
            }

            foreach ($items as $index => $item) {
                $transaction->items()->create([
                    'remark' => isset($item['remark']) && trim((string) $item['remark']) !== ''
                        ? trim((string) $item['remark'])
                        : null,
                    'amount' => $this->centsToAmount($itemCents[$index]),
                ]);
            }

            return $transaction->load(['items', 'createdBy']);
        });
    }

    private function amountToCents(string $amount): int
    {
        preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $amount, $matches);
        $whole = (int) $matches[2];
        $fraction = (int) str_pad($matches[3] ?? '', 2, '0');
        $cents = ($whole * 100) + $fraction;

        return ($matches[1] ?? '') === '-' ? -$cents : $cents;
    }

    private function centsToAmount(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return $sign . intdiv($absolute, 100) . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
