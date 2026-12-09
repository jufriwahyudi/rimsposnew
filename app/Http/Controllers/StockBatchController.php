<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\SaleItemBatch;
use App\Models\StockBatch;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StockBatchController extends Controller
{
    public function index(Request $request)
    {
        $query = \App\Models\ProductVariant::whereHas('batches', function ($q) use ($request) {
            // Filter: Date Range
            if ($request->filled('date_range')) {
                $parts = explode(' - ', $request->date_range);
                if (count($parts) === 2) {
                    $dateFrom = \Carbon\Carbon::createFromFormat('d/m/Y', trim($parts[0]))->startOfDay();
                    $dateTo   = \Carbon\Carbon::createFromFormat('d/m/Y', trim($parts[1]))->endOfDay();
                    $q->whereBetween('tanggal_masuk', [$dateFrom, $dateTo]);
                }
            }

            // Filter: Posisi
            if ($request->filled('posisi')) {
                $q->where('posisi', $request->posisi);
            }

            // Filter: Sumber
            if ($request->filled('sumber')) {
                $q->where('sumber', $request->sumber);
            }
        })->with([
            'product' => fn($q) => $q->withoutGlobalScopes()->withTrashed()
        ]);
        
        if ($request->filled('product_name')) {
            $productName = $request->product_name;
            $query->where(function ($q) use ($productName) {
                $q->whereHas('product', function ($q2) use ($productName) {
                    $q2->withoutGlobalScopes()->where('nama_produk', 'like', '%' . $productName . '%');
                })->orWhere('variant_name', 'like', '%' . $productName . '%');
            });
        }

        $query->withSum(['batches' => function($q) use ($request) {
            if ($request->filled('date_range')) {
                $parts = explode(' - ', $request->date_range);
                if (count($parts) === 2) {
                    $dateFrom = \Carbon\Carbon::createFromFormat('d/m/Y', trim($parts[0]))->startOfDay();
                    $dateTo   = \Carbon\Carbon::createFromFormat('d/m/Y', trim($parts[1]))->endOfDay();
                    $q->whereBetween('tanggal_masuk', [$dateFrom, $dateTo]);
                }
            }
            if ($request->filled('posisi')) {
                $q->where('posisi', $request->posisi);
            }
            if ($request->filled('sumber')) {
                $q->where('sumber', $request->sumber);
            }
        }], 'qty_sisa');

        $variants = $query->paginate(15)->appends($request->query());

        return view('stock_batches.index', compact('variants'));
    }

    public function variantBatches(Request $request, \App\Models\ProductVariant $variant)
    {
        $variant->load(['product' => fn($q) => $q->withoutGlobalScopes()->withTrashed()]);

        $query = StockBatch::where('product_variant_id', $variant->id);

        // Filter: Date Range
        if ($request->filled('date_range')) {
            $parts = explode(' - ', $request->date_range);
            if (count($parts) === 2) {
                $dateFrom = \Carbon\Carbon::createFromFormat('d/m/Y', trim($parts[0]))->startOfDay();
                $dateTo   = \Carbon\Carbon::createFromFormat('d/m/Y', trim($parts[1]))->endOfDay();
                $query->whereBetween('tanggal_masuk', [$dateFrom, $dateTo]);
            }
        }

        // Filter: Posisi
        if ($request->filled('posisi')) {
            $query->where('posisi', $request->posisi);
        }

        // Filter: Sumber
        if ($request->filled('sumber')) {
            $query->where('sumber', $request->sumber);
        }

        $batches = $query->latest('tanggal_masuk')
            ->latest('id')
            ->paginate(15)
            ->appends($request->query());

        return view('stock_batches.variant_batches', compact('variant', 'batches'));
    }

    public function show(StockBatch $batch)
    {
        $batch->load([
            'variant' => fn($q) => $q->withoutGlobalScopes(),
            'variant.product' => fn($q) => $q->withoutGlobalScopes()->withTrashed(),
            'purchaseOrderItem.purchaseOrder',
            'movements'
        ]);
        
        $saleItemBatches = SaleItemBatch::with(['saleItem.sale'])
            ->where('stock_batch_id', $batch->id)
            ->whereHas('saleItem.sale', function ($query) {
                $query->where('store_id', session('store_id'));
            })
            ->latest('id')
            ->paginate(15);
            
        return view('stock_batches.show', compact('batch', 'saleItemBatches'));
    }

    public function updateHarga(Request $request, StockBatch $batch)
    {
        $request->validate([
            'harga_beli' => 'required|numeric|min:0'
        ]);

        try {
            DB::transaction(function () use ($batch, $request) {
                $storeId = session('store_id');
                $newHarga = $request->harga_beli;

                // 1. Update harga di stock_batch
                $batch->update(['harga_beli' => $newHarga]);

                // 2. Update cost_price di sale_item_batches dengan scope store_id yang ketat
                SaleItemBatch::where('stock_batch_id', $batch->id)
                    ->whereHas('saleItem.sale', function ($query) use ($storeId) {
                        $query->where('store_id', $storeId);
                    })
                    ->update(['cost_price' => $newHarga]);
            });

            return back()->with('success', 'Harga modal berhasil diperbarui beserta transaksi penjualannya.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal memperbarui harga: ' . $e->getMessage());
        }
    }

    /**
     * Perbarui nomor batch dan tanggal kadaluarsa pada stock batch.
     */
    public function updateBatchInfo(Request $request, StockBatch $batch)
    {
        $batch->load([
            'variant' => fn($q) => $q->withoutGlobalScopes(),
            'variant.product' => fn($q) => $q->withoutGlobalScopes()->withTrashed(),
        ]);

        $batchStoreId = $batch->variant?->store_id ?? $batch->variant?->product?->store_id;
        $currentStoreId = session('store_id');
        if ($currentStoreId && $batchStoreId && (int) $batchStoreId !== (int) $currentStoreId) {
            abort(403, 'Anda tidak memiliki akses untuk mengubah batch toko lain.');
        }

        $validated = $request->validate([
            'batch_number' => 'nullable|string|max:100',
            'expired_date' => 'nullable|date|after_or_equal:2000-01-01|before_or_equal:2099-12-31',
        ], [
            'batch_number.max'             => 'Nomor batch maksimal 100 karakter.',
            'expired_date.date'            => 'Format tanggal expired tidak valid.',
            'expired_date.after_or_equal'  => 'Tahun expired date minimal 2000 (contoh: 2028-04-01).',
            'expired_date.before_or_equal' => 'Tahun expired date maksimal 2099.',
        ]);

        try {
            $oldBatchNumber = $batch->batch_number;
            $oldExpiredDate = $batch->expired_date?->toDateString();

            $newBatchNumber = isset($validated['batch_number']) && trim($validated['batch_number']) !== ''
                ? trim($validated['batch_number'])
                : null;
            $newExpiredDate = !empty($validated['expired_date'])
                ? Carbon::parse($validated['expired_date'])->toDateString()
                : null;

            $batch->update([
                'batch_number' => $newBatchNumber,
                'expired_date' => $newExpiredDate,
            ]);

            Log::info('StockBatch info updated', [
                'batch_id'         => $batch->id,
                'store_id'         => $currentStoreId,
                'user_id'          => auth()->id(),
                'old_batch_number' => $oldBatchNumber,
                'new_batch_number' => $newBatchNumber,
                'old_expired_date' => $oldExpiredDate,
                'new_expired_date' => $newExpiredDate,
            ]);

            return back()->with('success', 'Data batch (No. Batch & Expired Date) berhasil diperbarui.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal memperbarui data batch: ' . $e->getMessage());
        }
    }
}
