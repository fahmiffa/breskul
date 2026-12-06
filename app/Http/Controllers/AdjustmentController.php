<?php

namespace App\Http\Controllers;

use App\Models\Adjustment;
use App\Models\Bill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AdjustmentController extends Controller
{
    /**
     * List adjustments and billing summary for a specific bill.
     */
    public function index(Bill $bill): JsonResponse
    {
        if ($forbidden = $this->authorizeBill($bill)) {
            return $forbidden;
        }

        return response()->json($this->buildPayload($bill));
    }

    /**
     * Store a new adjustment (plus or minus nominal) for a bill.
     */
    public function store(Request $request, Bill $bill): JsonResponse
    {
        if ($forbidden = $this->authorizeBill($bill)) {
            return $forbidden;
        }

        if ((int) $bill->status === 1) {
            return response()->json([
                'message' => 'Tagihan sudah lunas, biaya penyesuaian tidak dapat ditambahkan.',
            ], 422);
        }

        $validator = $this->makeValidator($request);
        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $adjustment = $bill->adjustments()->create([
                'note'    => trim($request->note),
                'nominal' => (float) $request->nominal,
            ]);

            $this->resetPendingQris($bill);

            DB::commit();

            return response()->json(array_merge(
                ['message' => 'Biaya penyesuaian berhasil ditambahkan.', 'adjustment' => $adjustment],
                $this->buildPayload($bill)
            ), 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Adjustment store error', ['bill_id' => $bill->id, 'error' => $e->getMessage()]);

            return response()->json([
                'message' => 'Terjadi kesalahan saat menyimpan biaya penyesuaian.',
            ], 500);
        }
    }

    /**
     * Update an existing adjustment.
     */
    public function update(Request $request, Adjustment $adjustment): JsonResponse
    {
        $bill = $adjustment->bill;
        if (!$bill) {
            return response()->json(['message' => 'Tagihan tidak ditemukan.'], 404);
        }

        if ($forbidden = $this->authorizeBill($bill)) {
            return $forbidden;
        }

        if ((int) $bill->status === 1) {
            return response()->json([
                'message' => 'Tagihan sudah lunas, biaya penyesuaian tidak dapat diubah.',
            ], 422);
        }

        $validator = $this->makeValidator($request);
        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $adjustment->update([
                'note'    => trim($request->note),
                'nominal' => (float) $request->nominal,
            ]);

            $this->resetPendingQris($bill);

            DB::commit();

            return response()->json(array_merge(
                ['message' => 'Biaya penyesuaian berhasil diperbarui.', 'adjustment' => $adjustment],
                $this->buildPayload($bill)
            ));
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Adjustment update error', ['adjustment_id' => $adjustment->id, 'error' => $e->getMessage()]);

            return response()->json([
                'message' => 'Terjadi kesalahan saat memperbarui biaya penyesuaian.',
            ], 500);
        }
    }

    /**
     * Delete an adjustment.
     */
    public function destroy(Adjustment $adjustment): JsonResponse
    {
        $bill = $adjustment->bill;
        if (!$bill) {
            return response()->json(['message' => 'Tagihan tidak ditemukan.'], 404);
        }

        if ($forbidden = $this->authorizeBill($bill)) {
            return $forbidden;
        }

        if ((int) $bill->status === 1) {
            return response()->json([
                'message' => 'Tagihan sudah lunas, biaya penyesuaian tidak dapat dihapus.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $adjustment->delete();
            $this->resetPendingQris($bill);

            DB::commit();

            return response()->json(array_merge(
                ['message' => 'Biaya penyesuaian berhasil dihapus.'],
                $this->buildPayload($bill)
            ));
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Adjustment destroy error', ['adjustment_id' => $adjustment->id, 'error' => $e->getMessage()]);

            return response()->json([
                'message' => 'Terjadi kesalahan saat menghapus biaya penyesuaian.',
            ], 500);
        }
    }

    private function makeValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'note'    => 'required|string|max:255',
            'nominal' => 'required|numeric|not_in:0',
        ], [
            'note.required'    => 'Catatan penyesuaian wajib diisi.',
            'note.max'         => 'Catatan penyesuaian maksimal 255 karakter.',
            'nominal.required' => 'Nominal penyesuaian wajib diisi.',
            'nominal.numeric'  => 'Nominal penyesuaian harus berupa angka.',
            'nominal.not_in'   => 'Nominal penyesuaian tidak boleh 0.',
        ]);
    }

    private function authorizeBill(Bill $bill): ?JsonResponse
    {
        $user = auth()->user();
        $appId = $user?->app?->id;

        if ($user && (int) $user->role === 1 && $appId) {
            $bill->loadMissing(['head.murid', 'payment']);
            $billAppId = $bill->head?->murid?->app ?? $bill->payment?->app;

            if ((int) $billAppId !== (int) $appId) {
                return response()->json([
                    'message' => 'Anda tidak memiliki akses ke tagihan ini.',
                ], 403);
            }
        }

        return null;
    }

    private function resetPendingQris(Bill $bill): void
    {
        if (!empty($bill->qris_data) || !empty($bill->unique_code) || !empty($bill->qris_expired_at)) {
            $bill->unique_code = null;
            $bill->qris_data = null;
            $bill->qris_expired_at = null;
            $bill->save();
        }
    }

    private function buildPayload(Bill $bill): array
    {
        $bill->load(['payment', 'head.murid', 'adjustments' => function ($q) {
            $q->orderBy('id', 'asc');
        }]);

        $baseNominal = (float) ($bill->payment->nominal ?? 0);
        $adjustmentTotal = (float) $bill->adjustments->sum('nominal');
        $totalNominal = max(0, $baseNominal + $adjustmentTotal);

        return [
            'bill' => [
                'id'               => $bill->id,
                'status'           => (int) $bill->status,
                'state'            => $bill->state,
                'payment_name'     => $bill->payment->name ?? '-',
                'student_name'     => $bill->head->murid->name ?? '-',
                'base_nominal'     => $baseNominal,
                'adjustment_total' => $adjustmentTotal,
                'total_nominal'    => $totalNominal,
            ],
            'data' => $bill->adjustments->map(function (Adjustment $item) {
                return [
                    'id'         => $item->id,
                    'bill_id'    => $item->bill_id,
                    'note'       => $item->note,
                    'nominal'    => (float) $item->nominal,
                    'created_at' => $item->created_at?->format('d/m/Y H:i'),
                ];
            })->values(),
        ];
    }
}
