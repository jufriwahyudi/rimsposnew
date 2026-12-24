<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\ProductVariant;
use App\Models\ProductVariantBarcode;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\VariantAttribute;
use App\Services\JournalEntryService;
use App\Services\StockAdjustmentPostingService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Milon\Barcode\DNS1D;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Str;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\ProductCategory;

class ProdukController extends Controller
{
    public function index()
    {
        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';

        $loyaltyService = app(\App\Services\LoyaltyPointService::class);
        $pointSettings = $loyaltyService->getSettings(session('store_id'));
        $showRewardPoints = $pointSettings && $pointSettings->is_active && in_array($pointSettings->earning_method, ['product', 'hybrid']);

        return view('produk.index', compact('isFnB', 'showRewardPoints'));
    }

    public function downloadTemplate()
    {
        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';

        $loyaltyService = app(\App\Services\LoyaltyPointService::class);
        $pointSettings = $loyaltyService->getSettings(session('store_id'));
        $showRewardPoints = $pointSettings && $pointSettings->is_active && in_array($pointSettings->earning_method, ['product', 'hybrid']);

        $fileName = 'template_import_produk_' . ($isFnB ? 'fnb' : 'retail') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\ProductTemplateExport($isFnB, $showRewardPoints),
            $fileName
        );
    }

    public function importProses(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
            'dry_run' => 'nullable',
        ]);

        try {
            $store = Store::find(session('store_id'));
            $isFnB = $store && $store->business_type === 'fnb';

            $loyaltyService = app(\App\Services\LoyaltyPointService::class);
            $pointSettings = $loyaltyService->getSettings(session('store_id'));
            $showRewardPoints = $pointSettings && $pointSettings->is_active && in_array($pointSettings->earning_method, ['product', 'hybrid']);

            $importService = new \App\Services\ProductImportService();
            $result = $importService->import([
                'file' => $request->file('file'),
                'store_id' => session('store_id'),
                'is_fnb' => $isFnB,
                'show_reward_points' => $showRewardPoints,
                'dry_run' => $request->has('dry_run') || $request->boolean('dry_run'),
            ]);

            return response()->json(array_merge(['success_status' => true], $result));
        } catch (\Exception $e) {
            return response()->json([
                'success_status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function downloadStockTemplate()
    {
        $storeId = session('store_id');
        $fileName = 'template_import_stok_awal.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\StockTemplateExport($storeId),
            $fileName
        );
    }

    public function importStockProses(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
            'transaction_type' => 'required|in:purchase_order,stock_adjustment',
            'dry_run' => 'nullable',
        ]);

        try {
            $importService = new \App\Services\StockImportService();
            $result = $importService->import([
                'file' => $request->file('file'),
                'store_id' => session('store_id'),
                'transaction_type' => $request->transaction_type,
                'dry_run' => $request->has('dry_run') || $request->boolean('dry_run'),
            ]);

            return response()->json(array_merge(['success_status' => true], $result));
        } catch (\Exception $e) {
            return response()->json([
                'success_status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function datatables(Request $request)
    {
        $query = Product::query()
            ->select('products.*')
            ->with('category')
            ->withCount(['variants' => fn($q) => $q->where('is_active', 'Y')])
            ->withStockWarehouse()
            ->withStockStore();

        return DataTables::of($query)
            ->addColumn('select', function ($p) {
                return '<input type="checkbox" class="form-check-input produk-check-item" value="' . $p->id . '">';
            })
            ->addColumn('kategori', fn($p) => $p->category?->name ?? '-')
            ->addColumn('aksi', function ($p) {
                $edit    = route('produk.edit', $p);
                $detail  = route('produk.show', $p);
                $destroy = route('produk.destroy', $p);
                return '<div class="d-inline-flex justify-content-center gap-1 text-nowrap">'
                    . '<a href="' . $edit . '" class="btn btn-sm btn-warning"><i class="bi bi-pencil-square"></i> Edit</a>'
                    . '<a href="' . $detail . '" class="btn btn-sm btn-info text-white"><i class="bi bi-eye"></i> Detail</a>'
                    . '<button type="button" class="btn btn-sm btn-danger btn-delete-produk" data-id="' . $p->id . '" data-nama="' . e($p->nama_produk) . '" data-url="' . $destroy . '"><i class="bi bi-trash"></i> Hapus</button>'
                    . '</div>';
            })
            ->filterColumn('nama_produk', function ($q, $keyword) {
                $q->where(function ($q) use ($keyword) {
                    $q->where('nama_produk', 'like', "%$keyword%")
                        ->orWhere('kode_produk', 'like', "%$keyword%");
                });
            })
            ->rawColumns(['select', 'aksi'])
            ->make(true);
    }
    public function create()
    {
        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';
        $tenants = $isFnB ? Tenant::where('store_id', session('store_id'))->where('stts', 'Y')->get() : collect();
        $categories = ProductCategory::where('store_id', session('store_id'))
            ->where('is_active', true)
            ->orderBy('sort_order', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        $loyaltyService = app(\App\Services\LoyaltyPointService::class);
        $pointSettings = $loyaltyService->getSettings(session('store_id'));
        $showRewardPoints = $pointSettings && $pointSettings->is_active && in_array($pointSettings->earning_method, ['product', 'hybrid']);
        $hasMultiUnit = $store && (bool) $store->addon_multi_unit;
        $hasFEFO = (bool) ($store && ($store->addon_fefo || $store->business_type === 'pharmacy'));

        return view('produk.create', compact('isFnB', 'tenants', 'categories', 'showRewardPoints', 'hasMultiUnit', 'hasFEFO'));
    }
    public function store(Request $request)
    {
        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';

        $rules = [
            'kode'                    => 'required|string|max:50|unique:products,kode_produk',
            'nama'                    => 'required|string|max:150',
            'base_unit'               => 'nullable|string|max:30',
            'category_id'             => 'nullable|exists:product_categories,id',
            'product_type'            => 'nullable|in:SINGLE,SERVICE,RECIPE',
            'default_commission_type' => 'nullable|in:none,percentage,fixed',
            'default_commission_rate' => 'nullable|numeric|min:0',
            'variants'                => 'nullable|array',
            'variants.*.nama'         => 'nullable|string|max:150',
            'variants.*.barcode'      => 'nullable|string|max:100',
            'variants.*.harga'        => 'nullable|numeric|min:0',
            'variants.*.reward_points' => 'nullable|integer|min:0',
            'variants.*.initial_stock'        => 'nullable|integer|min:0',
            'variants.*.initial_posisi'       => 'nullable|in:store,warehouse',
            'variants.*.initial_cost'         => 'nullable|numeric|min:0',
            'variants.*.initial_expired_date' => 'nullable|date',
            'units'                   => 'nullable|array',
            'units.*.name'            => 'nullable|string|max:50',
            'units.*.multiplier'      => 'nullable|integer|min:2',
            'units.*.price'           => 'nullable|numeric|min:0',
            'units.*.barcode'         => 'nullable|string|max:100',
        ];

        if ($isFnB) {
            $rules['tenant_id'] = 'nullable|exists:tenants,id';
            $rules['image'] = 'nullable|image|max:2048';
            $rules['variants.*.track_stock'] = 'nullable|boolean';
            $rules['variants.*.cost_price_manual'] = 'nullable|numeric|min:0';
            $rules['variants.*.commission_type'] = 'nullable|in:global,percentage,nominal';
            $rules['variants.*.commission_rate'] = 'nullable|numeric|min:0';
        }

        $request->validate($rules);
        try {
            DB::transaction(function () use ($request, $isFnB) {
                $imagePath = null;
                if ($request->hasFile('image')) {
                    $imagePath = $request->file('image')->store('products', 'public');
                }

                $product = Product::create([
                    'store_id'                => session('store_id'),
                    'kode_produk'             => strtoupper($request->kode),
                    'nama_produk'             => $request->nama,
                    'base_unit'               => $request->base_unit ?: 'Pcs',
                    'deskripsi'               => $request->deskripsi,
                    'category_id'             => $request->category_id,
                    'product_type'            => $request->product_type ?? 'SINGLE',
                    'default_commission_type' => $request->default_commission_type ?? 'none',
                    'default_commission_rate' => $request->default_commission_rate ?? 0,
                    'tenant_id'               => $request->tenant_id,
                    'image'                   => $imagePath,
                ]);

                $variants = $request->variants ?? [];
                if (empty($variants)) {
                    $variants = [['nama' => '', 'barcode' => '', 'harga' => 0, 'reward_points' => 0]];
                }

                $initialStockByPosisi = [];
                $productType = $request->product_type ?? 'SINGLE';

                foreach ($variants as $i => $v) {
                    if (!empty($v['barcode'])) {
                        $barcode = strtoupper($v['barcode']);
                        if (ProductVariant::where('barcode', $barcode)->exists()) {
                            throw new \Exception("Barcode '{$barcode}' sudah digunakan.");
                        }
                    } else {
                        do {
                            $barcode = strtoupper(Str::random(8));
                        } while (ProductVariant::where('barcode', $barcode)->exists());
                    }

                    $sku = $product->kode_produk . '-' . str_pad($i + 1, 3, '0', STR_PAD_LEFT);

                    $variantData = [
                        'store_id'     => session('store_id'),
                        'product_id'   => $product->id,
                        'variant_name' => $v['nama'] ?? '',
                        'sku'          => $sku,
                        'barcode'      => $barcode,
                        'harga_jual'   => $v['harga'] ?? 0,
                        'reward_points' => $v['reward_points'] ?? 0,
                    ];

                    if ($isFnB) {
                        $variantData['track_stock'] = isset($v['track_stock']) ? (bool)$v['track_stock'] : true;
                        $variantData['cost_price_manual'] = $v['cost_price_manual'] ?? 0;
                        $variantData['commission_type'] = $v['commission_type'] ?? 'global';
                        $variantData['commission_rate'] = $v['commission_rate'] ?? 0;
                    }

                    $pv = ProductVariant::create($variantData);

                    $pv->barcodes()->create([
                        'barcode'   => $barcode,
                        'is_active' => 'Y',
                    ]);

                    $initialQty = (int) ($v['initial_stock'] ?? 0);
                    $shouldTrackStock = $productType === 'SINGLE' && (!$isFnB || (bool) ($variantData['track_stock'] ?? true));
                    if ($shouldTrackStock && $initialQty > 0) {
                        $posisi = in_array($v['initial_posisi'] ?? 'store', ['store', 'warehouse'], true)
                            ? ($v['initial_posisi'] ?? 'store')
                            : 'store';
                        $initialCost = (float) ($v['initial_cost'] ?? 0);
                        $initialStockByPosisi[$posisi][] = [
                            'variant_id'   => $pv->id,
                            'qty'          => $initialQty,
                            'cost'         => $initialCost,
                            'expired_date' => !empty($v['initial_expired_date']) ? $v['initial_expired_date'] : null,
                        ];
                    }
                }

                if (!empty($initialStockByPosisi)) {
                    $postingService = app(StockAdjustmentPostingService::class);
                    foreach ($initialStockByPosisi as $posisi => $items) {
                        $adjustment = StockAdjustment::create([
                            'store_id'       => session('store_id'),
                            'code'           => $this->generateAdjustmentCode('SA'),
                            'effective_date' => now()->toDateString(),
                            'posisi'         => $posisi,
                            'reason_type'    => 'CORRECTION',
                            'notes'          => 'Stok awal saat pembuatan produk ' . $product->nama_produk,
                            'status'         => 'DRAFT',
                            'created_by'     => auth()->id(),
                        ]);

                        foreach ($items as $item) {
                            StockAdjustmentItem::create([
                                'stock_adjustment_id' => $adjustment->id,
                                'product_variant_id'  => $item['variant_id'],
                                'expired_date'        => $item['expired_date'],
                                'qty'                 => $item['qty'],
                                'cost'                => $item['cost'],
                                'total_value'         => $item['qty'] * $item['cost'],
                            ]);
                        }

                        $postingService->post($adjustment);
                    }
                }

                // Simpan Satuan Kemasan Bertingkat (Multi-Satuan)
                if ($request->has('units') && is_array($request->units)) {
                    foreach ($request->units as $u) {
                        if (!empty($u['name']) && !empty($u['multiplier']) && isset($u['price'])) {
                            $product->units()->create([
                                'name'                => trim($u['name']),
                                'multiplier'          => (int) $u['multiplier'],
                                'price'               => (float) $u['price'],
                                'barcode'             => !empty($u['barcode']) ? strtoupper(trim($u['barcode'])) : null,
                                'is_default_purchase' => !empty($u['is_default_purchase']),
                                'is_active'           => true,
                            ]);
                        }
                    }
                }
            });

            return redirect()
                ->route('produk.index')
                ->with('success', 'Produk berhasil disimpan');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    public function show($id)
    {
        $product = Product::with([
            'units',
            'variants' => function ($q) {
                $q->with([
                    'variantAttributes.attribute',
                    'variantAttributes.value',
                    'barcodeActive',
                    'batches' => function ($b) {
                        $b->where('qty_sisa', '>', 0)
                            ->orderByRaw('CASE WHEN expired_date IS NOT NULL THEN 0 ELSE 1 END')
                            ->orderBy('expired_date', 'asc')
                            ->orderBy('tanggal_masuk', 'asc');
                    }
                ])
                    ->where('is_active', 'Y');
            }
        ])
            ->withStockWarehouse()
            ->withStockStore()
            ->findOrFail($id);
        // dd($product);

        // 🔹 Cek apakah produk punya attribute Divisi
        $hasDivisi = $product->variants->contains(function ($variant) {
            return $variant->variantAttributes
                ->contains(fn($va) => $va->attribute->nama === 'Divisi');
        });

        // 🔹 Grouping variant (adaptif)
        if ($hasDivisi) {
            $variantsByGroup = $product->variants
                ->sortBy(function ($variant) {
                    return $variant->variantAttributes
                        ->firstWhere('attribute.nama', 'Divisi')
                        ?->value?->urutan ?? 999;
                })
                ->groupBy(function ($variant) {
                    return $variant->variantAttributes
                        ->firstWhere('attribute.nama', 'Divisi')
                        ?->value?->nama ?? 'Lainnya';
                });
        } else {
            // Produk sederhana (Gender saja, dll)
            $variantsByGroup = collect([
                'Varian' => $product->variants
            ]);
        }
        // dd(json_encode($product, JSON_PRETTY_PRINT));
        $store = Store::find(session('store_id') ?: $product->store_id);
        $isFnB = $store && $store->business_type === 'fnb';
        $hasMultiUnit = (bool) ($store && $store->addon_multi_unit);
        $hasFEFO = (bool) ($store && ($store->addon_fefo || $store->business_type === 'pharmacy'));

        $activeBatches = $product->variants->flatMap(function ($v) {
            return $v->batches;
        })->sortBy(function ($b) {
            return $b->expired_date ? $b->expired_date->timestamp : 9999999999;
        })->values();

        $loyaltyService = app(\App\Services\LoyaltyPointService::class);
        $pointSettings = $loyaltyService->getSettings(session('store_id'));
        $showRewardPoints = $pointSettings && $pointSettings->is_active && in_array($pointSettings->earning_method, ['product', 'hybrid']);

        return view('produk.show', compact('product', 'variantsByGroup', 'hasDivisi', 'isFnB', 'showRewardPoints', 'hasMultiUnit', 'hasFEFO', 'activeBatches'));
    }
    public function showVariantDetail(Product $product, ProductVariant $variant)
    {
        abort_if($variant->product_id !== $product->id, 404);

        $warehouseMovements = StockMovement::whereHas('batch', function ($q) use ($variant) {
            $q->where('product_variant_id', $variant->id)
                ->where('posisi', 'warehouse');
        })
            ->orderBy('created_at', 'asc')
            ->get();

        // Mutasi Toko
        $storeMovements = StockMovement::whereHas('batch', function ($q) use ($variant) {
            $q->where('product_variant_id', $variant->id)
                ->where('posisi', 'store');
        })
            ->orderBy('created_at', 'asc')
            ->get();
        $variant->load('barcodes');

        // dd(json_encode($variant, JSON_PRETTY_PRINT));

        return view('produk.mutasistok', compact(
            'product',
            'variant',
            'warehouseMovements',
            'storeMovements'
        ));
    }

    public function adjustStock(Request $request, Product $product, ProductVariant $variant)
    {
        abort_if($variant->product_id !== $product->id, 404);

        $request->validate([
            'posisi'          => 'required|in:warehouse,store',
            'adjustment_type' => 'required|in:increase,decrease',
            'qty'             => 'required|integer|min:1',
            'cost'            => 'required_if:adjustment_type,increase|numeric|min:0|nullable',
            'notes'           => 'nullable|string|max:500',
            'effective_date'  => 'required|date',
        ]);

        try {
            DB::transaction(function () use ($request, $variant) {
                // Generate code
                $code = $this->generateAdjustmentCode('SA');

                $posisi = $request->posisi;
                $qty = (int) $request->qty;
                $cost = (float) $request->cost;
                $isIncrease = $request->adjustment_type === 'increase';

                // Create StockAdjustment (DRAFT)
                $adjustment = StockAdjustment::create([
                    'store_id'       => session('store_id'),
                    'code'           => $code,
                    'effective_date' => $request->effective_date,
                    'posisi'         => $posisi,
                    'reason_type'    => 'CORRECTION',
                    'notes'          => $request->notes ?? 'Penyesuaian stok langsung untuk variant #' . $variant->sku,
                    'status'         => 'DRAFT',
                    'created_by'     => auth()->id(),
                ]);

                if ($isIncrease) {
                    // Tambah stok — posting service akan membuat batch baru
                    StockAdjustmentItem::create([
                        'stock_adjustment_id' => $adjustment->id,
                        'product_variant_id'  => $variant->id,
                        'qty'                 => $qty,
                        'cost'                => $cost,
                        'total_value'         => $qty * $cost,
                    ]);
                } else {
                    // Kurang stok — FIFO otomatis
                    $remaining = $qty;
                    $batches = StockBatch::where('product_variant_id', $variant->id)
                        ->where('posisi', $posisi)
                        ->where('qty_sisa', '>', 0)
                        ->orderBy('created_at') // FIFO
                        ->get();

                    if ($batches->isEmpty()) {
                        throw new Exception('Tidak ada stok tersedia di posisi ' . $posisi . '.');
                    }

                    $totalAvailable = $batches->sum('qty_sisa');
                    if ($totalAvailable < $qty) {
                        throw new Exception('Stok tidak mencukupi. Tersedia: ' . $totalAvailable . ', diminta: ' . $qty . '.');
                    }

                    foreach ($batches as $batch) {
                        if ($remaining <= 0) {
                            break;
                        }
                        $takeQty = min($batch->qty_sisa, $remaining);

                        StockAdjustmentItem::create([
                            'stock_adjustment_id' => $adjustment->id,
                            'product_variant_id'  => $variant->id,
                            'stock_batch_id'      => $batch->id,
                            'qty'                 => -$takeQty,
                            'cost'                => $batch->harga_beli,
                            'total_value'         => - ($takeQty * $batch->harga_beli),
                        ]);

                        $remaining -= $takeQty;
                    }
                }

                // Posting adjustment via existing service
                $service = app(StockAdjustmentPostingService::class);
                $result = $service->post($adjustment);

                // Generate jurnal akuntansi
                if (config('app.jurnal_transaksi')) {
                    $this->generateAdjustmentJournal($adjustment, $result);
                }
            });

            return redirect()->back()->with('success', 'Penyesuaian stok berhasil diposting. Stok ' . $variant->variant_label . ' telah diperbarui.');
        } catch (Exception $e) {
            Log::error('Gagal melakukan penyesuaian stok langsung', [
                'variant_id' => $variant->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()->withInput()->with('error', 'Gagal melakukan penyesuaian stok: ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        $product = Product::with([
            'variants' => function ($q) {
                $q->with('variantAttributes.attribute', 'variantAttributes.value')
                    ->where('is_active', 'Y');
            }
        ])->findOrFail($id);

        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';
        $tenants = $isFnB ? Tenant::where('store_id', session('store_id'))->where('stts', 'Y')->get() : collect();

        $loyaltyService = app(\App\Services\LoyaltyPointService::class);
        $pointSettings = $loyaltyService->getSettings(session('store_id'));
        $showRewardPoints = $pointSettings && $pointSettings->is_active && in_array($pointSettings->earning_method, ['product', 'hybrid']);

        // 🔹 Cek apakah produk punya attribute Divisi
        $hasDivisi = $product->variants->contains(function ($variant) {
            return $variant->variantAttributes
                ->contains(fn($va) => $va->attribute->nama === 'Divisi');
        });

        // 🔹 Grouping variant (adaptif)
        if ($hasDivisi) {
            $variantsByGroup = $product->variants
                ->sortBy(function ($variant) {
                    return $variant->variantAttributes
                        ->firstWhere('attribute.nama', 'Divisi')
                        ?->value?->urutan ?? 999;
                })
                ->groupBy(function ($variant) {
                    return $variant->variantAttributes
                        ->firstWhere('attribute.nama', 'Divisi')
                        ?->value?->nama ?? 'Lainnya';
                });
        } else {
            // Produk sederhana (Gender saja, dll)
            $variantsByGroup = collect([
                'Varian' => $product->variants
            ]);
        }

        // 🔹 Existing variant (untuk JS: disable & deteksi duplikat)
        $existingVariants = collect([]);

        // 🔹 Attribute master (tidak lagi dibutuhkan, kosongkan)
        $attributes = collect([]);

        $categories = ProductCategory::where('store_id', session('store_id'))
            ->where('is_active', true)
            ->orderBy('sort_order', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        $product->load('units');
        $hasMultiUnit = $store && (bool) $store->addon_multi_unit;

        return view('produk.edit', compact(
            'product',
            'attributes',
            'existingVariants',
            'variantsByGroup',
            'hasDivisi',
            'isFnB',
            'tenants',
            'categories',
            'showRewardPoints',
            'hasMultiUnit'
        ));
    }

    public function update(Request $request, $id)
    {
        $product = Product::findOrFail($id);
        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';

        $rules = [
            'nama'                    => 'required|string|max:150',
            'base_unit'               => 'nullable|string|max:30',
            'category_id'             => 'nullable|exists:product_categories,id',
            'product_type'            => 'nullable|in:SINGLE,SERVICE,RECIPE',
            'default_commission_type' => 'nullable|in:none,percentage,fixed',
            'default_commission_rate' => 'nullable|numeric|min:0',
            'units'                   => 'nullable|array',
            'units.*.id'              => 'nullable|integer',
            'units.*.name'            => 'nullable|string|max:50',
            'units.*.multiplier'      => 'nullable|integer|min:2',
            'units.*.price'           => 'nullable|numeric|min:0',
            'units.*.barcode'         => 'nullable|string|max:100',
        ];

        if ($isFnB) {
            $rules['tenant_id'] = 'nullable|exists:tenants,id';
            $rules['image'] = 'nullable|image|max:2048';
        }

        $request->validate($rules);

        $productData = [
            'nama_produk'             => $request->nama,
            'base_unit'               => $request->base_unit ?: ($product->base_unit ?: 'Pcs'),
            'deskripsi'               => $request->deskripsi,
            'category_id'             => $request->category_id,
            'product_type'            => $request->product_type ?? $product->product_type,
            'default_commission_type' => $request->default_commission_type ?? 'none',
            'default_commission_rate' => $request->default_commission_rate ?? 0,
        ];

        if ($isFnB) {
            $productData['tenant_id'] = $request->tenant_id;
            if ($request->hasFile('image')) {
                if ($product->image) {
                    \Storage::disk('public')->delete($product->image);
                }
                $productData['image'] = $request->file('image')->store('products', 'public');
            }
        }
        $product->update($productData);

        // Sync Satuan Kemasan Bertingkat (Multi-Satuan)
        if ($request->has('units') && is_array($request->units)) {
            $keptUnitIds = [];
            foreach ($request->units as $u) {
                if (!empty($u['name']) && !empty($u['multiplier']) && isset($u['price'])) {
                    $unitId = $u['id'] ?? null;
                    $unitData = [
                        'name'                => trim($u['name']),
                        'multiplier'          => (int) $u['multiplier'],
                        'price'               => (float) $u['price'],
                        'barcode'             => !empty($u['barcode']) ? strtoupper(trim($u['barcode'])) : null,
                        'is_default_purchase' => !empty($u['is_default_purchase']),
                        'is_active'           => true,
                    ];
                    if ($unitId && $existing = $product->units()->find($unitId)) {
                        $existing->update($unitData);
                        $keptUnitIds[] = $existing->id;
                    } else {
                        $newUnit = $product->units()->create($unitData);
                        $keptUnitIds[] = $newUnit->id;
                    }
                }
            }
            $product->units()->whereNotIn('id', $keptUnitIds)->delete();
        } elseif ($request->has('units_submitted')) {
            $product->units()->delete();
        }

        return redirect()
            ->route('produk.edit', $product->id)
            ->with('success', 'Produk berhasil diperbarui');
    }

    public function destroy(Request $request, $id)
    {
        $product = Product::withoutGlobalScopes()->findOrFail($id);

        // Pastikan produk milik store aktif jika session/store_id tersedia
        $currentStoreId = session('store_id') ?: $request->input('store_id');
        if ($product->store_id && $currentStoreId && $product->store_id != $currentStoreId) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk menghapus produk ini.',
            ], 403);
        }

        try {
            $result = static::deleteProductsBatch(collect([$product]));
            if ($result['soft_deleted'] > 0) {
                Log::info("Produk ID {$id} berhasil di-soft-delete.", ['store_id' => $currentStoreId]);

                return response()->json([
                    'success' => true,
                    'type'    => 'soft_delete',
                    'message' => 'Produk memiliki riwayat transaksi, sehingga produk diarsipkan (soft delete). deleted_at telah terisi dan produk tidak akan muncul lagi di POS.',
                ], 200);
            }

            Log::info("Produk ID {$id} berhasil di-hard-delete.", ['store_id' => $currentStoreId]);

            return response()->json([
                'success' => true,
                'type'    => 'hard_delete',
                'message' => 'Produk belum memiliki riwayat transaksi dan berhasil dihapus permanen dari sistem.',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error saat menghapus produk: ' . $e->getMessage(), ['product_id' => $id]);
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghapus produk: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Hapus kolektif produk berdasarkan daftar ID pada store aktif.
     */
    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'product_ids'   => 'required|array|min:1',
            'product_ids.*' => 'integer',
        ]);

        $currentStoreId = session('store_id') ?: $request->input('store_id');
        $productIds = array_values(array_unique(array_map('intval', $request->input('product_ids', []))));

        $query = Product::withoutGlobalScopes()
            ->whereIn('id', $productIds)
            ->whereNull('deleted_at');

        if ($currentStoreId) {
            $query->where('store_id', $currentStoreId);
        }

        $hardDeleted = 0;
        $softDeleted = 0;

        try {
            $query->chunkById(100, function ($products) use (&$hardDeleted, &$softDeleted) {
                $res = static::deleteProductsBatch($products);
                $hardDeleted += $res['hard_deleted'];
                $softDeleted += $res['soft_deleted'];
            });

            $total = $hardDeleted + $softDeleted;
            if ($total === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada produk yang ditemukan untuk dihapus.',
                ], 404);
            }

            Log::info('Bulk delete produk berhasil.', [
                'store_id'     => $currentStoreId,
                'hard_deleted' => $hardDeleted,
                'soft_deleted' => $softDeleted,
            ]);

            $parts = [];
            if ($hardDeleted > 0) {
                $parts[] = "{$hardDeleted} dihapus permanen";
            }
            if ($softDeleted > 0) {
                $parts[] = "{$softDeleted} diarsipkan (soft delete karena ada riwayat transaksi)";
            }

            return response()->json([
                'success'      => true,
                'hard_deleted' => $hardDeleted,
                'soft_deleted' => $softDeleted,
                'total'        => $total,
                'message'      => "Berhasil memproses {$total} produk: " . implode(', ', $parts) . '.',
            ]);
        } catch (\Exception $e) {
            Log::error('Error saat bulk delete produk: ' . $e->getMessage(), [
                'store_id' => $currentStoreId,
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghapus produk: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Hapus sekumpulan produk secara aman dalam 1 transaksi DB (batch per chunk):
     * - Hard delete jika produk belum punya riwayat transaksi
     * - Soft delete jika produk sudah punya riwayat transaksi
     */
    public static function deleteProductsBatch($products): array
    {
        if ($products->isEmpty()) {
            return ['hard_deleted' => 0, 'soft_deleted' => 0];
        }

        $productIds = $products->pluck('id')->all();

        $variants = ProductVariant::withoutGlobalScopes()
            ->whereIn('product_id', $productIds)
            ->get(['id', 'product_id']);

        $allVariantIds = $variants->pluck('id')->all();
        $variantToProduct = $variants->pluck('product_id', 'id')->all();

        $txVariantIds = [];
        if (!empty($allVariantIds)) {
            $sources = [
                \App\Models\SaleItem::whereIn('product_variant_id', $allVariantIds),
                \App\Models\PurchaseOrderItem::whereIn('product_variant_id', $allVariantIds),
                \App\Models\StockMovement::whereIn('product_variant_id', $allVariantIds),
                \App\Models\StockTransferItem::whereIn('product_variant_id', $allVariantIds),
                \App\Models\StockAdjustmentItem::whereIn('product_variant_id', $allVariantIds),
                \App\Models\StockOpnameItem::whereIn('product_variant_id', $allVariantIds),
                \App\Models\StockBatch::whereIn('product_variant_id', $allVariantIds)
                    ->where(function ($q) {
                        $q->where('qty_awal', '>', 0)
                            ->orWhere('qty_sisa', '>', 0)
                            ->orWhereHas('movements');
                    }),
                \App\Models\ServiceOrderItem::whereIn('product_variant_id', $allVariantIds),
            ];

            foreach ($sources as $query) {
                $ids = $query->distinct()->pluck('product_variant_id')->all();
                foreach ($ids as $vid) {
                    $txVariantIds[$vid] = true;
                }
            }
        }

        $hasTxProductIds = [];
        foreach (array_keys($txVariantIds) as $vid) {
            if (isset($variantToProduct[$vid])) {
                $hasTxProductIds[$variantToProduct[$vid]] = true;
            }
        }

        $softProductIds = [];
        $hardProductIds = [];
        foreach ($products as $product) {
            if (isset($hasTxProductIds[$product->id])) {
                $softProductIds[] = $product->id;
            } else {
                $hardProductIds[] = $product->id;
            }
        }

        $softVariantIds = $variants->whereIn('product_id', $softProductIds)->pluck('id')->all();
        $hardVariantIds = $variants->whereIn('product_id', $hardProductIds)->pluck('id')->all();
        $hardImages = $products->whereIn('id', $hardProductIds)->pluck('image')->filter()->all();

        DB::transaction(function () use ($softProductIds, $softVariantIds, $hardProductIds, $hardVariantIds, $hardImages) {
            if (!empty($softProductIds)) {
                if (!empty($softVariantIds)) {
                    ProductVariant::withoutGlobalScopes()
                        ->whereIn('id', $softVariantIds)
                        ->update(['is_active' => 'N']);
                }
                \App\Models\ProductUnit::whereIn('product_id', $softProductIds)
                    ->update(['is_active' => false]);
                Product::withoutGlobalScopes()
                    ->whereIn('id', $softProductIds)
                    ->delete();
            }

            if (!empty($hardProductIds)) {
                if (!empty($hardVariantIds)) {
                    \App\Models\VariantAttribute::whereIn('product_variant_id', $hardVariantIds)->delete();
                    \App\Models\ProductVariantBarcode::whereIn('product_variant_id', $hardVariantIds)->delete();
                    \App\Models\DiscountItem::whereIn('product_variant_id', $hardVariantIds)->delete();
                    \App\Models\StockBatch::whereIn('product_variant_id', $hardVariantIds)->delete();
                    ProductVariant::withoutGlobalScopes()->whereIn('id', $hardVariantIds)->delete();
                }
                \App\Models\ProductUnit::whereIn('product_id', $hardProductIds)->delete();
                \App\Models\ProductRecipe::whereIn('product_id', $hardProductIds)->delete();

                foreach ($hardImages as $image) {
                    if (\Illuminate\Support\Facades\Storage::disk('public')->exists($image)) {
                        \Illuminate\Support\Facades\Storage::disk('public')->delete($image);
                    }
                }

                Product::withoutGlobalScopes()
                    ->whereIn('id', $hardProductIds)
                    ->forceDelete();
            }
        });

        return [
            'hard_deleted' => count($hardProductIds),
            'soft_deleted' => count($softProductIds),
        ];
    }

    public function storeVariant(Request $request)
    {
        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';

        $rules = [
            'product_id'            => 'required|exists:products,id',
            'variants'              => 'required|array|min:1',
            'variants.*.nama'       => 'nullable|string|max:150',
            'variants.*.sku'        => 'nullable|string|max:100',
            'variants.*.barcode'    => 'nullable|string|max:100',
            'variants.*.harga_jual' => 'nullable|numeric|min:0',
            'variants.*.reward_points' => 'nullable|integer|min:0',
        ];

        if ($isFnB) {
            $rules['variants.*.track_stock'] = 'nullable|boolean';
            $rules['variants.*.cost_price_manual'] = 'nullable|numeric|min:0';
            $rules['variants.*.commission_type'] = 'nullable|in:global,percentage,nominal';
            $rules['variants.*.commission_rate'] = 'nullable|numeric|min:0';
        }

        $request->validate($rules);

        try {
            DB::transaction(function () use ($request, $isFnB) {
                $product = Product::findOrFail($request->product_id);
                $existingCount = $product->variants()->count();

                foreach ($request->variants as $i => $v) {
                    if (!empty($v['barcode'])) {
                        $barcode = strtoupper($v['barcode']);
                        if (ProductVariant::where('barcode', $barcode)->exists() || ProductVariantBarcode::where('barcode', $barcode)->exists()) {
                            throw new \Exception("Barcode '{$barcode}' sudah digunakan.");
                        }
                    } else {
                        do {
                            $barcode = strtoupper(Str::random(8));
                        } while (ProductVariant::where('barcode', $barcode)->exists() || ProductVariantBarcode::where('barcode', $barcode)->exists());
                    }

                    if (!empty($v['sku'])) {
                        $sku = strtoupper($v['sku']);
                        if (ProductVariant::where('store_id', session('store_id'))->where('sku', $sku)->exists()) {
                            throw new \Exception("SKU '{$sku}' sudah digunakan.");
                        }
                    } else {
                        $counter = $existingCount + $i + 1;
                        do {
                            $sku = $product->kode_produk . '-' . str_pad($counter, 3, '0', STR_PAD_LEFT);
                            $counter++;
                        } while (ProductVariant::where('store_id', session('store_id'))->where('sku', $sku)->exists());
                    }

                    $variantData = [
                        'store_id'     => session('store_id'),
                        'product_id'   => $product->id,
                        'variant_name' => $v['nama'] ?? '',
                        'sku'          => $sku,
                        'barcode'      => $barcode,
                        'harga_jual'   => $v['harga_jual'] ?? 0,
                        'reward_points' => $v['reward_points'] ?? 0,
                    ];

                    if ($isFnB) {
                        $variantData['track_stock'] = isset($v['track_stock']) ? (bool)$v['track_stock'] : true;
                        $variantData['cost_price_manual'] = $v['cost_price_manual'] ?? 0;
                        $variantData['commission_type'] = $v['commission_type'] ?? 'global';
                        $variantData['commission_rate'] = $v['commission_rate'] ?? 0;
                    }

                    $pv = ProductVariant::create($variantData);

                    $pv->barcodes()->create([
                        'barcode'   => $barcode,
                        'is_active' => 'Y',
                    ]);
                }
            });

            return response()->json(['success' => true, 'message' => 'Varian berhasil ditambahkan.', 'icon' => 'success'], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan: ' . $e->getMessage(), 'icon' => 'error'], 500);
        }
    }
    public function destroyVariant($variant)
    {
        if (!($variant instanceof ProductVariant)) {
            $variant = ProductVariant::withoutGlobalScopes()->findOrFail($variant);
        }

        $currentStoreId = session('store_id');
        if ($currentStoreId && $variant->store_id && $variant->store_id != $currentStoreId) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk menghapus varian ini.',
                'icon'    => 'error',
            ], 403);
        }

        $variantId = $variant->id;

        // Cek riwayat transaksi & pergerakan stok
        $hasSales         = \App\Models\SaleItem::where('product_variant_id', $variantId)->exists();
        $hasPurchases     = \App\Models\PurchaseOrderItem::where('product_variant_id', $variantId)->exists();
        $hasMovements     = \App\Models\StockMovement::where('product_variant_id', $variantId)->exists();
        $hasTransfers     = \App\Models\StockTransferItem::where('product_variant_id', $variantId)->exists();
        $hasAdjustments   = \App\Models\StockAdjustmentItem::where('product_variant_id', $variantId)->exists();
        $hasOpnames       = \App\Models\StockOpnameItem::where('product_variant_id', $variantId)->exists();
        $hasBatches       = \App\Models\StockBatch::where('product_variant_id', $variantId)
            ->where(function ($q) {
                $q->where('qty_awal', '>', 0)
                    ->orWhere('qty_sisa', '>', 0)
                    ->orWhereHas('movements');
            })->exists();
        $hasServiceOrders = \App\Models\ServiceOrderItem::where('product_variant_id', $variantId)->exists();
        $hasConsignment   = \App\Models\DailyConsignmentItem::where('product_variant_id', $variantId)->exists()
            || \App\Models\ConsignorItem::where('product_variant_id', $variantId)->exists();

        $hasTransactions = $hasSales || $hasPurchases || $hasMovements || $hasTransfers
            || $hasAdjustments || $hasOpnames || $hasBatches || $hasServiceOrders || $hasConsignment;

        if ($hasTransactions) {
            // SOFT DEACTIVATE: Ada transaksi/riwayat stok, nonaktifkan agar integritas laporan keuangan terjaga
            DB::transaction(function () use ($variant) {
                $variant->update([
                    'is_active'    => 'N',
                    'is_available' => false,
                ]);
                $variant->units()->update(['is_active' => false]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Varian memiliki riwayat transaksi/penjualan. Varian dinonaktifkan (arsip) agar laporan keuangan & riwayat transaksi tetap akurat.',
                'icon'    => 'info',
            ], 200);
        }

        try {
            DB::transaction(function () use ($variant, $variantId) {
                // Hapus relasi attribute
                $variant->variantAttributes()->delete();

                // Hapus barcode varian
                $variant->barcodes()->delete();

                // Hapus diskon terkait varian jika ada
                \App\Models\DiscountItem::where('product_variant_id', $variantId)->delete();

                // Hapus satuan kemasan multi-unit varian
                $variant->units()->delete();

                // Hapus resep jika ada
                \App\Models\ProductRecipe::where('product_variant_id', $variantId)->delete();

                // Hapus batch kosong (jika ada)
                $variant->batches()->delete();

                // Hapus variant
                $variant->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Varian berhasil dihapus.',
                'icon'    => 'success',
            ], 200);
        } catch (\Throwable $e) {
            // Fallback safety net: jika ada foreign key constraint violation (SQLSTATE 23000 / Error 1451)
            if ($e instanceof \Illuminate\Database\QueryException && ($e->errorInfo[1] ?? null) == 1451) {
                $variant->update([
                    'is_active'    => 'N',
                    'is_available' => false,
                ]);
                $variant->units()->update(['is_active' => false]);

                return response()->json([
                    'success' => true,
                    'message' => 'Varian memiliki riwayat data terkait. Varian berhasil dinonaktifkan (arsip) demi menjaga integritas data.',
                    'icon'    => 'info',
                ], 200);
            }

            Log::error('Gagal menghapus varian produk', [
                'variant_id' => $variantId,
                'error'      => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage(),
                'icon'    => 'error',
            ], 500);
        }
    }

    public function updateHarga(Request $request)
    {
        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';

        $rules = [
            'variant_id' => 'required',
            'barcode' => 'required|string|max:100',
            'harga_jual' => 'required|numeric|min:0',
            'reward_points' => 'nullable|integer|min:0',
        ];

        if ($isFnB) {
            $rules['track_stock'] = 'nullable|boolean';
            $rules['cost_price_manual'] = 'nullable|numeric|min:0';
            $rules['commission_type'] = 'nullable|in:global,percentage,nominal';
            $rules['commission_rate'] = 'nullable|numeric|min:0';
        }

        $request->validate($rules);

        // Cek barcode unik
        $existingVariant = ProductVariant::where('barcode', $request->barcode)
            ->where('id', '!=', $request->variant_id)
            ->first();
        if ($existingVariant) {
            return back()->withInput()->with('error', 'Barcode sudah digunakan pada variant lain.');
        }

        $variantData = [
            'barcode' => $request->barcode,
            'harga_jual' => $request->harga_jual,
            'reward_points' => $request->reward_points ?? 0,
        ];

        if ($isFnB) {
            $variantData['track_stock'] = $request->boolean('track_stock');
            $variantData['cost_price_manual'] = $request->cost_price_manual ?? 0;
            $variantData['commission_type'] = $request->commission_type ?? 'global';
            $variantData['commission_rate'] = $request->commission_rate ?? 0;
        }

        ProductVariant::where('id', $request->variant_id)
            ->update($variantData);

        return back()->with('success', 'Harga berhasil diperbarui');
    }

    public function updateVariant(Request $request)
    {
        $store = Store::find(session('store_id'));
        $isFnB = $store && $store->business_type === 'fnb';

        $rules = [
            'variant_id'    => 'required|exists:product_variants,id',
            'variant_name'  => 'nullable|string|max:150',
            'harga_jual'    => 'required|numeric|min:0',
            'reward_points' => 'nullable|integer|min:0',
            'image'         => 'nullable|image|max:2048',
            'remove_image'  => 'nullable|boolean',
        ];

        if ($isFnB) {
            $rules['track_stock'] = 'nullable|boolean';
            $rules['cost_price_manual'] = 'nullable|numeric|min:0';
            $rules['commission_type'] = 'nullable|in:global,percentage,nominal';
            $rules['commission_rate'] = 'nullable|numeric|min:0';
        }

        $request->validate($rules);

        try {
            $variant = ProductVariant::with('product')->findOrFail($request->variant_id);

            $variantData = [
                'variant_name' => $request->variant_name ?? '',
                'harga_jual'   => $request->harga_jual,
                'reward_points' => $request->reward_points ?? 0,
            ];

            if ($request->hasFile('image')) {
                if ($variant->image) {
                    \Storage::disk('public')->delete($variant->image);
                }
                $variantData['image'] = $request->file('image')->store('products/variants', 'public');
            } elseif ($request->boolean('remove_image')) {
                if ($variant->image) {
                    \Storage::disk('public')->delete($variant->image);
                }
                $variantData['image'] = null;
            }

            if ($isFnB) {
                $variantData['track_stock'] = $request->boolean('track_stock');
                $variantData['cost_price_manual'] = $request->cost_price_manual ?? 0;
                $variantData['commission_type'] = $request->commission_type ?? 'global';
                $variantData['commission_rate'] = $request->commission_rate ?? 0;
            }

            $variant->update($variantData);
            $variant->refresh();

            return response()->json([
                'success'   => true,
                'message'   => 'Varian berhasil diperbarui.',
                'image_url' => $variant->image_url,
                'has_custom_image' => $variant->has_custom_image,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    public function barcodeImage($barcode)
    {
        $dns = new DNS1D();
        $barcode = $dns->getBarcodePNG($barcode, 'C128', 2, 60);

        return response(base64_decode($barcode))
            ->header('Content-Type', 'image/png');
    }
    public function barcodeDownload($barcode)
    {
        $dns = new DNS1D();
        $barcode = $dns->getBarcodePNG($barcode, 'C128', 2, 60);

        return response(base64_decode($barcode))
            ->header('Content-Type', 'image/png')
            ->header('Content-Disposition', 'attachment; filename="barcode-' . $barcode . '.png"');
    }
    public function downloadLabel40x30($variantId, $isShowPrice = true)
    {
        $variant = ProductVariant::with(['product', 'barcodeActive'])->findOrFail($variantId);

        $sku   = $variant->sku;
        $nama  = $variant->product->nama_produk;
        $harga = 'Rp ' . number_format($variant->harga_jual, 0, ',', '.');

        // === CANVAS (40x30mm @203dpi) ===
        $width  = 320;
        $height = 240;

        $canvas = imagecreatetruecolor($width, $height);
        $white  = imagecolorallocate($canvas, 255, 255, 255);
        $black  = imagecolorallocate($canvas, 0, 0, 0);

        imagefill($canvas, 0, 0, $white);

        // === BARCODE AUTO SCALE ===
        $dns = new DNS1D();

        $maxWidth = $width - 40; // margin kiri kanan (20px)
        $scale = 6; // mulai dari besar

        do {
            $barcodeBase64 = $dns->getBarcodePNG($variant->barcodeActive->barcode, 'C128', $scale, 80);
            $barcodeImage  = imagecreatefromstring(base64_decode($barcodeBase64));

            $bw = imagesx($barcodeImage);

            if ($bw > $maxWidth) {
                imagedestroy($barcodeImage);
                $scale--;
            } else {
                break;
            }
        } while ($scale > 1);

        // ukuran final barcode
        $bw = imagesx($barcodeImage);
        $bh = imagesy($barcodeImage);

        // posisi center
        $posX = ($width - $bw) / 2;
        $posY = 10;

        // === DRAW BARCODE (TANPA RESIZE) ===
        if (strlen($variant->barcodeActive->barcode) > 8) {

            imagecopyresampled(
                $canvas,
                $barcodeImage,
                10,
                10, // X, Y 
                0,
                0,
                300,
                105, // Width, Height 
                imagesx($barcodeImage),
                imagesy($barcodeImage)
            );
            $posY = 40;
        } else {
            imagecopy(
                $canvas,
                $barcodeImage,
                $posX,
                $posY,
                0,
                0,
                $bw,
                $bh
            );
        }

        // === SKU (CENTER) ===
        $skuFont = 12;
        $skuTextWidth = imagefontwidth($skuFont) * strlen($sku);
        $skuX = ($width - $skuTextWidth) / 2;

        imagestring($canvas, $skuFont, $skuX, $posY + $bh + 5, $sku, $black);

        // === NAMA PRODUK ===
        $namaFont = 10;
        $nama = mb_strimwidth($nama, 0, 32, '…');
        $namaTextWidth = imagefontwidth($namaFont) * strlen($nama);
        $namaX = ($width - $namaTextWidth) / 2;

        imagestring($canvas, $namaFont, $namaX, $posY + $bh + 25, $nama, $black);

        // === HARGA ===
        if ($isShowPrice) {
            $hargaFont = 10;
            $hargaTextWidth = imagefontwidth($hargaFont) * strlen($harga);
            $hargaX = ($width - $hargaTextWidth) / 2;

            // bold effect
            imagestring($canvas, $hargaFont, $hargaX, $posY + $bh + 50, $harga, $black);
            imagestring($canvas, $hargaFont, $hargaX + 1, $posY + $bh + 50, $harga, $black);
        }

        // === OUTPUT PNG ===
        ob_start();
        imagepng($canvas);
        $imageData = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($barcodeImage);

        return response($imageData)
            ->header('Content-Type', 'image/png')
            ->header(
                'Content-Disposition',
                'attachment; filename="label-40x30-' . $sku . '.png"'
            );
    }
    public function generateBarcode(ProductVariant $variant)
    {
        return DB::transaction(function () use ($variant) {
            do {
                $newBarcode = strtoupper(Str::random(8));
                $exists = ProductVariantBarcode::where('barcode', $newBarcode)->exists();
            } while ($exists);
            // Nonaktifkan semua barcode lama
            ProductVariantBarcode::where('product_variant_id', $variant->id)
                ->update(['is_active' => 'N']);

            // Simpan barcode baru
            ProductVariantBarcode::create([
                'product_variant_id' => $variant->id,
                'barcode' => $newBarcode,
                'is_active' => 'Y'
            ]);
            // (Optional) kalau masih simpan di tabel variant juga
            $variant->update(['barcode' => $newBarcode]);

            return response()->json([
                'success' => true,
                'barcode' => $newBarcode,
                'sku' => $variant->sku,
                'message' => 'Barcode baru berhasil digenerate.',
                'icon' => 'success'
            ], 200);
        });
    }
    public function searchProduct(Request $request)
    {
        $q = $request->get('q');
        $keywords = explode(' ', $q);

        $variants = ProductVariant::with(['product', 'barcodeActive'])
            ->where('is_active', 'Y')
            ->whereHas('product', fn($p) => $p->where('store_id', session('store_id')))
            ->where(function ($query) use ($keywords) {
                foreach ($keywords as $word) {
                    $query->where(function ($sub) use ($word) {

                        $sub->where('sku', 'like', "%$word%")
                            ->orWhere('variant_name', 'like', "%$word%")
                            ->orWhereHas('product', function ($q2) use ($word) {
                                $q2->where('nama_produk', 'like', "%$word%");
                            })
                            ->orWhereHas('barcodes', function ($q3) use ($word) {
                                $q3->where('barcode', 'like', "%$word%");
                            })
                            ->orWhereHas('variantAttributes.value', function ($q4) use ($word) {
                                $q4->where('nama', 'like', "%$word%");
                            })
                            ->orWhereHas('variantAttributes.attribute', function ($q5) use ($word) {
                                $q5->where('nama', 'like', "%$word%");
                            });
                    });
                }
            })
            ->limit(10)
            ->get();

        return response()->json($variants->map(function ($v) {
            return [
                'id' => $v->id,
                'nama_produk' => $v->product->nama_produk,
                'sku' => $v->sku,
                'barcode' => optional($v->barcodeActive)->barcode,
                'label' => $v->variant_label,
                'url' => route('produk.variants.detail', ['product' => $v->product_id, 'variant' => $v->id]),
            ];
        }));
    }

    public function addBarcodeToVariant(Request $request, ProductVariant $variant)
    {
        $request->validate([
            'barcode' => 'required|string|max:100|unique:product_variant_barcodes,barcode',
        ], [
            'barcode.unique' => 'Barcode sudah digunakan pada variant lain.',
            'barcode.required' => 'Field barcode tidak boleh kosong.',
            'barcode.string' => 'Field barcode harus berupa string.',
            'barcode.max' => 'Panjang karakter barcode maksimal 100.',
        ]);

        try {
            // Nonaktifkan semua barcode lama
            ProductVariantBarcode::where('product_variant_id', $variant->id)
                ->update(['is_active' => 'N']);
            ProductVariantBarcode::create([
                'product_variant_id' => $variant->id,
                'barcode' => strtoupper($request->barcode),
                'is_active' => 'Y'
            ]);

            return redirect()->back()
                ->with('success', 'Barcode baru berhasil ditambahkan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    public function toggleBarcodeStatus(Request $request, ProductVariantBarcode $barcode)
    {
        try {
            // non aktifkan semua barcode variant
            ProductVariantBarcode::where('product_variant_id', $barcode->product_variant_id)
                ->update(['is_active' => 'N']);
            $newStatus = $barcode->is_active === 'Y' ? 'N' : 'Y';
            $barcode->update(['is_active' => $newStatus]);

            return response()->json([
                'success' => true,
                'message' => 'Status barcode berhasil diubah.',
                'new_status' => $newStatus,
                'new_label' => $newStatus === 'Y' ? 'Nonaktifkan' : 'Aktifkan'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    public function deleteBarcode(ProductVariantBarcode $barcode)
    {
        try {
            $barcode->delete();

            return response()->json([
                'success' => true,
                'message' => 'Barcode berhasil dihapus.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    private function generateAdjustmentCode($prefix)
    {
        $datePart = date('Ymd');
        $storeId = session('store_id');
        $count = StockAdjustment::withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->whereDate('created_at', now()->toDateString())
            ->count() + 1;

        do {
            $code = sprintf("%s-%s-%04d", $prefix, $datePart, $count);
            $exists = StockAdjustment::withoutGlobalScopes()
                ->where('store_id', $storeId)
                ->where('code', $code)
                ->exists();
            if ($exists) {
                $count++;
            }
        } while ($exists);

        return $code;
    }

    private function generateAdjustmentJournal(StockAdjustment $adjustment, array $result)
    {
        if (($result['increase'] ?? 0) <= 0 && ($result['decrease'] ?? 0) <= 0) {
            return;
        }

        if ($adjustment->nojurnal) {
            return;
        }

        $inventoryAccount = $adjustment->posisi === 'store' ? '11.04.13' : '11.04.14';
        $diffAccount = '11.04.15';

        $entries = [];

        if (($result['increase'] ?? 0) > 0) {
            $entries[] = [
                'kode_akun' => $inventoryAccount,
                'amount'    => $result['increase'],
                'type'      => 'debet',
            ];
            $entries[] = [
                'kode_akun' => $diffAccount,
                'amount'    => $result['increase'],
                'type'      => 'kredit',
            ];
        }

        if (($result['decrease'] ?? 0) > 0) {
            $entries[] = [
                'kode_akun' => $diffAccount,
                'amount'    => $result['decrease'],
                'type'      => 'debet',
            ];
            $entries[] = [
                'kode_akun' => $inventoryAccount,
                'amount'    => $result['decrease'],
                'type'      => 'kredit',
            ];
        }

        if (count($entries) < 2) {
            return;
        }

        try {
            $journalService = new JournalEntryService();
            $voucher = $journalService->create(
                [
                    'tanggal'     => $adjustment->effective_date,
                    'uraian'      => 'Penyesuaian Stok ' . $adjustment->code,
                    'jns_trx'     => 12,
                    'ref_tagihan' => $adjustment->id,
                    'divisi'      => 8,
                ],
                $entries
            );

            $adjustment->update(['nojurnal' => $voucher->id]);
        } catch (\Throwable $e) {
            Log::error('Gagal generate jurnal penyesuaian stok', [
                'stock_adjustment_id' => $adjustment->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
