<?php

namespace App\Http\Controllers;

use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\Member;
use App\Models\MemberPointHistory;
use App\Models\MemberRedemption;
use App\Models\NseCalonSiswa;
use App\Models\PointSetting;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Models\ProductVariantBarcode;
use App\Models\QrisTransaction;
use App\Models\Rekening;
use App\Models\Sale;
use App\Models\SaleConcoctionItem;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\SeragamDistribusi;
use App\Models\ServiceOrder;
use App\Models\StaffCommission;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\CashRegisterService;
use App\Services\FirestoreService;
use App\Services\GeminiService;
use App\Services\IngredientInventoryService;
use App\Services\JournalEntryService;
use App\Services\JournalFromCashTransactionService;
use App\Services\LoyaltyPointService;
use App\Services\Printer\EscPosReceiptService;
use App\Services\TenantNotificationService;
use App\Support\Tenant;
use Carbon\Carbon;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Yajra\DataTables\Facades\DataTables;

class PosController extends Controller
{
    /**
     * GET /api/pos/rekening?store_id=N
     * Returns bank accounts for a given store (used for transfer payment in mobile).
     */
    public function apiCustomers(Request $request)
    {
        $storeId = $request->integer('store_id');
        $search = $request->string('search');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $customers = Customer::where('store_id', $storeId)
            ->when($search, fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', '%'.$search.'%')
                    ->orWhere('phone', 'LIKE', '%'.$search.'%');
            }))
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'phone']);

        return response()->json(['data' => $customers]);
    }

    /**
     * GET /api/pos/staff?store_id=N
     * Returns staff/technicians for a given store.
     */
    public function apiStaff(Request $request)
    {
        $storeId = session('store_id') ?: $request->integer('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $users = User::whereHas('stores', function ($q) use ($storeId) {
            $q->where('stores.id', $storeId);
        })
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }

    /**
     * GET /api/pos/service-orders?store_id=N&search=query
     * Returns ready-to-pay or in-progress service orders.
     */
    public function apiServiceOrders(Request $request)
    {
        $storeId = session('store_id') ?: $request->integer('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $search = trim($request->input('search', ''));
        $orders = ServiceOrder::with(['items', 'customer', 'assignedStaff'])
            ->where('store_id', $storeId)
            ->whereIn('status', ['completed', 'in_progress', 'received', 'diagnosing'])
            ->where('payment_status', '!=', 'paid')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('order_number', 'like', "%{$search}%")
                        ->orWhere('target_name', 'like', "%{$search}%")
                        ->orWhere('target_identifier', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $data = $orders->map(function ($order) {
            return [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_id' => $order->customer_id,
                'customer_name' => $order->customer_name ?: ($order->customer?->name ?? 'Pelanggan'),
                'customer_phone' => $order->customer_phone ?: ($order->customer?->phone ?? ''),
                'target_name' => $order->target_name ?? '',
                'target_identifier' => $order->target_identifier ?? '',
                'complaint_notes' => $order->complaint_notes ?? '',
                'diagnosis_notes' => $order->diagnosis_notes ?? '',
                'assigned_staff_id' => $order->assigned_staff_id,
                'assigned_staff_name' => $order->assignedStaff?->name ?? '-',
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'down_payment' => (float) $order->down_payment,
                'total_cost' => (float) $order->total_cost,
                'remaining_payment' => (float) $order->remaining_payment,
                'items' => $order->items->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'item_type' => $item->item_type,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'name' => $item->name,
                        'price' => (float) $item->price,
                        'qty' => (int) $item->qty,
                        'discount_amount' => (float) $item->discount_amount,
                        'subtotal' => (float) $item->subtotal,
                        'staff_user_id' => $item->staff_user_id,
                        'commission_type' => $item->commission_type,
                        'commission_rate' => (float) $item->commission_rate,
                        'commission_amount' => (float) $item->commission_amount,
                        'notes' => $item->notes ?? '',
                    ];
                }),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * GET /api/pos/expense-categories?store_id=N
     * Returns active expense categories for a given store.
     */
    public function apiExpenseCategories(Request $request)
    {
        $storeId = session('store_id') ?: $request->integer('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $categories = ExpenseCategory::where('is_active', true)
            ->where('store_id', $storeId)
            ->orderBy('name')
            ->get(['id', 'name', 'description']);

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    /**
     * GET /api/pos/members?store_id=N&search=query
     * Returns matching active loyalty members with their point balances.
     */
    public function apiMembers(Request $request)
    {
        $storeId = session('store_id') ?: $request->integer('store_id');
        $search = $request->string('search');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $store = Store::find($storeId);
        if (! $store) {
            return response()->json(['message' => 'Toko tidak ditemukan'], 404);
        }

        $businessId = $store->business_id ?: 1;

        $members = Member::where('business_id', $businessId)
            ->where('is_active', true)
            ->when($search, fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', '%'.$search.'%')
                    ->orWhere('phone', 'LIKE', '%'.$search.'%');
            }))
            ->orderBy('name')
            ->limit(10)
            ->get();

        $data = $members->map(function ($member) {
            $isBirthday = false;
            if ($member->birth_date) {
                $isBirthday = (now()->format('m-d') === $member->birth_date->format('m-d'));
            }

            return [
                'id' => $member->id,
                'name' => $member->name,
                'phone' => $member->phone,
                'email' => $member->email,
                'total_points' => $member->total_points,
                'is_birthday' => $isBirthday,
                'birth_date' => $member->birth_date ? $member->birth_date->format('Y-m-d') : null,
            ];
        });
        $settings = app(LoyaltyPointService::class)->getSettings($storeId);
        $settingsData = null;
        if ($settings && $settings->is_active) {
            $settingsData = [
                'point_value' => (int) $settings->point_value,
                'min_points_to_redeem' => (int) $settings->min_points_to_redeem,
                'max_redeem_percentage' => (int) $settings->max_redeem_percentage,
                'max_redeem_amount' => (float) $settings->max_redeem_amount,
                'redemption_method' => $settings->redemption_method ?? 'point_value',
            ];
        }

        return response()->json([
            'data' => $data,
            'point_settings' => $settingsData,
        ]);
    }

    /**
     * POST /api/pos/members
     * Create a new member for POS mobile.
     */
    public function apiStoreMember(Request $request)
    {
        $storeId = session('store_id') ?: $request->integer('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $store = Store::find($storeId);
        if (! $store) {
            return response()->json(['message' => 'Toko tidak ditemukan'], 404);
        }

        $businessId = $store->business_id ?: 1;

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:100',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:100',
            'birth_date' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // Check unique phone number per business
        $exist = Member::where('business_id', $businessId)
            ->where('phone', $request->phone)
            ->exists();

        if ($exist) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor handphone member sudah terdaftar.',
            ], 422);
        }

        $member = Member::create([
            'business_id' => $businessId,
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'birth_date' => $request->birth_date,
            'total_points' => 0,
        ]);

        // Award Welcome Points if configured and settings are active
        $settings = PointSetting::where('business_id', $businessId)->whereNull('store_id')->first();
        if ($settings && $settings->welcome_points > 0 && $settings->is_active) {
            $member->increment('total_points', $settings->welcome_points);

            MemberPointHistory::create([
                'member_id' => $member->id,
                'store_id' => $storeId,
                'sale_id' => null,
                'mutation_type' => 'adjust',
                'points' => $settings->welcome_points,
                'balance_after' => $member->total_points,
                'notes' => 'Bonus pendaftaran member baru (Welcome Points)',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Member berhasil ditambahkan.',
            'data' => [
                'id' => $member->id,
                'name' => $member->name,
                'phone' => $member->phone,
                'email' => $member->email,
                'total_points' => $member->total_points,
                'birth_date' => $member->birth_date ? $member->birth_date->format('Y-m-d') : null,
            ],
        ]);
    }

    public function apiRekening(Request $request)
    {
        $storeId = $request->integer('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $rekening = Rekening::where('store_id', $storeId)
            ->orderBy('bank_rek')
            ->get(['id', 'no_rek', 'nama_rek', 'bank_rek']);

        $store = Store::find($storeId);

        return response()->json([
            'data' => $rekening,
            'qris_image_url' => $store?->qris_image_url,
        ]);
    }

    public function index()
    {
        $akunkas = Rekening::where('store_id', session('store_id'))->get();
        $akunkasir = 0;
        $customers = Customer::orderBy('name')->get();
        $store = Store::findOrFail(session('store_id'));

        $cashRegisterService = app(CashRegisterService::class);
        $activeRegister = $cashRegisterService->getActiveRegister($store->id, auth()->id());
        $registerSummary = $activeRegister ? $cashRegisterService->calculateSummary($activeRegister) : null;
        $registerFreshness = $activeRegister ? $cashRegisterService->evaluateShiftFreshness($activeRegister) : null;

        $expenseCategories = ExpenseCategory::where('is_active', true)
            ->where('store_id', session('store_id'))
            ->orderBy('name')
            ->get();

        $hasMidtrans = $store->paymentGateways()
            ->where('gateway', 'midtrans')
            ->where('is_active', true)
            ->whereNotNull('server_key')
            ->exists();

        return view('pos.index', compact('akunkas', 'akunkasir', 'customers', 'store', 'activeRegister', 'registerSummary', 'registerFreshness', 'expenseCategories', 'hasMidtrans'));
    }

    public function sales()
    {
        $dbMethods = CashTransaction::where('transaction_type', 'sale')
            ->whereNotNull('payment_method')
            ->where('payment_method', '!=', '')
            ->distinct()
            ->pluck('payment_method')
            ->toArray();

        $defaultMethods = ['cash', 'transfer', 'qris'];
        $paymentMethods = array_values(array_unique(array_merge($defaultMethods, $dbMethods)));

        return view('pos.sales', compact('paymentMethods'));
    }

    public function datatable(Request $request)
    {
        $query = Sale::with('cashier', 'refunds', 'payments')
            ->whereNull('ref_sale_id')
            ->orderByDesc('sale_date');

        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('sale_date', [
                $request->from_date.' 00:00:00',
                $request->to_date.' 23:59:59',
            ]);
        } elseif ($request->filled('from_date')) {
            $query->where('sale_date', '>=', $request->from_date.' 00:00:00');
        } elseif ($request->filled('to_date')) {
            $query->where('sale_date', '<=', $request->to_date.' 23:59:59');
        }

        if ($request->filled('payment_method')) {
            $query->whereHas('payments', function ($q) use ($request) {
                $q->where('payment_method', $request->payment_method);
            });
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('status')) {
            if ($request->status === 'refund') {
                $query->has('refunds');
            } elseif ($request->status === 'paid') {
                $query->where('status', 'paid')->doesntHave('refunds');
            } else {
                $query->where('status', $request->status);
            }
        }

        return DataTables::of($query)
            ->addIndexColumn()

            ->editColumn(
                'sale_date',
                fn ($s) => $s->sale_date->format('d-m-Y H:i')
            )

            ->addColumn(
                'kasir',
                fn ($s) => $s->cashier?->name ?? '-'
            )

            ->editColumn(
                'grand_total',
                fn ($s) => number_format($s->grand_total, 0, ',', '.')
            )

            ->addColumn('payment_method', function ($s) {
                $methods = $s->payments->pluck('payment_method')->unique()->map(function ($m) {
                    return strtoupper($m);
                })->implode(', ');

                return $methods ?: '-';
            })

            ->addColumn('payment_status', function ($s) {
                $ps = $s->payment_status ?? '-';

                return match ($ps) {
                    'lunas' => '<span class="badge bg-success">Lunas</span>',
                    'hutang' => '<span class="badge bg-danger">Hutang</span>',
                    'unpaid' => '<span class="badge bg-warning text-dark">Belum Bayar</span>',
                    default => '<span class="badge bg-secondary">'.ucfirst($ps).'</span>',
                };
            })

            ->editColumn('status', function ($s) {
                if ($s->refunds->count() > 0) {
                    return '<span class="badge bg-info text-dark">REFUND</span>';
                }

                return match ($s->status) {
                    'void' => '<span class="badge bg-danger">VOID</span>',
                    'hold' => '<span class="badge bg-warning text-dark">HOLD</span>',
                    'paid' => '<span class="badge bg-success">PAID</span>',
                    default => '<span class="badge bg-secondary">'.strtoupper($s->status ?? '-').'</span>',
                };
            })

            ->addColumn('action', function ($s) {
                return '
                    <button class="btn btn-sm btn-primary"
                        onclick="Sales.showDetail('.$s->id.')">
                        Detail
                    </button>
                ';
            })

            ->rawColumns(['payment_status', 'status', 'action'])
            ->make(true);
    }

    public function show(Sale $sale)
    {
        $sale->load([
            'items.variant.product',
            'items.variant.variantAttributes.value',
            'items.batches',
            'refunds',
            'cashier',
            'payments',
        ]);

        // Determine if current store is FnB to hide exchange feature
        $storeId = session('store_id');
        $store = $storeId ? Store::find($storeId) : null;
        $isFnB = $store && $store->business_type === 'fnb';

        $variants = $isFnB
            ? collect()
            : ProductVariant::with('product')
                ->whereHas('product')
                ->where('is_active', 'Y')
                ->get();
        $akunkas = Rekening::where('store_id', $storeId)->get();
        $akunkasir = 0;

        return view('pos.show', compact('sale', 'variants', 'akunkas', 'akunkasir', 'isFnB'));
    }

    public function payDebt(Request $request, Sale $sale)
    {
        $storeId = session('store_id');

        if ($sale->store_id != $storeId) {
            return redirect()->back()->with('error', 'Akses ditolak');
        }

        if ($sale->payment_status !== 'hutang') {
            return redirect()->back()->with('error', 'Transaksi ini bukan hutang');
        }

        if ($sale->status === 'void') {
            return redirect()->back()->with('error', 'Transaksi sudah di-void');
        }

        $request->validate([
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'required|in:cash,transfer',
            'akun_bank' => 'required_if:payment_method,transfer',
            'bukti_bayar' => 'nullable|image|max:2048',
        ]);

        $amount = (float) $request->amount;
        $paymentMethod = $request->payment_method;
        $akunBank = $request->akun_bank;
        $alreadyPaid = (float) $sale->paid_amount;
        $remaining = $sale->grand_total - $alreadyPaid;

        if ($amount > $remaining + 0.01) {
            return redirect()->back()->with('error', 'Jumlah melebihi sisa hutang (Rp '.number_format($remaining, 0, ',', '.').')');
        }

        $effectiveAmount = min($amount, $remaining);

        // Handle bukti_bayar upload
        $buktiBayarPath = null;
        if ($request->hasFile('bukti_bayar') && $request->file('bukti_bayar')->isValid()) {
            $buktiBayarPath = $request->file('bukti_bayar')->store('bukti_bayar', 'public');
        }

        try {
            DB::transaction(function () use ($sale, $effectiveAmount, $paymentMethod, $akunBank, $storeId, $alreadyPaid, $buktiBayarPath) {
                CashTransaction::create([
                    'store_id' => $storeId,
                    'ref_type' => 'SaleDebt',
                    'ref_id' => $sale->id,
                    'transaction_type' => 'sale',
                    'payment_method' => $paymentMethod,
                    'account_code' => $paymentMethod === 'transfer' ? ($akunBank ?? 0) : 0,
                    'amount' => $effectiveAmount,
                    'direction' => 'in',
                    'transaction_date' => now(),
                    'user_id' => auth()->id(),
                    'notes' => 'Bayar Hutang #'.$sale->invoice_number,
                    'bukti_bayar' => $buktiBayarPath,
                ]);

                $newPaidTotal = $alreadyPaid + $effectiveAmount;
                $isLunas = ($sale->grand_total - $newPaidTotal) <= 0.01;

                $sale->update([
                    'paid_amount' => $isLunas ? (float) $sale->grand_total : $newPaidTotal,
                    'payment_status' => $isLunas ? 'lunas' : 'hutang',
                ]);
            });

            return redirect()->back()->with('success', 'Pembayaran cicilan berhasil diterima.');
        } catch (\Exception $e) {
            if ($buktiBayarPath) {
                Storage::disk('public')->delete($buktiBayarPath);
            }

            return redirect()->back()->with('error', 'Gagal memproses pembayaran: '.$e->getMessage());
        }
    }

    /**
     * Resolve harga modal & daftar batch aktif (urut FIFO/FEFO store) untuk POS.
     */
    private function resolveVariantCostData($variant, bool $hasFEFO): array
    {
        $productType = $variant->product?->product_type ?? 'SINGLE';
        if ($productType === 'SERVICE' || ! $variant->track_stock) {
            return [
                'cost_price' => $variant->cost_price_manual !== null ? (float) $variant->cost_price_manual : null,
                'cost_batches' => [],
            ];
        }

        if ($variant->relationLoaded('batches')) {
            $today = now()->toDateString();
            $batches = $variant->batches
                ->filter(function ($b) use ($hasFEFO, $today) {
                    if ($b->posisi !== 'store' || (int) $b->qty_sisa <= 0) {
                        return false;
                    }
                    if ($hasFEFO && $b->expired_date !== null) {
                        return $b->expired_date->toDateString() >= $today;
                    }

                    return true;
                })
                ->sort(function ($a, $b) use ($hasFEFO) {
                    if ($hasFEFO) {
                        $aHasExp = $a->expired_date !== null ? 0 : 1;
                        $bHasExp = $b->expired_date !== null ? 0 : 1;
                        if ($aHasExp !== $bHasExp) {
                            return $aHasExp <=> $bHasExp;
                        }
                        if ($a->expired_date && $b->expired_date) {
                            $cmpExp = $a->expired_date->timestamp <=> $b->expired_date->timestamp;
                            if ($cmpExp !== 0) {
                                return $cmpExp;
                            }
                        }
                    }

                    $aDate = $a->tanggal_masuk ? $a->tanggal_masuk->timestamp : 0;
                    $bDate = $b->tanggal_masuk ? $b->tanggal_masuk->timestamp : 0;
                    if ($aDate !== $bDate) {
                        return $aDate <=> $bDate;
                    }

                    return $a->id <=> $b->id;
                })
                ->values();
        } else {
            $query = StockBatch::where('product_variant_id', $variant->id)
                ->where('posisi', 'store')
                ->where('qty_sisa', '>', 0);

            if ($hasFEFO) {
                $today = now()->toDateString();
                $query->where(function ($q) use ($today) {
                    $q->whereNull('expired_date')->orWhere('expired_date', '>=', $today);
                })
                    ->orderByRaw('CASE WHEN expired_date IS NOT NULL THEN 0 ELSE 1 END')
                    ->orderBy('expired_date', 'asc');
            }

            $batches = $query->orderBy('tanggal_masuk', 'asc')
                ->orderBy('id', 'asc')
                ->get(['batch_number', 'tanggal_masuk', 'expired_date', 'qty_sisa', 'harga_beli']);
        }

        $costBatches = $batches->map(function ($b) {
            return [
                'batch_number' => $b->batch_number,
                'tanggal_masuk' => $b->tanggal_masuk ? $b->tanggal_masuk->toDateString() : null,
                'expired_date' => $b->expired_date ? $b->expired_date->toDateString() : null,
                'qty' => (int) $b->qty_sisa,
                'cost' => (float) $b->harga_beli,
            ];
        })->values()->toArray();

        $costPrice = ! empty($costBatches)
            ? $costBatches[0]['cost']
            : ($variant->cost_price_manual !== null ? (float) $variant->cost_price_manual : null);

        return [
            'cost_price' => $costPrice,
            'cost_batches' => $costBatches,
        ];
    }

    /**
     * Endpoint pencarian produk (SKU / barcode / nama)
     * Service nanti diinject
     */
    public function findProduct(Request $request)
    {
        $storeId = session('store_id') ?: $request->input('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        // Set tenant context so StoreScope automatically filters variants & products
        Tenant::set($storeId);

        $q = trim($request->query('q'));

        $store = Store::find($storeId);
        $hasMultiUnit = $store && (bool) $store->addon_multi_unit;
        $hasFEFO = $store && ($store->addon_fefo || $store->business_type === 'pharmacy');

        $storeBatchesRelation = [
            'batches' => function ($b) {
                $b->where('posisi', 'store')
                    ->where('qty_sisa', '>', 0)
                    ->select(['id', 'product_variant_id', 'posisi', 'batch_number', 'tanggal_masuk', 'expired_date', 'qty_sisa', 'harga_beli']);
            },
        ];

        // helper biar tidak nulis berulang
        $format = function ($v) use ($hasMultiUnit, $hasFEFO) {
            $productType = $v->product?->product_type ?? 'SINGLE';
            $isService = $productType === 'SERVICE';
            $units = [];
            if ($hasMultiUnit && $v->product && $v->product->relationLoaded('units')) {
                $units = $v->product->units->where('is_active', true)->map(function ($u) {
                    return [
                        'id' => $u->id,
                        'name' => $u->name,
                        'multiplier' => (int) $u->multiplier,
                        'price' => (float) $u->price,
                        'barcode' => $u->barcode,
                    ];
                })->values()->toArray();
            }

            $nearestExp = null;
            $nearestBatch = null;
            if ($hasFEFO && $v->track_stock && ! $isService) {
                if ($v->relationLoaded('batches')) {
                    $earliestBatch = $v->batches
                        ->filter(fn ($b) => $b->posisi === 'store' && (int) $b->qty_sisa > 0 && $b->expired_date !== null)
                        ->sortBy(fn ($b) => $b->expired_date->timestamp)
                        ->first();
                } else {
                    $earliestBatch = StockBatch::where('product_variant_id', $v->id)
                        ->where('posisi', 'store')
                        ->where('qty_sisa', '>', 0)
                        ->whereNotNull('expired_date')
                        ->orderBy('expired_date', 'asc')
                        ->first(['batch_number', 'expired_date']);
                }
                if ($earliestBatch) {
                    $nearestExp = $earliestBatch->expired_date ? $earliestBatch->expired_date->toDateString() : null;
                    $nearestBatch = $earliestBatch->batch_number;
                }
            }

            $costData = $this->resolveVariantCostData($v, $hasFEFO);

            if ($v->is_available === false) {
                $effectiveStock = 0;
                $isSoldOut = true;
            } elseif ($isService) {
                $effectiveStock = 999999;
                $isSoldOut = false;
            } elseif (! $v->track_stock) {
                if ($v->daily_quota !== null) {
                    if ($v->quota_date && $v->quota_date->isBefore(now()->startOfDay())) {
                        $effectiveStock = 999999;
                        $isSoldOut = false;
                    } else {
                        $effectiveStock = max(0, (int) $v->daily_quota);
                        $isSoldOut = $v->daily_quota <= 0;
                    }
                } else {
                    $effectiveStock = 999999;
                    $isSoldOut = false;
                }
            } else {
                $effectiveStock = $v->relationLoaded('batches')
                    ? (int) $v->batches->where('posisi', 'store')->sum('qty_sisa')
                    : (int) $v->stok_store;
                $isSoldOut = $effectiveStock <= 0;
            }

            return [
                'id' => $v->id,
                'product_id' => $v->product_id,
                'sku' => $v->sku,
                'name' => $v->product?->nama_produk ?? $v->variant_name,
                'variant' => $v->variant_label,
                'base_unit' => $v->product?->base_unit ?? 'Pcs',
                'units' => $units,
                'nearest_expired_date' => $nearestExp,
                'nearest_batch_number' => $nearestBatch,
                'product_type' => $productType,
                'default_commission_type' => $v->product?->default_commission_type ?? 'none',
                'default_commission_rate' => (float) ($v->product?->default_commission_rate ?? 0),
                'price' => (float) $v->harga_jual,
                'cost_price' => $costData['cost_price'],
                'cost_batches' => $costData['cost_batches'],
                'stok' => $effectiveStock,
                'track_stock' => $isService ? false : (bool) $v->track_stock,
                'is_available' => (bool) ($v->is_available ?? true),
                'daily_quota' => $v->daily_quota !== null ? (int) $v->daily_quota : null,
                'quota_date' => $v->quota_date ? $v->quota_date->toDateString() : null,
                'is_sold_out' => $isSoldOut,
                'image_url' => $v->image_url,
                'category_id' => $v->product?->category_id,
                'category_name' => $v->product?->category?->name ?? 'Tanpa Kategori',
                'category_sort_order' => (int) ($v->product?->category?->sort_order ?? 999),
                'tenant_id' => $v->product?->tenant_id,
                'tenant_name' => $v->product?->tenant?->nama_tenant ?? 'Umum',
            ];
        };

        if ($q !== '') {
            // 1. Cek SKU / barcode aktif pada variant
            $variant = ProductVariant::with(array_merge(
                ['product.tenant', 'product.category', 'product.units', 'variantAttributes.value', 'barcodeActive'],
                $storeBatchesRelation
            ))
                ->whereHas('product')
                ->where(function ($q2) use ($q) {
                    $q2->where('sku', $q)
                        ->orWhereHas('barcodes', function ($q3) use ($q) {
                            $q3->where('barcode', $q);
                        });
                })
                ->where('is_active', 'Y')
                ->first();

            if ($variant) {
                return response()->json([
                    'type' => 'single',
                    'data' => $format($variant),
                ]);
            }

            // 1.1 Cek barcode pada satuan kemasan bertingkat (product_units.barcode)
            if ($hasMultiUnit) {
                $unitMatch = ProductUnit::with([
                    'product.tenant',
                    'product.category',
                    'product.units',
                    'product.variants.variantAttributes.value',
                    'product.variants.batches' => $storeBatchesRelation['batches'],
                    'variant.batches' => $storeBatchesRelation['batches'],
                ])
                    ->whereHas('product')
                    ->where('barcode', $q)
                    ->where('is_active', true)
                    ->first();

                if ($unitMatch && $unitMatch->product) {
                    $targetVariant = $unitMatch->variant ?: $unitMatch->product->variants->first();
                    if ($targetVariant) {
                        $formatted = $format($targetVariant);
                        $formatted['scanned_unit'] = [
                            'id' => $unitMatch->id,
                            'name' => $unitMatch->name,
                            'multiplier' => (int) $unitMatch->multiplier,
                            'price' => (float) $unitMatch->price,
                            'barcode' => $unitMatch->barcode,
                        ];

                        return response()->json([
                            'type' => 'single',
                            'data' => $formatted,
                        ]);
                    }
                }
            }
        }

        // 2. Search nama produk (atau muat seluruh katalog jika q kosong)
        $variantsQuery = ProductVariant::with(array_merge(
            ['product.tenant', 'product.category', 'product.units', 'variantAttributes.value'],
            $storeBatchesRelation
        ))
            ->whereHas('product')
            ->where('is_active', 'Y');

        if ($q !== '') {
            $variantsQuery->where(function ($q2) use ($q) {
                $q2->where('variant_name', 'like', "%{$q}%")
                    ->orWhereHas('product', function ($q3) use ($q) {
                        $q3->where('nama_produk', 'like', "%{$q}%");
                    });
            });
        }

        $variants = $variantsQuery->get();

        if ($variants->count() === 1) {
            return response()->json([
                'type' => 'single',
                'data' => $format($variants->first()),
            ]);
        }

        if ($variants->count() > 1) {
            return response()->json([
                'type' => 'multiple',
                'data' => $variants->map($format),
            ]);
        }

        return response()->json(['message' => 'Produk tidak ditemukan'], 404);
    }

    /**
     * POST /api/pos/voice-search
     * Voice command product search powered by Gemini AI
     */
    public function apiVoiceSearch(Request $request)
    {
        $storeId = session('store_id') ?: $request->input('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $text = trim($request->input('text'));
        if (empty($text)) {
            return response()->json(['message' => 'Teks pencarian suara diperlukan'], 422);
        }

        // Set tenant context so StoreScope automatically filters variants & products
        Tenant::set($storeId);

        // Call Gemini Service to parse the voice command
        $gemini = app(GeminiService::class);
        $parsed = $gemini->parseVoiceCommand($text);
        Log::info('Voice command parsed: '.json_encode($parsed));

        $searchTerm = $parsed['product_name'] ?? '';
        $quantity = $parsed['quantity'] ?? 1;

        if (empty($searchTerm)) {
            return response()->json([
                'success' => true,
                'parsed_query' => [
                    'product_name' => '',
                    'quantity' => $quantity,
                ],
                'suggestions' => [],
            ]);
        }

        // Search database using token-based matching (every word in search query must match some product/variant attribute)
        $variants = ProductVariant::with(['product.tenant', 'product.category', 'variantAttributes.value'])
            ->whereHas('product')
            ->where('is_active', 'Y')
            ->where(function ($query) use ($searchTerm) {
                $words = array_filter(explode(' ', $searchTerm));
                foreach ($words as $word) {
                    $query->where(function ($q) use ($word) {
                        $q->where('variant_name', 'like', "%{$word}%")
                            ->orWhere('sku', 'like', "%{$word}%")
                            ->orWhereHas('product', function ($pq) use ($word) {
                                $pq->where('nama_produk', 'like', "%{$word}%");
                            })
                            ->orWhereHas('barcodes', function ($bq) use ($word) {
                                $bq->where('barcode', 'like', "%{$word}%");
                            });
                    });
                }
            })
            ->limit(10)
            ->get();

        $store = Store::find($storeId);
        $hasFEFO = $store && ($store->addon_fefo || $store->business_type === 'pharmacy');

        $suggestions = $variants->map(function ($v) use ($hasFEFO) {
            $productType = $v->product?->product_type ?? 'SINGLE';
            $isService = $productType === 'SERVICE';
            $costData = $this->resolveVariantCostData($v, $hasFEFO);

            return [
                'id' => $v->id,
                'product_id' => $v->product_id,
                'sku' => $v->sku,
                'name' => $v->product?->nama_produk ?? $v->variant_name,
                'variant' => $v->variant_label,
                'product_type' => $productType,
                'default_commission_type' => $v->product?->default_commission_type ?? 'none',
                'default_commission_rate' => (float) ($v->product?->default_commission_rate ?? 0),
                'price' => (float) $v->harga_jual,
                'cost_price' => $costData['cost_price'],
                'cost_batches' => $costData['cost_batches'],
                'stok' => $isService ? 999999 : (int) $v->stok_store,
                'track_stock' => $isService ? false : (bool) $v->track_stock,
                'image_url' => $v->image_url,
                'category_id' => $v->product?->category_id,
                'category_name' => $v->product?->category?->name ?? 'Tanpa Kategori',
                'category_sort_order' => (int) ($v->product?->category?->sort_order ?? 999),
                'tenant_id' => $v->product?->tenant_id,
                'tenant_name' => $v->product?->tenant?->nama_tenant ?? 'Umum',
            ];
        });

        return response()->json([
            'success' => true,
            'parsed_query' => [
                'product_name' => $searchTerm,
                'quantity' => $quantity,
            ],
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * GET /api/pos/categories
     * Returns list of active product categories for store
     */
    public function apiCategories(Request $request)
    {
        $storeId = session('store_id') ?: $request->input('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $categories = ProductCategory::where('store_id', $storeId)
            ->where('is_active', true)
            ->orderBy('sort_order', 'asc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'slug', 'icon', 'sort_order']);

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    /**
     * API to associate a barcode with a product variant.
     * POST /api/pos/product/register-barcode
     */
    public function apiRegisterBarcode(Request $request)
    {
        $storeId = $request->input('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        // Verify store access
        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $request->validate([
            'variant_id' => 'required|integer|exists:product_variants,id',
            'barcode' => 'required|string|max:100',
        ]);

        $variantId = $request->input('variant_id');
        $barcode = strtoupper(trim($request->input('barcode')));

        // Find the variant within the store
        $variant = ProductVariant::where('store_id', $storeId)->whereHas('product')->find($variantId);
        if (! $variant) {
            return response()->json(['message' => 'Varian produk tidak ditemukan di toko Anda'], 404);
        }

        // 1. Check if the barcode is already registered to the SAME product variant
        $existSameVariant = ProductVariantBarcode::where('product_variant_id', $variantId)
            ->where('barcode', $barcode)
            ->first();

        if ($existSameVariant) {
            // Already registered to this variant. Let's make sure it is set as active, but don't fail!
            if ($existSameVariant->is_active !== 'Y') {
                $existSameVariant->update(['is_active' => 'Y']);
            }

            return response()->json([
                'success' => true,
                'message' => 'Barcode sudah terdaftar pada produk ini',
            ]);
        }

        // 2. Check if the barcode is registered to ANOTHER product variant (any store/any variant)
        $existOtherVariant = ProductVariantBarcode::where('barcode', $barcode)
            ->where('product_variant_id', '!=', $variantId)
            ->exists();

        if ($existOtherVariant) {
            return response()->json([
                'message' => 'Barcode sudah digunakan pada produk lain',
            ], 422);
        }

        try {
            DB::transaction(function () use ($variant, $barcode) {
                // Add new barcode entry (keep other existing barcodes intact as multiple barcodes are allowed!)
                ProductVariantBarcode::create([
                    'product_variant_id' => $variant->id,
                    'barcode' => $barcode,
                    'is_active' => 'Y',
                ]);

                // Also update the fallback barcode field on product_variants table if it is currently empty
                if (empty($variant->barcode)) {
                    $variant->update(['barcode' => $barcode]);
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Barcode berhasil didaftarkan ke produk',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mendaftarkan barcode: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Checkout (placeholder)
     */
    public function checkout(Request $request)
    {
        try {
            $sale = DB::transaction(function () use ($request) {

                $cart = $request->cart;

                $paymentMethod = $cart['payment_method'];
                $paidAmount = $cart['paid_amount'];
                $cashAmount = $cart['cash_amount'] ?? 0;
                $transferAmount = $cart['transfer_amount'] ?? 0;
                $tipAmount = (float) ($cart['tip_amount'] ?? 0);
                $akunKasir = $cart['akun_kasir'] ?? null;
                $akunBank = $cart['akun_bank'] ?? null;
                $store = Store::find(session('store_id'));
                $hasShiftFeature = (bool) ($store && $store->enable_cash_register);
                $rawClientDate = $cart['transaction_date'] ?? null;
                $yesterdayStr = Carbon::yesterday()->toDateString();
                $canCustomDate = ! $hasShiftFeature || (function_exists('isAdmin') && function_exists('isStore') && (isAdmin() || isStore()));
                if (empty($rawClientDate) || (! $canCustomDate && $rawClientDate === $yesterdayStr)) {
                    $transactionDate = now();
                } else {
                    $transactionDate = $rawClientDate.' '.now()->format('H:i:s');
                }
                $customerName = $cart['customer_name'] ?? 'Umum';
                $customerId = $cart['customer_id'] ?? null;

                // ── Validasi Ketat Integritas Subtotal & Total dengan Rincian Item ──────────
                if (! empty($cart['items']) && is_array($cart['items'])) {
                    $realItemsSubtotal = 0;
                    foreach ($cart['items'] as $it) {
                        $itPrice = (float) ($it['price'] ?? 0);
                        $itQty = (float) ($it['qty'] ?? 1);
                        $itDisc = (float) ($it['discount_amount'] ?? 0);
                        $realItemsSubtotal += isset($it['subtotal'])
                            ? (float) $it['subtotal']
                            : round(($itPrice * $itQty) - $itDisc, 2);
                    }

                    // 1. Tolak jika Subtotal layar tidak cocok dengan rincian item (toleransi pembulatan Rp 1)
                    if ($realItemsSubtotal > 0 && isset($cart['subtotal'])) {
                        $clientSubtotal = (float) $cart['subtotal'];
                        if (abs($clientSubtotal - $realItemsSubtotal) > 1) {
                            \Illuminate\Support\Facades\Log::warning("POS Web Mismatch Rejection [Store " . session('store_id') . "]: Subtotal client = {$clientSubtotal}, real = {$realItemsSubtotal}, User = " . auth()->id());
                            throw new \Exception("Subtotal belanja tidak sesuai dengan rincian item (Layar: Rp ".number_format($clientSubtotal, 0, ',', '.').", Rincian: Rp ".number_format($realItemsSubtotal, 0, ',', '.')."). Silakan muat ulang keranjang.");
                        }
                    }

                    $transDisc = (float) ($cart['trans_discount'] ?? ($cart['transaction_discount'] ?? 0));
                    $expectedTotal = max(0, $realItemsSubtotal - $transDisc);

                    // 2. Tolak jika Grand Total layar tidak cocok dengan perhitungan sistem
                    if ($expectedTotal > 0 && isset($cart['total'])) {
                        $clientTotal = (float) $cart['total'];
                        if (abs($clientTotal - $expectedTotal) > 1) {
                            \Illuminate\Support\Facades\Log::warning("POS Web Mismatch Rejection [Store " . session('store_id') . "]: Total client = {$clientTotal}, expected = {$expectedTotal}, User = " . auth()->id());
                            throw new \Exception("Total pembayaran tidak sesuai dengan perhitungan sistem (Layar: Rp ".number_format($clientTotal, 0, ',', '.').", Sistem: Rp ".number_format($expectedTotal, 0, ',', '.')."). Silakan muat ulang keranjang.");
                        }
                    }

                    $cart['subtotal'] = $realItemsSubtotal;
                    $cart['total'] = $expectedTotal;
                }

                // =========================
                // 1️⃣ VALIDASI
                // =========================
                if ($paymentMethod === 'hutang') {
                    if (empty($customerName) || $customerName === 'Umum') {
                        throw new \Exception('Nama pelanggan wajib diisi untuk transaksi hutang');
                    }
                    if (empty($customerId)) {
                        throw new \Exception('Pelanggan wajib dipilih dari daftar untuk transaksi hutang');
                    }
                    $paidAmount = 0;
                    $cashAmount = 0;
                    $transferAmount = 0;
                    $tipAmount = 0;
                }

                if ($paymentMethod === 'split') {
                    if (($cashAmount + $transferAmount) != $paidAmount) {
                        throw new \Exception('Total split payment tidak sesuai');
                    }
                }

                if ($paymentMethod !== 'hutang' && $paidAmount < $cart['total']) {
                    throw new \Exception('Pembayaran kurang dari total belanja');
                }

                // Validasi role WAITER: hanya boleh simpan order meja ('hold')
                $currentUser = auth()->user();
                $isWaiter = $currentUser && $currentUser->roles->contains(function ($ru) {
                    return $ru->roles && $ru->roles->role_type === 'WAITER';
                });

                if ($isWaiter && $paymentMethod !== 'hold') {
                    throw new \Exception('Akun Waiter hanya diizinkan untuk menyimpan pesanan meja (Hold). Pembayaran harus diselesaikan di kasir.');
                }

                $memberId = $cart['member_id'] ?? null;
                $pointsRedeemed = $cart['points_to_redeem'] ?? 0;
                $pointDiscountAmount = 0.00;

                if ($memberId && $pointsRedeemed > 0) {
                    $member = Member::find($memberId);
                    if ($member) {
                        $settings = app(LoyaltyPointService::class)->getSettings(session('store_id'));
                        if ($settings && $settings->is_active) {
                            $pointDiscountAmount = $pointsRedeemed * $settings->point_value;
                        }
                    }
                }

                // Check active cashier register if required by store
                $store = Store::find(session('store_id'));
                $activeRegister = app(CashRegisterService::class)->getActiveRegister(session('store_id'), auth()->id());

                if ($store && $store->enable_cash_register && ! $activeRegister) {
                    throw new \Exception('Kasir belum dibuka. Silakan lakukan Buka Kasir terlebih dahulu sebelum transaksi.');
                }
                $cashRegisterId = $activeRegister?->id;

                // Validasi ketersediaan menu / kuota porsi (FnB 86)
                foreach ($cart['items'] as $item) {
                    $vId = ! empty($item['variant_id']) ? (int) $item['variant_id'] : null;
                    if ($vId) {
                        $vObj = ProductVariant::find($vId);
                        if ($vObj && ! $vObj->track_stock) {
                            $mult = max(1, (int) ($item['unit_multiplier'] ?? 1));
                            $reqBase = ($item['qty'] ?? 1) * $mult;
                            if ($vObj->is_sold_out) {
                                throw new \Exception("Menu {$vObj->variant_label} sedang habis / sold out");
                            }
                            if ($vObj->daily_quota !== null && $vObj->daily_quota < $reqBase) {
                                throw new \Exception("Porsi {$vObj->variant_label} tidak mencukupi (sisa {$vObj->daily_quota} porsi)");
                            }
                        }
                    }
                }

                // =========================
                // 2️⃣ CREATE SALE
                // =========================
                $sale = Sale::create([
                    'store_id' => session('store_id'),
                    'invoice_number' => $this->generateInvoice(),
                    'sale_date' => $transactionDate,
                    'sale_type' => 'retail',

                    'customer_id' => $customerId,
                    'member_id' => $memberId,
                    'customer_name' => $customerName,
                    'user_id' => auth()->id(),
                    'sales_person_id' => $cart['sales_person_id'] ?? null,
                    'cash_register_id' => $cashRegisterId,

                    'subtotal' => $cart['subtotal'],
                    'discount_total' => $cart['discount_total'],
                    'trans_discount' => $cart['trans_discount'] ?? ($cart['transaction_discount'] ?? 0),
                    'discount_id' => $cart['discount_id'] ?? null,
                    'discount_name' => $cart['discount_name'] ?? null,
                    'tax_total' => 0,
                    'grand_total' => $cart['total'],
                    'points_redeemed' => $pointsRedeemed,
                    'point_discount_amount' => $pointDiscountAmount,

                    'paid_amount' => $paidAmount,
                    'change_amount' => $paymentMethod === 'hutang' ? 0 : max(0, $cashAmount - $cart['total'] - $tipAmount),
                    'tip_amount' => $tipAmount,
                    'status' => 'paid',
                    'payment_status' => $paymentMethod === 'hutang' ? 'hutang' : 'lunas',

                    // Farmasi Resep Dokter & Pasien
                    'doctor_name' => $cart['prescription']['doctor_name'] ?? ($cart['doctor_name'] ?? null),
                    'doctor_sip' => $cart['prescription']['doctor_sip'] ?? ($cart['doctor_sip'] ?? null),
                    'patient_name' => $cart['prescription']['patient_name'] ?? ($cart['patient_name'] ?? null),
                    'patient_age' => $cart['prescription']['patient_age'] ?? ($cart['patient_age'] ?? null),
                    'patient_gender' => $cart['prescription']['patient_gender'] ?? ($cart['patient_gender'] ?? null),
                    'patient_phone' => $cart['prescription']['patient_phone'] ?? ($cart['patient_phone'] ?? null),
                    'prescription_number' => $cart['prescription']['prescription_number'] ?? ($cart['prescription_number'] ?? null),
                    'prescription_date' => $cart['prescription']['prescription_date'] ?? ($cart['prescription_date'] ?? null),
                    'total_tuslah' => (float) ($cart['total_tuslah'] ?? 0),
                    'total_embalase' => (float) ($cart['total_embalase'] ?? 0),
                ]);

                foreach ($cart['items'] as $item) {
                    $staffUserId = ! empty($item['staff_user_id']) ? $item['staff_user_id'] : null;
                    $productId = ! empty($item['product_id']) ? (int) $item['product_id'] : null;
                    if ($productId && ! Product::where('id', $productId)->exists()) {
                        $productId = null;
                    }
                    $variantId = ! empty($item['variant_id']) ? (int) $item['variant_id'] : null;
                    if ($variantId && ! ProductVariant::where('id', $variantId)->exists()) {
                        $variantId = null;
                    }

                    $product = $productId ? Product::find($productId) : null;

                    $commType = ! empty($item['commission_type']) && $item['commission_type'] !== 'none'
                        ? $item['commission_type']
                        : ($product ? $product->default_commission_type : 'none');

                    $commRate = isset($item['commission_rate']) && (float) $item['commission_rate'] > 0
                        ? (float) $item['commission_rate']
                        : ($product ? (float) $product->default_commission_rate : 0);

                    $commAmount = 0;
                    if ($staffUserId && $commType !== 'none' && $commRate > 0) {
                        if ($commType === 'percentage') {
                            $commAmount = round(($item['subtotal'] * ($commRate / 100)), 2);
                        } elseif ($commType === 'fixed') {
                            $commAmount = round($commRate * ($item['qty'] ?? 1), 2);
                        }
                    }

                    $multiplier = max(1, (int) ($item['unit_multiplier'] ?? 1));
                    $baseDeductQty = ($item['qty'] ?? 1) * $multiplier;

                    $saleItem = SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $productId,
                        'product_variant_id' => $variantId,
                        'sku' => $item['sku'] ?? 'SRV',
                        'product_name' => $this->resolveItemName($item, $productId, $variantId),
                        'price' => $item['price'] ?? 0,
                        'qty' => $item['qty'] ?? 1,
                        'unit_id' => $item['unit_id'] ?? null,
                        'unit_name' => $item['unit_name'] ?? null,
                        'unit_multiplier' => $multiplier,
                        'discount_amount' => $item['discount_amount'] ?? 0,
                        'subtotal' => $item['subtotal'] ?? 0,
                        'notes' => $item['notes'] ?? null,
                        'staff_user_id' => $staffUserId,
                        'staff_commission_type' => $commType,
                        'staff_commission_rate' => $commRate,
                        'staff_commission_amount' => $commAmount,

                        // Farmasi Racikan & Aturan Pakai (Signa)
                        'is_concoction' => ! empty($item['is_concoction']),
                        'concoction_name' => $item['concoction_name'] ?? null,
                        'concoction_form' => $item['concoction_form'] ?? null,
                        'dosage_instruction' => $item['dosage_instruction'] ?? null,
                        'usage_type' => $item['usage_type'] ?? 'oral',
                        'tuslah_fee' => (float) ($item['tuslah_fee'] ?? 0),
                        'embalase_fee' => (float) ($item['embalase_fee'] ?? 0),
                    ]);

                    // Jika item adalah racikan farmasi, simpan bahan-bahannya dan potong stok FEFO
                    if (! empty($item['is_concoction'])) {
                        $concoctionIngredients = $item['concoction_items'] ?? [];
                        foreach ($concoctionIngredients as $ing) {
                            $ingVariantId = ! empty($ing['variant_id']) ? (int) $ing['variant_id'] : null;
                            $ingQty = (float) ($ing['quantity'] ?? 1);
                            $ingPrice = (float) ($ing['unit_price'] ?? 0);
                            $ingSubtotal = (float) ($ing['subtotal'] ?? ($ingQty * $ingPrice));

                            SaleConcoctionItem::create([
                                'sale_item_id' => $saleItem->id,
                                'product_variant_id' => $ingVariantId,
                                'product_name' => $ing['product_name'] ?? 'Bahan Obat',
                                'dosage_per_package' => $ing['dosage_per_package'] ?? null,
                                'quantity' => $ingQty,
                                'unit_name' => $ing['unit_name'] ?? 'Tablet',
                                'unit_price' => $ingPrice,
                                'subtotal' => $ingSubtotal,
                            ]);

                            if ($ingVariantId) {
                                $this->issueFIFOWithBatchLog(
                                    $transactionDate,
                                    $ingVariantId,
                                    'store',
                                    $ingQty,
                                    $saleItem
                                );
                            }
                        }
                    }

                    // Auto-sync Service Order if item notes contain ticket number
                    if (! empty($item['notes']) && preg_match('/Tiket #(WO-[A-Za-z0-9\-]+)/', $item['notes'], $m)) {
                        $orderNumber = $m[1];
                        ServiceOrder::where('order_number', $orderNumber)
                            ->where('store_id', session('store_id') ?: $sale->store_id)
                            ->update([
                                'payment_status' => 'paid',
                                'status' => 'delivered',
                                'sale_id' => $sale->id,
                            ]);
                    }

                    if ($staffUserId && $commAmount > 0) {
                        StaffCommission::create([
                            'store_id' => session('store_id') ?: $sale->store_id,
                            'staff_user_id' => $staffUserId,
                            'source_type' => 'pos_sale',
                            'sale_id' => $sale->id,
                            'sale_item_id' => $saleItem->id,
                            'item_name' => $saleItem->product_name,
                            'item_price' => $saleItem->subtotal,
                            'commission_type' => $commType,
                            'commission_rate' => $commRate,
                            'commission_amount' => $commAmount,
                            'status' => 'pending',
                        ]);
                    }

                    if (($product && $product->product_type === 'SERVICE') || (isset($item['product_type']) && $item['product_type'] === 'SERVICE')) {
                        // Layanan / Jasa non-stok
                    } elseif (! empty($item['is_concoction'])) {
                        // Stok bahan racikan sudah dipotong di atas
                    } elseif ($product && $product->product_type === 'RECIPE') {
                        app(IngredientInventoryService::class)->deductRecipeStock(
                            session('store_id'),
                            $product->id,
                            (float) $baseDeductQty,
                            $sale->id,
                            $saleItem
                        );
                    } elseif ($variantId) {
                        $variantObj = ProductVariant::find($variantId);
                        if ($variantObj && ! $variantObj->track_stock && $variantObj->daily_quota !== null) {
                            $variantObj->decrementDailyQuota((int) $baseDeductQty);
                        }
                        $this->issueFIFOWithBatchLog(
                            $transactionDate,
                            $variantId,
                            'store',
                            $baseDeductQty,
                            $saleItem
                        );
                    }
                }

                // Process loyalty points inside the transaction
                if ($memberId) {
                    $loyaltyService = app(LoyaltyPointService::class);
                    $memberObj = Member::find($memberId);
                    if ($pointsRedeemed > 0 && $memberObj) {
                        $loyaltyService->debitPointsForRedemption($memberObj, $pointsRedeemed, $sale);
                    }
                    $loyaltyService->creditPointsForSale($sale);
                }

                // =========================
                // 4️⃣ CASH TRANSACTION (CASH)
                // =========================
                if ($cashAmount > 0) {
                    CashTransaction::create([
                        'store_id' => session('store_id'),
                        'ref_type' => 'SalePos',
                        'ref_id' => $sale->id,
                        'transaction_type' => 'sale',
                        'payment_method' => 'cash',
                        'account_code' => $akunKasir,
                        'amount' => $cashAmount > $cart['total'] ? $cart['total'] : $cashAmount,
                        'direction' => 'in',
                        'transaction_date' => $transactionDate,
                        'user_id' => auth()->id(),
                        'cash_register_id' => $cashRegisterId,
                        'notes' => 'Penjualan POS (Cash) #'.$sale->invoice_number,
                    ]);
                }

                // =========================
                // 5️⃣ CASH TRANSACTION (TRANSFER)
                // =========================
                if ($transferAmount > 0) {
                    CashTransaction::create([
                        'store_id' => session('store_id'),
                        'ref_type' => 'SalePos',
                        'ref_id' => $sale->id,
                        'transaction_type' => 'sale',
                        'payment_method' => 'transfer',
                        'account_code' => $akunBank,
                        'amount' => $transferAmount > $cart['total'] ? $cart['total'] : $transferAmount,
                        'direction' => 'in',
                        'transaction_date' => $transactionDate,
                        'user_id' => auth()->id(),
                        'cash_register_id' => $cashRegisterId,
                        'notes' => 'Penjualan POS (Transfer) #'.$sale->invoice_number,
                    ]);
                }

                // =========================
                // 5️⃣.b CASH TRANSACTION (QRIS DINAMIS)
                // =========================
                if ($paymentMethod === 'qris') {
                    $qrisAccountCode = $akunBank;
                    if (empty($qrisAccountCode)) {
                        $defaultRekening = Rekening::where('store_id', session('store_id'))->first();
                        $qrisAccountCode = $defaultRekening?->kode_akun ?? '0';
                    }

                    CashTransaction::create([
                        'store_id' => session('store_id'),
                        'ref_type' => 'SalePos',
                        'ref_id' => $sale->id,
                        'transaction_type' => 'sale',
                        'payment_method' => 'qris',
                        'account_code' => $qrisAccountCode,
                        'amount' => $cart['total'],
                        'direction' => 'in',
                        'transaction_date' => $transactionDate,
                        'user_id' => auth()->id(),
                        'cash_register_id' => $cashRegisterId,
                        'notes' => 'Penjualan POS (QRIS Dinamis Midtrans) #'.$sale->invoice_number,
                    ]);

                    if (!empty($cart['qris_order_id'])) {
                        QrisTransaction::where('order_id', $cart['qris_order_id'])->update([
                            'sale_id' => $sale->id,
                        ]);
                    }
                }

                // jika pembayaran diskon 100% (gratisan), tetap buat cash transaction dengan amount 0 agar bisa tercatat di jurnal
                if ($paidAmount == 0 && $paymentMethod !== 'hutang') {
                    CashTransaction::create([
                        'store_id' => session('store_id'),
                        'ref_type' => 'SalePos',
                        'ref_id' => $sale->id,
                        'transaction_type' => 'sale',
                        'payment_method' => 'cash',
                        'account_code' => $akunKasir,
                        'amount' => 0,
                        'direction' => 'in',
                        'transaction_date' => $transactionDate,
                        'user_id' => auth()->id(),
                        'cash_register_id' => $cashRegisterId,
                        'notes' => 'Penjualan POS (Gratis) #'.$sale->invoice_number,
                    ]);
                }

                // =========================
                // 6️⃣ CASH TRANSACTION (TIP)
                // =========================
                if ($tipAmount > 0) {
                    $tipPaymentMethod = ($paymentMethod === 'transfer') ? 'transfer' : 'cash';
                    $tipAccountCode = ($paymentMethod === 'transfer') ? $akunBank : $akunKasir;
                    CashTransaction::create([
                        'store_id' => session('store_id'),
                        'ref_type' => 'Tip',
                        'ref_id' => $sale->id,
                        'transaction_type' => 'tip',
                        'payment_method' => $tipPaymentMethod,
                        'account_code' => $tipAccountCode,
                        'amount' => $tipAmount,
                        'direction' => 'in',
                        'transaction_date' => $transactionDate,
                        'user_id' => auth()->id(),
                        'notes' => 'Tip dari pelanggan #'.$sale->invoice_number,
                    ]);
                }

                // Pembukuan jurnal
                if (config('app.jurnal_transaksi')) {
                    $service = new JournalFromCashTransactionService;
                    $service->createForSale($sale->id);
                }

                return $sale;
            });

            // Kirim push notifikasi ke perangkat tenant jika ada pesanan miliknya
            try {
                app(TenantNotificationService::class)->notifyTenantsForSale($sale);
            } catch (\Throwable $e) {
                \Log::error('Tenant notification error on web checkout: '.$e->getMessage());
            }

            return response()->json([
                'message' => 'Transaksi berhasil',
                'invoice' => $sale->invoice_number,
                'sale_id' => $sale->id,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Transaksi gagal: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * API Checkout — Mobile app version.
     * Accepts store_id from request body instead of session.
     */
    public function apiCheckout(Request $request)
    {
        $storeId = $request->input('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        // Handle bukti_bayar upload (optional, for transfer/split)
        $buktiBayarPath = null;
        if ($request->hasFile('bukti_bayar') && $request->file('bukti_bayar')->isValid()) {
            $buktiBayarPath = $request->file('bukti_bayar')
                ->store('bukti_bayar', 'public');
        }

        try {
            $isAppendOnly = false;
            $existingSaleId = null;
            $paymentMethod = 'cash';

            $sale = DB::transaction(function () use ($request, $storeId, $buktiBayarPath, &$isAppendOnly, &$existingSaleId, &$paymentMethod) {

                // Support both JSON body and multipart/form-data
                $cart = $request->input('cart');
                if (is_string($cart)) {
                    $cart = json_decode($cart, true) ?? [];
                }

                $paymentMethod = $cart['payment_method'] ?? 'cash';
                $paidAmount = $cart['paid_amount'] ?? 0;
                $cashAmount = $cart['cash_amount'] ?? 0;
                $transferAmount = $cart['transfer_amount'] ?? 0;
                $tipAmount = (float) ($cart['tip_amount'] ?? 0);
                $akunBank = $cart['akun_bank'] ?? null;
                $store = Store::find($storeId);
                $hasShiftFeature = (bool) ($store && $store->enable_cash_register);
                $rawClientDate = $cart['transaction_date'] ?? null;
                $yesterdayStr = Carbon::yesterday()->toDateString();
                if (empty($rawClientDate) || ($hasShiftFeature && $rawClientDate === $yesterdayStr)) {
                    $transactionDate = now();
                } else {
                    $transactionDate = $rawClientDate.' '.now()->format('H:i:s');
                }
                $customerName = $cart['customer_name'] ?? 'Umum';
                $customerPhone = $cart['customer_phone'] ?? null;
                $customerId = null;

                $memberId = $cart['member_id'] ?? null;
                $pointsRedeemed = $cart['points_to_redeem'] ?? 0;
                $pointDiscountAmount = 0.00;

                $settings = app(LoyaltyPointService::class)->getSettings($storeId);

                if ($memberId && $pointsRedeemed > 0) {
                    $member = Member::find($memberId);
                    if ($member) {
                        if ($settings && $settings->is_active) {
                            if (($settings->redemption_method ?? 'point_value') !== 'point_value') {
                                throw new \Exception('Metode potongan poin langsung tidak diaktifkan. Harap gunakan penukaran hadiah/voucher.');
                            }
                            $pointDiscountAmount = $pointsRedeemed * $settings->point_value;
                        }
                    }
                }

                $voucherCode = $cart['voucher_code'] ?? null;
                $voucherDiscountAmount = 0.00;
                $voucherRedemption = null;

                if ($memberId && $voucherCode) {
                    $voucherRedemption = MemberRedemption::with('rewardItem')
                        ->where('member_id', $memberId)
                        ->where('voucher_code', $voucherCode)
                        ->where('is_used', false)
                        ->first();

                    if (! $voucherRedemption) {
                        throw new \Exception('Voucher tidak valid atau sudah digunakan.');
                    }

                    $reward = $voucherRedemption->rewardItem;
                    if ($reward->reward_type === 'voucher_percent') {
                        $discount = ($cart['subtotal'] * $reward->value) / 100;
                        if ($reward->max_discount > 0) {
                            $discount = min($discount, $reward->max_discount);
                        }
                        $voucherDiscountAmount = $discount;
                    } elseif ($reward->reward_type === 'voucher_nominal') {
                        $voucherDiscountAmount = $reward->value;
                    }

                    $voucherDiscountAmount = min($voucherDiscountAmount, $cart['subtotal']);
                }

                // ── Validasi Ketat Integritas Subtotal & Total dengan Rincian Item ──────────
                if (! empty($cart['items']) && is_array($cart['items'])) {
                    $realItemsSubtotal = 0;
                    foreach ($cart['items'] as $it) {
                        $itPrice = (float) ($it['price'] ?? 0);
                        $itQty = (float) ($it['qty'] ?? 1);
                        $itDisc = (float) ($it['discount_amount'] ?? 0);
                        $realItemsSubtotal += isset($it['subtotal'])
                            ? (float) $it['subtotal']
                            : round(($itPrice * $itQty) - $itDisc, 2);
                    }

                    // 1. Tolak jika Subtotal layar tidak cocok dengan rincian item (toleransi pembulatan Rp 1)
                    if ($realItemsSubtotal > 0 && isset($cart['subtotal'])) {
                        $clientSubtotal = (float) $cart['subtotal'];
                        if (abs($clientSubtotal - $realItemsSubtotal) > 1) {
                            \Illuminate\Support\Facades\Log::warning("POS Mobile Mismatch Rejection [Store {$storeId}]: Subtotal client = {$clientSubtotal}, real = {$realItemsSubtotal}, User = " . auth()->id());
                            throw new \Exception("Subtotal belanja tidak sesuai dengan rincian item (Layar: Rp ".number_format($clientSubtotal, 0, ',', '.').", Rincian: Rp ".number_format($realItemsSubtotal, 0, ',', '.')."). Silakan muat ulang keranjang.");
                        }
                    }

                    // 2. Tolak jika Grand Total layar tidak cocok dengan perhitungan sistem
                    $transDisc = (float) ($cart['trans_discount'] ?? ($cart['transaction_discount'] ?? 0));
                    $tuslah = (float) ($cart['total_tuslah'] ?? 0);
                    $embalase = (float) ($cart['total_embalase'] ?? 0);
                    $expectedTotal = max(0, $realItemsSubtotal - $transDisc - $voucherDiscountAmount - $pointDiscountAmount + $tuslah + $embalase);

                    if ($expectedTotal > 0 && isset($cart['total'])) {
                        $clientTotal = (float) $cart['total'];
                        if (abs($clientTotal - $expectedTotal) > 1) {
                            \Illuminate\Support\Facades\Log::warning("POS Mobile Mismatch Rejection [Store {$storeId}]: Total client = {$clientTotal}, expected = {$expectedTotal}, User = " . auth()->id());
                            throw new \Exception("Total pembayaran tidak sesuai dengan perhitungan sistem (Layar: Rp ".number_format($clientTotal, 0, ',', '.').", Sistem: Rp ".number_format($expectedTotal, 0, ',', '.')."). Silakan muat ulang keranjang.");
                        }
                    }

                    $cart['subtotal'] = $realItemsSubtotal;
                    $cart['total'] = $expectedTotal;
                }

                // ── Hutang: buat/temukan pelanggan ──────────────────────────
                if ($paymentMethod === 'hutang') {
                    if (empty($customerName) || $customerName === 'Umum') {
                        throw new \Exception('Nama pelanggan wajib diisi untuk transaksi hutang');
                    }
                    // Cari customer yang sudah ada by id, atau by phone, atau buat baru
                    if (! empty($cart['customer_id'])) {
                        $customer = Customer::where('store_id', $storeId)
                            ->find($cart['customer_id']);
                    }
                    if (empty($customer) && $customerPhone) {
                        $customer = Customer::firstOrCreate(
                            ['store_id' => $storeId, 'phone' => $customerPhone],
                            ['name' => $customerName]
                        );
                    }
                    if (empty($customer)) {
                        $customer = Customer::create([
                            'store_id' => $storeId,
                            'name' => $customerName,
                            'phone' => $customerPhone,
                        ]);
                    }
                    $customerId = $customer->id;
                    $customerName = $customer->name;
                    $paidAmount = 0;
                }

                $cartTotal = $cart['total'] ?? 0;
                if ($paymentMethod !== 'hold' && $paymentMethod !== 'hutang' && $paidAmount < $cartTotal) {
                    throw new \Exception('Pembayaran kurang dari total belanja');
                }

                // Validasi role WAITER: hanya boleh simpan order meja ('hold')
                $currentUser = auth()->user();
                $isWaiter = $currentUser && $currentUser->roles->contains(function ($ru) {
                    return $ru->roles && $ru->roles->role_type === 'WAITER';
                });

                if ($isWaiter && $paymentMethod !== 'hold') {
                    throw new \Exception('Akun Waiter hanya diizinkan untuk menyimpan pesanan meja (Hold). Pembayaran harus diselesaikan di kasir.');
                }

                // Check active cashier register if required by store
                $store = Store::find($storeId);
                $activeRegister = app(CashRegisterService::class)->getActiveRegister($storeId, auth()->id());

                if ($store && $store->enable_cash_register && ! $activeRegister && $paymentMethod !== 'hold') {
                    throw new \Exception('Kasir belum dibuka. Silakan lakukan Buka Kasir terlebih dahulu.');
                }
                $cashRegisterId = $activeRegister?->id;

                $existingSaleId = $cart['existing_sale_id'] ?? null;
                $isAppendOnly = ! empty($cart['is_append']);

                // Auto-detect existing active hold table if no existing_sale_id is provided
                if (! $existingSaleId && $paymentMethod === 'hold') {
                    $rawTable = trim($cart['table_number'] ?? '');
                    if ($rawTable !== '') {
                        $cleanNum = trim(preg_replace('/^meja\s*/i', '', $rawTable));

                        $activeHoldSale = Sale::with(['items.batches', 'items.fnbDetail'])
                            ->where('store_id', $storeId)
                            ->where('status', 'hold')
                            ->where(function ($q) use ($rawTable, $cleanNum) {
                                $q->where('table_number', $rawTable)
                                    ->orWhereRaw('LOWER(TRIM(table_number)) = ?', [strtolower($rawTable)])
                                    ->orWhereRaw('LOWER(TRIM(table_number)) = ?', ['meja '.strtolower($cleanNum)])
                                    ->orWhereRaw('LOWER(TRIM(table_number)) = ?', [strtolower($cleanNum)]);
                            })
                            ->latest()
                            ->first();

                        if ($activeHoldSale) {
                            $existingSaleId = $activeHoldSale->id;
                            $isAppendOnly = true;
                        }
                    }
                }

                if ($existingSaleId) {
                    $sale = Sale::with(['items.batches', 'items.fnbDetail'])->where('store_id', $storeId)->find($existingSaleId);

                    // Fail-safe: Jika sale tidak ditemukan (misal ID meja sumber yang baru saja digabung ke meja lain)
                    if (! $sale) {
                        $mergedTargetId = Cache::get("merged_sale_{$storeId}_{$existingSaleId}");
                        if ($mergedTargetId) {
                            $sale = Sale::with(['items.batches', 'items.fnbDetail'])->where('store_id', $storeId)->find($mergedTargetId);
                        }
                    }

                    if (! $sale) {
                        throw new \Exception("Tagihan pesanan (ID: {$existingSaleId}) sudah tidak aktif atau telah digabungkan ke meja lain. Silakan buka menu Meja untuk memilih tagihan yang aktif.");
                    }

                    // ── Smart-merge items (preserve kds_status & 1-to-1 additions) ─────────────
                    $incomingItems = collect($cart['items'] ?? []);

                    if ($isAppendOnly) {
                        // In append mode, NEVER remove existing items from table
                        $removedItems = collect([]);
                    } else {
                        // Check if incoming items specify item IDs / sale_item_ids
                        $hasItemIds = $incomingItems->contains(function ($item) use ($sale) {
                            $id = $item['sale_item_id'] ?? $item['id'] ?? null;

                            return $id && $sale->items->contains('id', $id);
                        });

                        if ($hasItemIds) {
                            // 1-to-1 item model: key existing items by item ID
                            $existingItems = $sale->items->keyBy('id');
                            $incomingItemIds = $incomingItems->map(fn ($i) => $i['sale_item_id'] ?? $i['id'] ?? null)->filter()->values()->all();
                            // 1. Identify items to REMOVE (exist in DB but not in incoming cart)
                            $removedItems = $sale->items->filter(fn ($ei) => ! in_array($ei->id, $incomingItemIds));
                        } else {
                            // Legacy fallback: key existing items by variant_id
                            $existingItems = $sale->items->keyBy('product_variant_id');
                            $incomingByVariant = $incomingItems->keyBy(fn ($i) => $i['variant_id'] ?? 0);
                            // 1. Identify items to REMOVE (exist in DB but not in incoming cart)
                            $removedItems = $existingItems->filter(fn ($ei) => ! $incomingByVariant->has($ei->product_variant_id));
                        }
                    }

                    // 2. Revert stock & delete ONLY removed items
                    foreach ($removedItems as $removedItem) {
                        $product = Product::find($removedItem->product_id);
                        if ($removedItem->product_variant_id) {
                            $variantObj = ProductVariant::find($removedItem->product_variant_id);
                            if ($variantObj && ! $variantObj->track_stock) {
                                $variantObj->restoreDailyQuota((int) $removedItem->qty);
                            }
                        }
                        if ($product && $product->product_type === 'RECIPE') {
                            app(IngredientInventoryService::class)->restoreRecipeStock(
                                $storeId,
                                $product->id,
                                (float) $removedItem->qty,
                                $sale->id
                            );
                        } else {
                            foreach ($removedItem->batches as $batch) {
                                StockBatch::where('id', $batch->stock_batch_id)
                                    ->increment('qty_sisa', $batch->qty);

                                StockMovement::create([
                                    'product_variant_id' => $removedItem->product_variant_id,
                                    'stock_batch_id' => $batch->stock_batch_id,
                                    'posisi' => 'store',
                                    'tanggal' => now(),
                                    'tipe' => 'in',
                                    'direction' => 'in',
                                    'qty' => $batch->qty,
                                    'ref_type' => 'SaleHoldUpdateRevert',
                                    'ref_id' => $sale->id,
                                    'notes' => 'Revert item '.$removedItem->product_name.' on hold update',
                                ]);
                            }
                            $removedItem->batches()->delete();
                        }
                        $removedItem->delete();
                    }

                    // 3. Update existing items or create new ones
                    foreach ($incomingItems as $item) {
                        $variantId = $item['variant_id'] ?? null;
                        $newQty = $item['qty'] ?? 0;
                        $multiplier = max(1, (int) ($item['unit_multiplier'] ?? 1));
                        $staffUserId = $item['staff_user_id'] ?? null;

                        $existing = null;
                        if (! $isAppendOnly) {
                            if (! empty($hasItemIds)) {
                                $itemId = $item['sale_item_id'] ?? $item['id'] ?? null;
                                if ($itemId) {
                                    $existing = $existingItems->get($itemId);
                                }
                            } else {
                                $existing = $variantId && isset($existingItems) ? $existingItems->get($variantId) : null;
                            }
                        }

                        if ($existing) {
                            $oldMultiplier = max(1, (int) ($existing->unit_multiplier ?: 1));
                            $oldBaseQty = $existing->qty * $oldMultiplier;
                            $newBaseQty = $newQty * $multiplier;
                            $baseQtyDiff = $newBaseQty - $oldBaseQty;

                            // Update item fields but PRESERVE kds_status
                            $existing->update([
                                'sku' => $item['sku'] ?? $existing->sku,
                                'product_name' => $this->resolveItemName($item, $item['product_id'] ?? $existing->product_id, $variantId, $existing->product_name),
                                'price' => $item['price'] ?? $existing->price,
                                'qty' => $newQty,
                                'unit_id' => $item['unit_id'] ?? $existing->unit_id,
                                'unit_name' => $item['unit_name'] ?? $existing->unit_name,
                                'unit_multiplier' => $multiplier,
                                'kitchen_printed_qty' => min($existing->kitchen_printed_qty, $newQty),
                                'notes' => $item['notes'] ?? $existing->notes,
                                'staff_user_id' => $staffUserId,
                                'discount_amount' => $item['discount_amount'] ?? 0,
                                'subtotal' => $item['subtotal'] ?? 0,
                            ]);

                            // Adjust stock only if base qty increased
                            if ($baseQtyDiff > 0) {
                                if ($variantId) {
                                    $variantObj = ProductVariant::find($variantId);
                                    if ($variantObj && ! $variantObj->track_stock) {
                                        if ($variantObj->daily_quota !== null && $variantObj->daily_quota < $baseQtyDiff) {
                                            throw new \Exception("Porsi {$variantObj->variant_label} tidak mencukupi untuk penambahan (sisa {$variantObj->daily_quota} porsi)");
                                        }
                                        $variantObj->decrementDailyQuota((int) $baseQtyDiff);
                                    }
                                }
                                $product = Product::find($item['product_id'] ?? $existing->product_id);
                                if ($product && $product->product_type === 'RECIPE') {
                                    app(IngredientInventoryService::class)->deductRecipeStock(
                                        $storeId,
                                        $product->id,
                                        (float) $baseQtyDiff,
                                        $sale->id,
                                        $existing
                                    );
                                } else {
                                    $this->issueFIFOWithBatchLog(
                                        $transactionDate,
                                        $variantId,
                                        'store',
                                        $baseQtyDiff,
                                        $existing
                                    );
                                }
                            } elseif ($baseQtyDiff < 0) {
                                // Base qty decreased: restore excess stock
                                $absDiff = abs($baseQtyDiff);
                                if ($variantId) {
                                    $variantObj = ProductVariant::find($variantId);
                                    if ($variantObj && ! $variantObj->track_stock) {
                                        $variantObj->restoreDailyQuota((int) $absDiff);
                                    }
                                }
                                $product = Product::find($item['product_id'] ?? $existing->product_id);
                                if ($product && $product->product_type === 'RECIPE') {
                                    app(IngredientInventoryService::class)->restoreRecipeStock(
                                        $storeId,
                                        $product->id,
                                        (float) $absDiff,
                                        $sale->id
                                    );
                                } else {
                                    // Delete old batch logs and re-issue FIFO for new total qty
                                    foreach ($existing->batches as $batch) {
                                        StockBatch::where('id', $batch->stock_batch_id)
                                            ->increment('qty_sisa', $batch->qty);

                                        StockMovement::create([
                                            'product_variant_id' => $variantId,
                                            'stock_batch_id' => $batch->stock_batch_id,
                                            'posisi' => 'store',
                                            'tanggal' => now(),
                                            'tipe' => 'in',
                                            'direction' => 'in',
                                            'qty' => $batch->qty,
                                            'ref_type' => 'SaleHoldUpdateRevert',
                                            'ref_id' => $sale->id,
                                            'notes' => 'Revert stock batch for '.$existing->product_name.' on hold update',
                                        ]);
                                    }
                                    $existing->batches()->delete();

                                    $this->issueFIFOWithBatchLog(
                                        $transactionDate,
                                        $variantId,
                                        'store',
                                        $newBaseQty,
                                        $existing
                                    );
                                }
                            }
                        } else {
                            // Brand new item added to hold order — validate availability & quota (FnB 86)
                            if ($variantId) {
                                $vObj = ProductVariant::find($variantId);
                                if ($vObj && ! $vObj->track_stock) {
                                    $reqBase = $newQty * $multiplier;
                                    if ($vObj->is_sold_out) {
                                        throw new \Exception("Menu {$vObj->variant_label} sedang habis / sold out");
                                    }
                                    if ($vObj->daily_quota !== null && $vObj->daily_quota < $reqBase) {
                                        throw new \Exception("Porsi {$vObj->variant_label} tidak mencukupi (sisa {$vObj->daily_quota} porsi)");
                                    }
                                }
                            }

                            // Brand new item — create with default kds_status (pending)
                            $baseNewQty = $newQty * $multiplier;
                            $saleItem = SaleItem::create([
                                'sale_id' => $sale->id,
                                'product_id' => $item['product_id'] ?? null,
                                'product_variant_id' => $variantId,
                                'sku' => $item['sku'] ?? '',
                                'product_name' => $this->resolveItemName($item, $item['product_id'] ?? null, $variantId),
                                'price' => $item['price'] ?? 0,
                                'qty' => $newQty,
                                'unit_id' => $item['unit_id'] ?? null,
                                'unit_name' => $item['unit_name'] ?? null,
                                'unit_multiplier' => $multiplier,
                                'discount_amount' => $item['discount_amount'] ?? 0,
                                'subtotal' => $item['subtotal'] ?? 0,
                                'notes' => $item['notes'] ?? null,
                                'staff_user_id' => $staffUserId,
                            ]);

                            $product = Product::find($item['product_id'] ?? null);
                            if ($product && $product->product_type === 'RECIPE') {
                                app(IngredientInventoryService::class)->deductRecipeStock(
                                    $storeId,
                                    $product->id,
                                    (float) $baseNewQty,
                                    $sale->id,
                                    $saleItem
                                );
                            } else {
                                if ($variantId) {
                                    $variantObj = ProductVariant::find($variantId);
                                    if ($variantObj && ! $variantObj->track_stock && $variantObj->daily_quota !== null) {
                                        $variantObj->decrementDailyQuota((int) $baseNewQty);
                                    }
                                }
                                $this->issueFIFOWithBatchLog(
                                    $transactionDate,
                                    $variantId,
                                    'store',
                                    $baseNewQty,
                                    $saleItem
                                );
                            }
                        }
                    }

                    // Update Sale attributes
                    if ($isAppendOnly) {
                        $sale->refresh();
                        $totalSubtotal = (float) $sale->items()->sum('subtotal');
                        $existingDiscount = (float) ($sale->discount_total ?? 0);
                        $newGrandTotal = max(0, $totalSubtotal - $existingDiscount);

                        $updateData = [
                            'subtotal' => $totalSubtotal,
                            'grand_total' => $newGrandTotal,
                            'status' => 'hold',
                            'payment_status' => 'unpaid',
                        ];
                        if (! empty($customerName) && $customerName !== 'Umum' && $sale->customer_name === 'Umum') {
                            $updateData['customer_name'] = $customerName;
                        }
                        $sale->update($updateData);
                    } else {
                        $resolvedSaleDate = ($hasShiftFeature && $paymentMethod !== 'hold' && $sale->sale_date && $sale->sale_date->lt(Carbon::today()))
                            ? $transactionDate
                            : (! $hasShiftFeature && ! empty($rawClientDate) ? $transactionDate : $sale->sale_date);

                        $sale->update([
                            'table_number' => $cart['table_number'] ?? $sale->table_number,
                            'sale_date' => $resolvedSaleDate,
                            'member_id' => $memberId,
                            'customer_name' => $customerName,
                            'customer_phone' => $customerPhone,
                            'sales_person_id' => $cart['sales_person_id'] ?? $sale->sales_person_id,
                            'cash_register_id' => $cashRegisterId ?: $sale->cash_register_id,
                            'subtotal' => $cart['subtotal'] ?? 0,
                            'discount_total' => $cart['discount_total'] ?? 0,
                            'trans_discount' => $cart['trans_discount'] ?? ($cart['transaction_discount'] ?? 0),
                            'discount_id' => $cart['discount_id'] ?? $sale->discount_id,
                            'discount_name' => $cart['discount_name'] ?? $sale->discount_name,
                            'grand_total' => $cartTotal,
                            'points_redeemed' => $pointsRedeemed,
                            'point_discount_amount' => $pointDiscountAmount,
                            'paid_amount' => $paymentMethod === 'hold' ? 0 : $paidAmount,
                            'change_amount' => $paymentMethod === 'hold' ? 0 : ($paymentMethod === 'hutang' ? 0 : max(0, $cashAmount - $cartTotal - $tipAmount)),
                            'tip_amount' => $tipAmount,
                            'status' => $paymentMethod === 'hold' ? 'hold' : 'paid',
                            'payment_status' => $paymentMethod === 'hold' ? 'unpaid' : ($paymentMethod === 'hutang' ? 'hutang' : 'lunas'),
                            'voucher_code' => $voucherCode,
                            'voucher_discount_amount' => $voucherDiscountAmount,
                        ]);
                    }
                } else {
                    // Validasi ketersediaan menu / kuota porsi untuk order baru (FnB 86)
                    foreach ($cart['items'] ?? [] as $item) {
                        $vId = ! empty($item['variant_id']) ? (int) $item['variant_id'] : null;
                        if ($vId) {
                            $vObj = ProductVariant::find($vId);
                            if ($vObj && ! $vObj->track_stock) {
                                $mult = max(1, (int) ($item['unit_multiplier'] ?? 1));
                                $reqBase = ($item['qty'] ?? 1) * $mult;
                                if ($vObj->is_sold_out) {
                                    throw new \Exception("Menu {$vObj->variant_label} sedang habis / sold out");
                                }
                                if ($vObj->daily_quota !== null && $vObj->daily_quota < $reqBase) {
                                    throw new \Exception("Porsi {$vObj->variant_label} tidak mencukupi (sisa {$vObj->daily_quota} porsi)");
                                }
                            }
                        }
                    }

                    $sale = Sale::create([
                        'store_id' => $storeId,
                        'invoice_number' => $this->generateInvoice(),
                        'table_number' => $cart['table_number'] ?? null,
                        'sale_date' => $transactionDate,
                        'sale_type' => 'retail',
                        'customer_id' => $customerId,
                        'member_id' => $memberId,
                        'customer_name' => $customerName,
                        'customer_phone' => $customerPhone,
                        'user_id' => auth()->id(),
                        'sales_person_id' => $cart['sales_person_id'] ?? null,
                        'cash_register_id' => $cashRegisterId,
                        'subtotal' => $cart['subtotal'] ?? 0,
                        'discount_total' => $cart['discount_total'] ?? 0,
                        'trans_discount' => $cart['trans_discount'] ?? ($cart['transaction_discount'] ?? 0),
                        'discount_id' => $cart['discount_id'] ?? null,
                        'discount_name' => $cart['discount_name'] ?? null,
                        'tax_total' => 0,
                        'grand_total' => $cartTotal,
                        'points_redeemed' => $pointsRedeemed,
                        'point_discount_amount' => $pointDiscountAmount,
                        'paid_amount' => $paymentMethod === 'hold' ? 0 : $paidAmount,
                        'change_amount' => $paymentMethod === 'hold' ? 0 : ($paymentMethod === 'hutang' ? 0 : max(0, $cashAmount - $cartTotal - $tipAmount)),
                        'tip_amount' => $tipAmount,
                        'status' => $paymentMethod === 'hold' ? 'hold' : 'paid',
                        'payment_status' => $paymentMethod === 'hold' ? 'unpaid' : ($paymentMethod === 'hutang' ? 'hutang' : 'lunas'),
                        'voucher_code' => $voucherCode,
                        'voucher_discount_amount' => $voucherDiscountAmount,

                        // Farmasi Resep Dokter & Pasien
                        'doctor_name' => $cart['prescription']['doctor_name'] ?? ($cart['doctor_name'] ?? null),
                        'doctor_sip' => $cart['prescription']['doctor_sip'] ?? ($cart['doctor_sip'] ?? null),
                        'patient_name' => $cart['prescription']['patient_name'] ?? ($cart['patient_name'] ?? null),
                        'patient_age' => $cart['prescription']['patient_age'] ?? ($cart['patient_age'] ?? null),
                        'patient_gender' => $cart['prescription']['patient_gender'] ?? ($cart['patient_gender'] ?? null),
                        'patient_phone' => $cart['prescription']['patient_phone'] ?? ($cart['patient_phone'] ?? null),
                        'prescription_number' => $cart['prescription']['prescription_number'] ?? ($cart['prescription_number'] ?? null),
                        'prescription_date' => $cart['prescription']['prescription_date'] ?? ($cart['prescription_date'] ?? null),
                        'total_tuslah' => (float) ($cart['total_tuslah'] ?? 0),
                        'total_embalase' => (float) ($cart['total_embalase'] ?? 0),
                    ]);

                    // Create items for new sale
                    $items = $cart['items'] ?? [];
                    foreach ($items as $item) {
                        $staffUserId = $item['staff_user_id'] ?? null;
                        $productId = ! empty($item['product_id']) ? (int) $item['product_id'] : null;
                        if ($productId && ! Product::where('id', $productId)->exists()) {
                            $productId = null;
                        }
                        $variantId = ! empty($item['variant_id']) ? (int) $item['variant_id'] : null;
                        if ($variantId && ! ProductVariant::where('id', $variantId)->exists()) {
                            $variantId = null;
                        }

                        $product = $productId ? Product::find($productId) : null;

                        $commType = ! empty($item['commission_type']) && $item['commission_type'] !== 'none'
                            ? $item['commission_type']
                            : ($product ? $product->default_commission_type : 'none');

                        $commRate = isset($item['commission_rate']) && (float) $item['commission_rate'] > 0
                            ? (float) $item['commission_rate']
                            : ($product ? (float) $product->default_commission_rate : 0);

                        $commAmount = 0;
                        if ($staffUserId && $commType !== 'none' && $commRate > 0) {
                            if ($commType === 'percentage') {
                                $commAmount = round((($item['subtotal'] ?? 0) * ($commRate / 100)), 2);
                            } elseif ($commType === 'fixed') {
                                $commAmount = round($commRate * ($item['qty'] ?? 1), 2);
                            }
                        }

                        $multiplier = max(1, (int) ($item['unit_multiplier'] ?? 1));
                        $baseQty = ($item['qty'] ?? 0) * $multiplier;

                        $saleItem = SaleItem::create([
                            'sale_id' => $sale->id,
                            'product_id' => $productId,
                            'product_variant_id' => $variantId,
                            'sku' => $item['sku'] ?? 'SRV',
                            'product_name' => $this->resolveItemName($item, $productId, $variantId),
                            'price' => $item['price'] ?? 0,
                            'qty' => $item['qty'] ?? 0,
                            'unit_id' => $item['unit_id'] ?? null,
                            'unit_name' => $item['unit_name'] ?? null,
                            'unit_multiplier' => $multiplier,
                            'discount_amount' => $item['discount_amount'] ?? 0,
                            'subtotal' => $item['subtotal'] ?? 0,
                            'notes' => $item['notes'] ?? null,
                            'staff_user_id' => $staffUserId,
                            'staff_commission_type' => $commType,
                            'staff_commission_rate' => $commRate,
                            'staff_commission_amount' => $commAmount,

                            // Farmasi Racikan & Aturan Pakai (Signa)
                            'is_concoction' => ! empty($item['is_concoction']),
                            'concoction_name' => $item['concoction_name'] ?? null,
                            'concoction_form' => $item['concoction_form'] ?? null,
                            'dosage_instruction' => $item['dosage_instruction'] ?? null,
                            'usage_type' => $item['usage_type'] ?? 'oral',
                            'tuslah_fee' => (float) ($item['tuslah_fee'] ?? 0),
                            'embalase_fee' => (float) ($item['embalase_fee'] ?? 0),
                        ]);

                        // Jika item adalah racikan farmasi, simpan bahan-bahannya dan potong stok FEFO
                        if (! empty($item['is_concoction'])) {
                            $concoctionIngredients = $item['concoction_items'] ?? [];
                            foreach ($concoctionIngredients as $ing) {
                                $ingVariantId = ! empty($ing['variant_id']) ? (int) $ing['variant_id'] : null;
                                $ingQty = (float) ($ing['quantity'] ?? 1);
                                $ingPrice = (float) ($ing['unit_price'] ?? 0);
                                $ingSubtotal = (float) ($ing['subtotal'] ?? ($ingQty * $ingPrice));

                                SaleConcoctionItem::create([
                                    'sale_item_id' => $saleItem->id,
                                    'product_variant_id' => $ingVariantId,
                                    'product_name' => $ing['product_name'] ?? 'Bahan Obat',
                                    'dosage_per_package' => $ing['dosage_per_package'] ?? null,
                                    'quantity' => $ingQty,
                                    'unit_name' => $ing['unit_name'] ?? 'Tablet',
                                    'unit_price' => $ingPrice,
                                    'subtotal' => $ingSubtotal,
                                ]);

                                if ($ingVariantId) {
                                    $this->issueFIFOWithBatchLog(
                                        $transactionDate,
                                        $ingVariantId,
                                        'store',
                                        $ingQty,
                                        $saleItem
                                    );
                                }
                            }
                        }

                        // Auto-sync Service Order if item notes contain ticket number
                        if (! empty($item['notes']) && preg_match('/Tiket #(WO-[A-Za-z0-9\-]+)/', $item['notes'], $m)) {
                            $orderNumber = $m[1];
                            ServiceOrder::where('order_number', $orderNumber)
                                ->where('store_id', $storeId)
                                ->update([
                                    'payment_status' => 'paid',
                                    'status' => 'delivered',
                                    'sale_id' => $sale->id,
                                ]);
                        }

                        if ($staffUserId && $commAmount > 0 && $sale->status !== 'hold') {
                            StaffCommission::create([
                                'store_id' => $storeId,
                                'staff_user_id' => $staffUserId,
                                'source_type' => 'pos_sale',
                                'sale_id' => $sale->id,
                                'sale_item_id' => $saleItem->id,
                                'item_name' => $saleItem->product_name,
                                'item_price' => $saleItem->subtotal,
                                'commission_type' => $commType,
                                'commission_rate' => $commRate,
                                'commission_amount' => $commAmount,
                                'status' => 'pending',
                            ]);
                        }

                        if (($product && $product->product_type === 'SERVICE') || (isset($item['product_type']) && $item['product_type'] === 'SERVICE')) {
                            // Layanan / Jasa non-stok
                        } elseif (! empty($item['is_concoction'])) {
                            // Stok bahan racikan sudah dipotong di atas via FEFO
                        } elseif ($product && $product->product_type === 'RECIPE') {
                            app(IngredientInventoryService::class)->deductRecipeStock(
                                $storeId,
                                $product->id,
                                (float) $baseQty,
                                $sale->id,
                                $saleItem
                            );
                        } elseif ($variantId) {
                            $variantObj = ProductVariant::find($variantId);
                            if ($variantObj && ! $variantObj->track_stock && $variantObj->daily_quota !== null) {
                                $variantObj->decrementDailyQuota((int) $baseQty);
                            }
                            $this->issueFIFOWithBatchLog(
                                $transactionDate,
                                $variantId,
                                'store',
                                $baseQty,
                                $saleItem
                            );
                        }
                    }
                }

                if ($voucherRedemption) {
                    $voucherRedemption->update([
                        'is_used' => true,
                        'used_at' => now(),
                        'sale_id' => $sale->id,
                    ]);
                }

                if ($paymentMethod !== 'hold') {
                    if ($cashAmount > 0) {
                        CashTransaction::create([
                            'store_id' => $storeId,
                            'ref_type' => 'SalePos',
                            'ref_id' => $sale->id,
                            'transaction_type' => 'sale',
                            'payment_method' => 'cash',
                            'account_code' => 0,
                            'amount' => min($cashAmount, $cartTotal),
                            'direction' => 'in',
                            'transaction_date' => $transactionDate,
                            'user_id' => auth()->id(),
                            'cash_register_id' => $cashRegisterId,
                            'notes' => 'POS Mobile (Cash) #'.$sale->invoice_number,
                        ]);
                    }

                    if ($transferAmount > 0) {
                        CashTransaction::create([
                            'store_id' => $storeId,
                            'ref_type' => 'SalePos',
                            'ref_id' => $sale->id,
                            'transaction_type' => 'sale',
                            'payment_method' => 'transfer',
                            'account_code' => $akunBank,
                            'amount' => min($transferAmount, $cartTotal),
                            'direction' => 'in',
                            'transaction_date' => $transactionDate,
                            'user_id' => auth()->id(),
                            'cash_register_id' => $cashRegisterId,
                            'notes' => 'POS Mobile (Transfer) #'.$sale->invoice_number,
                            'bukti_bayar' => $buktiBayarPath,
                        ]);
                    }

                    if ($tipAmount > 0) {
                        $tipPaymentMethod = ($paymentMethod === 'transfer') ? 'transfer' : 'cash';
                        $tipAccountCode = ($paymentMethod === 'transfer') ? $akunBank : 0;

                        CashTransaction::create([
                            'store_id' => $storeId,
                            'ref_type' => 'SalePos',
                            'ref_id' => $sale->id,
                            'transaction_type' => 'tip',
                            'payment_method' => $tipPaymentMethod,
                            'account_code' => $tipAccountCode,
                            'amount' => $tipAmount,
                            'direction' => 'in',
                            'transaction_date' => $transactionDate,
                            'user_id' => auth()->id(),
                            'cash_register_id' => $cashRegisterId,
                            'notes' => 'Tip POS Mobile #'.$sale->invoice_number,
                        ]);
                    }
                }

                // Process loyalty points inside the transaction
                if ($memberId) {
                    $loyaltyService = app(LoyaltyPointService::class);
                    $memberObj = Member::find($memberId);
                    if ($pointsRedeemed > 0 && $memberObj) {
                        $loyaltyService->debitPointsForRedemption($memberObj, $pointsRedeemed, $sale);
                    }
                    $loyaltyService->creditPointsForSale($sale);
                }

                return $sale;
            });

            // Kirim push notifikasi ke perangkat tenant jika ada pesanan miliknya.
            // Jangan kirim notifikasi pesanan baru jika ini adalah pelunasan tagihan hold yang sudah ada (bukan pesanan baru).
            $isSettlingExistingHold = ! empty($existingSaleId) && $paymentMethod !== 'hold' && empty($isAppendOnly);
            if (! $isSettlingExistingHold) {
                try {
                    app(TenantNotificationService::class)->notifyTenantsForSale($sale);
                } catch (\Throwable $e) {
                    \Log::error('Tenant notification error on mobile checkout: '.$e->getMessage());
                }
            } else {
                \Log::info("Tenant notification SKIPPED for Sale #{$sale->id} ({$sale->invoice_number}) - Meja {$sale->table_number} (Pelunasan pembayaran, bukan pesanan baru).");
            }

            return response()->json([
                'message' => ($isAppendOnly ?? false) ? "Pesanan tambahan berhasil digabungkan ke Meja {$sale->table_number}" : 'Transaksi berhasil',
                'invoice' => $sale->invoice_number,
                'sale_id' => (int) $sale->id,
                'change' => (float) ($sale->change_amount ?? 0),
                'is_appended' => (bool) ($isAppendOnly ?? false),
            ]);
        } catch (\Exception $e) {
            // Clean up uploaded file if transaction failed
            if ($buktiBayarPath) {
                \Storage::disk('public')->delete($buktiBayarPath);
            }

            return response()->json([
                'success' => false,
                'message' => 'Transaksi gagal: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * API: Get active bills (hold orders) for FnB/Café.
     * GET /api/pos/sales/active-bills?store_id=N
     */
    public function apiActiveBills(Request $request)
    {
        $storeId = $request->integer('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sales = Sale::with(['items.variant.product', 'items.fnbDetail'])
            ->where('store_id', $storeId)
            ->where('status', 'hold')
            ->where(function ($query) {
                $query->where('invoice_number', 'not like', 'QR-%')
                    ->orWhereNotNull('user_id');
            })
            ->orderBy('sale_date', 'desc')
            ->get();

        $data = $sales->map(function ($sale) {
            // Urutkan item berdasarkan created_at/id untuk menghitung putaran pesanan (rounds)
            $itemsSorted = $sale->items->sortBy(function ($item) {
                return $item->created_at ? $item->created_at->timestamp : $item->id;
            })->values();

            // Kelompokkan item ke dalam round berdasarkan klaster created_at (selisih <= 10 detik = round yang sama)
            $rounds = [];
            foreach ($itemsSorted as $it) {
                $t = $it->created_at ? $it->created_at->timestamp : 0;
                $foundRound = null;
                foreach ($rounds as $rIdx => $rTime) {
                    if (abs($t - $rTime) <= 10) {
                        $foundRound = $rIdx + 1;
                        break;
                    }
                }
                if (! $foundRound) {
                    $rounds[] = $t;
                    $foundRound = count($rounds);
                }
                $it->round_number = $foundRound;
                $it->is_addition = ($foundRound > 1);
            }

            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'table_number' => $sale->table_number,
                'sale_date' => $sale->sale_date->format('Y-m-d H:i:s'),
                'created_at' => ($sale->created_at ?? $sale->sale_date)->toIso8601String(),
                'customer_name' => $sale->customer_name,
                'customer_phone' => $sale->customer_phone,
                'subtotal' => (float) $sale->subtotal,
                'discount_total' => (float) $sale->discount_total,
                'trans_discount' => (float) $sale->trans_discount,
                'grand_total' => (float) $sale->grand_total,
                'status' => $sale->status,
                'items' => $itemsSorted->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'sale_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'variant_id' => $item->product_variant_id,
                        'sku' => $item->sku,
                        'name' => $item->product_name,
                        'price' => (float) $item->price,
                        'qty' => (int) $item->qty,
                        'initial_qty' => (int) $item->qty,
                        'kitchen_printed_qty' => (int) ($item->kitchen_printed_qty ?? 0),
                        'kds_status' => $item->kds_status ?? 'pending',
                        'notes' => $item->notes ?? '',
                        'discount_amount' => (float) $item->discount_amount,
                        'subtotal' => (float) $item->subtotal,
                        // Satuan ikut dikirim supaya qty tidak dibaca sebagai satuan
                        // basis saat bill dibuka ulang (restore/split). Tanpa ini,
                        // checkout mengirim unit_multiplier=1 untuk item multi-satuan
                        // sehingga stok justru dikembalikan (under-deduct).
                        'unit_id' => $item->unit_id,
                        'unit_name' => $item->unit_name,
                        'unit_multiplier' => (int) ($item->unit_multiplier ?: 1),
                        'track_stock' => (bool) ($item->variant?->track_stock ?? true),
                        'image_url' => $item->variant?->image_url,
                        'created_at' => $item->created_at ? $item->created_at->format('H:i') : null,
                        'is_addition' => (bool) ($item->is_addition ?? false),
                        'round_number' => (int) ($item->round_number ?? 1),
                    ];
                })->values()->toArray(),
            ];
        });

        return response()->json(['data' => $data]);
    }

    /**
     * API: Get pending self-service orders for FnB/Café.
     * GET /api/pos/self-service/pending?store_id=N
     */
    public function apiPendingSelfService(Request $request)
    {
        $storeId = $request->integer('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sales = Sale::with(['items.variant.product', 'items.fnbDetail'])
            ->where('store_id', $storeId)
            ->where('status', 'hold')
            ->where('invoice_number', 'like', 'QR-%')
            ->whereNull('user_id')
            ->orderBy('created_at', 'desc')
            ->get();

        $data = $sales->map(function ($sale) {
            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'table_number' => $sale->table_number,
                'sale_date' => $sale->sale_date->format('Y-m-d H:i:s'),
                'customer_name' => $sale->customer_name,
                'customer_phone' => $sale->customer_phone,
                'subtotal' => (float) $sale->subtotal,
                'discount_total' => (float) $sale->discount_total,
                'trans_discount' => (float) $sale->trans_discount,
                'grand_total' => (float) $sale->grand_total,
                'status' => $sale->status,
                'items' => $sale->items->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'variant_id' => $item->product_variant_id,
                        'sku' => $item->sku,
                        'name' => $item->product_name,
                        'price' => (float) $item->price,
                        'qty' => (int) $item->qty,
                        'discount_amount' => (float) $item->discount_amount,
                        'subtotal' => (float) $item->subtotal,
                        'track_stock' => (bool) ($item->variant?->track_stock ?? true),
                        'image_url' => $item->variant?->image_url,
                    ];
                }),
            ];
        });

        return response()->json(['data' => $data]);
    }

    /**
     * API: Change table number for a hold order.
     * POST /api/pos/sales/{id}/change-table
     */
    public function apiChangeTable(Request $request, int $id)
    {
        $request->validate([
            'table_number' => 'required|string',
        ]);

        $sale = Sale::findOrFail($id);

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $sale->store_id)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        if ($sale->status !== 'hold') {
            return response()->json(['message' => 'Hanya pesanan yang ditangguhkan (hold) yang dapat diubah mejanya'], 422);
        }

        $sale->update([
            'table_number' => $request->table_number,
        ]);

        return response()->json([
            'message' => 'Meja berhasil diubah',
            'data' => [
                'id' => $sale->id,
                'table_number' => $sale->table_number,
            ],
        ]);
    }

    /**
     * API: Merge two hold bills.
     * POST /api/pos/sales/merge-bills
     */
    public function apiMergeBills(Request $request)
    {
        $request->validate([
            'store_id' => 'required|integer',
            'source_sale_id' => 'required|integer',
            'target_sale_id' => 'required|integer',
        ]);

        $storeId = $request->integer('store_id');
        $sourceSaleId = $request->integer('source_sale_id');
        $targetSaleId = $request->integer('target_sale_id');

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        try {
            DB::transaction(function () use ($storeId, $sourceSaleId, $targetSaleId) {
                $sourceSale = Sale::with('items.batches')
                    ->where('store_id', $storeId)
                    ->findOrFail($sourceSaleId);

                $targetSale = Sale::with('items.batches')
                    ->where('store_id', $storeId)
                    ->findOrFail($targetSaleId);

                if ($sourceSale->status !== 'hold' || $targetSale->status !== 'hold') {
                    throw new \Exception('Hanya pesanan berstatus hold yang dapat digabungkan');
                }

                foreach ($sourceSale->items as $sourceItem) {
                    $targetItem = $targetSale->items
                        ->where('product_variant_id', $sourceItem->product_variant_id)
                        ->first();

                    if ($targetItem) {
                        // Merge quantities and subtotals
                        $targetItem->qty += $sourceItem->qty;
                        $targetItem->discount_amount += $sourceItem->discount_amount;
                        $targetItem->subtotal += $sourceItem->subtotal;
                        $targetItem->save();

                        // Link stock batch details to the target sale item
                        SaleItemBatch::where('sale_item_id', $sourceItem->id)
                            ->update(['sale_item_id' => $targetItem->id]);

                        $sourceItem->delete();
                    } else {
                        // Just update the sale_id to the target sale
                        $sourceItem->update([
                            'sale_id' => $targetSale->id,
                        ]);
                    }
                }

                // Recalculate target sale totals.
                // `subtotal` = sum(item.subtotal) dan item.subtotal sudah NET dari
                // diskon per-item, jadi grand_total cukup mengurangi diskon transaksi
                // (`discount_total`, nilai rupiah resolved) — bukan dikurangi lagi
                // dengan sum(discount_amount) (dulu double-count).
                //
                // Diskon transaksi bill SUMBER juga dijumlahkan ke bill TARGET
                // (Pendekatan A) supaya grand_total tetap benar setelah merge.
                $targetSale->load('items');
                $subtotal = $targetSale->items->sum('subtotal');

                $mergedDiscount = (float) ($targetSale->discount_total ?? 0)
                                + (float) ($sourceSale->discount_total ?? 0);
                $grandTotal = max(0, $subtotal - $mergedDiscount);

                $targetSale->update([
                    'subtotal' => $subtotal,
                    'discount_total' => $mergedDiscount,
                    'trans_discount' => $mergedDiscount, // sync agar apiActiveBills konsisten
                    'grand_total' => $grandTotal,
                ]);

                // Delete source sale
                $sourceSale->delete();

                // Cache relasi merge agar jika klien/kasir masih mengirim ID bill sumber,
                // server otomatis mengarahkan ke targetSaleId tanpa error ModelNotFound
                Cache::put("merged_sale_{$storeId}_{$sourceSaleId}", $targetSaleId, now()->addHours(24));
            });

            $targetSale = Sale::with(['items.variant.product', 'items.fnbDetail'])->find($targetSaleId);
            $targetData = null;
            if ($targetSale) {
                $targetItemsSorted = $targetSale->items->sortBy(function ($item) {
                    return $item->created_at ? $item->created_at->timestamp : $item->id;
                })->values();

                $targetRounds = [];
                foreach ($targetItemsSorted as $it) {
                    $t = $it->created_at ? $it->created_at->timestamp : 0;
                    $foundRound = null;
                    foreach ($targetRounds as $rIdx => $rTime) {
                        if (abs($t - $rTime) <= 10) {
                            $foundRound = $rIdx + 1;
                            break;
                        }
                    }
                    if (! $foundRound) {
                        $targetRounds[] = $t;
                        $foundRound = count($targetRounds);
                    }
                    $it->round_number = $foundRound;
                    $it->is_addition = ($foundRound > 1);
                }

                $targetData = [
                    'id' => $targetSale->id,
                    'invoice_number' => $targetSale->invoice_number,
                    'table_number' => $targetSale->table_number,
                    'sale_date' => $targetSale->sale_date ? $targetSale->sale_date->format('Y-m-d H:i:s') : null,
                    'customer_name' => $targetSale->customer_name,
                    'customer_phone' => $targetSale->customer_phone,
                    'subtotal' => (float) $targetSale->subtotal,
                    'discount_total' => (float) $targetSale->discount_total,
                    'trans_discount' => (float) $targetSale->trans_discount,
                    'grand_total' => (float) $targetSale->grand_total,
                    'status' => $targetSale->status,
                    'items' => $targetItemsSorted->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'sale_item_id' => $item->id,
                            'product_id' => $item->product_id,
                            'variant_id' => $item->product_variant_id,
                            'sku' => $item->sku,
                            'name' => $item->product_name,
                            'price' => (float) $item->price,
                            'qty' => (int) $item->qty,
                            'initial_qty' => (int) $item->qty,
                            'kitchen_printed_qty' => (int) ($item->kitchen_printed_qty ?? 0),
                            'kds_status' => $item->kds_status ?? 'pending',
                            'notes' => $item->notes ?? '',
                            'discount_amount' => (float) $item->discount_amount,
                            'subtotal' => (float) $item->subtotal,
                            'unit_id' => $item->unit_id,
                            'unit_name' => $item->unit_name,
                            'unit_multiplier' => (int) ($item->unit_multiplier ?: 1),
                            'track_stock' => (bool) ($item->variant?->track_stock ?? true),
                            'image_url' => $item->variant?->image_url,
                            'created_at' => $item->created_at ? $item->created_at->format('H:i') : null,
                            'is_addition' => (bool) ($item->is_addition ?? false),
                            'round_number' => (int) ($item->round_number ?? 1),
                        ];
                    })->values()->toArray(),
                ];
            }

            return response()->json([
                'message' => 'Bill berhasil digabungkan',
                'target_sale_id' => $targetSaleId,
                'data' => $targetData,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal menggabungkan bill: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * API: Split a hold bill — pindahkan sebagian item (boleh sebagian qty)
     * ke bill hold baru, supaya satu pelanggan bisa membayar item miliknya saja.
     * POST /api/pos/sales/{id}/split
     *
     * Body: { store_id, customer_name?, items: [{ variant_id, qty }] }
     * `qty` = berapa unit dari varian tersebut yang pindah ke bill baru.
     */
    public function apiSplitBill(Request $request, int $id)
    {
        $request->validate([
            'store_id' => 'required|integer',
            'items' => 'required|array|min:1',
            'items.*.variant_id' => 'required|integer',
            'items.*.qty' => 'required|integer|min:1',
            'target_table_number' => 'nullable|string',
            'table_number' => 'nullable|string',
            'customer_name' => 'nullable|string',
        ]);

        $storeId = $request->integer('store_id');

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        try {
            $splitResult = DB::transaction(function () use ($request, $storeId, $id) {
                $sourceSale = Sale::with('items.batches')
                    ->where('store_id', $storeId)
                    ->findOrFail($id);

                if ($sourceSale->status !== 'hold') {
                    throw new \Exception('Hanya pesanan berstatus hold yang dapat dipisah');
                }

                // Item aktif (belum void) dikelompokkan per varian
                $activeItems = $sourceSale->items
                    ->where('status', 'sold')
                    ->groupBy('product_variant_id');

                // Validasi qty yang diminta terhadap qty yang tersedia
                $requested = [];
                foreach ($request->input('items') as $req) {
                    $variantId = (int) $req['variant_id'];
                    $qty = (int) $req['qty'];

                    $group = $activeItems->get($variantId);
                    if (! $group || $group->isEmpty()) {
                        throw new \Exception("Item varian #{$variantId} tidak ditemukan pada bill ini");
                    }

                    $available = (int) $group->sum('qty');
                    $requested[$variantId] = ($requested[$variantId] ?? 0) + $qty;

                    if ($requested[$variantId] > $available) {
                        throw new \Exception(
                            "Qty yang dipisah ({$requested[$variantId]}) melebihi qty tersedia ({$available})"
                        );
                    }
                }

                $originalSubtotal = (float) $sourceSale->items->where('status', 'sold')->sum('subtotal');

                $targetTable = trim((string) ($request->input('target_table_number') ?: ($request->input('table_number') ?: '')));
                if ($targetTable === '') {
                    $targetTable = $sourceSale->table_number;
                }

                // ── 1. Bill hold baru untuk bagian yang dipisah ───────────────
                $newSale = Sale::create([
                    'store_id' => $storeId,
                    'invoice_number' => $this->generateInvoice(),
                    'table_number' => $targetTable,
                    'sale_date' => now(),
                    'sale_type' => $sourceSale->sale_type,
                    'customer_name' => $request->input('customer_name') ?: ($sourceSale->customer_name ?: 'Umum'),
                    'customer_phone' => $sourceSale->customer_phone,
                    'user_id' => auth()->id(),
                    'sales_person_id' => $sourceSale->sales_person_id,
                    'cash_register_id' => $sourceSale->cash_register_id,
                    'subtotal' => 0,
                    'discount_total' => 0,
                    'trans_discount' => 0,
                    'tax_total' => 0,
                    'grand_total' => 0,
                    'paid_amount' => 0,
                    'change_amount' => 0,
                    'status' => 'hold',
                    'payment_status' => 'unpaid',
                ]);

                // ── 2. Pindahkan item (utuh atau sebagian qty) ────────────────
                foreach ($requested as $variantId => $qtyToMove) {
                    $remaining = $qtyToMove;

                    foreach ($activeItems->get($variantId) as $srcItem) {
                        if ($remaining <= 0) {
                            break;
                        }

                        if ($srcItem->qty <= $remaining) {
                            // Baris pindah utuh — batch tetap menunjuk item ini
                            $remaining -= $srcItem->qty;
                            $srcItem->update(['sale_id' => $newSale->id]);

                            continue;
                        }

                        // Pecah qty: perkecil baris sumber, buat baris baru di bill baru
                        $origQty = $srcItem->qty;
                        $pricePerUnit = $origQty > 0 ? ($srcItem->subtotal / $origQty) : $srcItem->price;
                        $discountPerUnit = $origQty > 0 ? ($srcItem->discount_amount / $origQty) : 0;
                        $newQty = $origQty - $remaining;

                        $srcItem->update([
                            'qty' => $newQty,
                            'subtotal' => round($pricePerUnit * $newQty),
                            'discount_amount' => round($discountPerUnit * $newQty),
                        ]);

                        $newItem = SaleItem::create([
                            'sale_id' => $newSale->id,
                            'product_id' => $srcItem->product_id,
                            'product_variant_id' => $srcItem->product_variant_id,
                            'sku' => $srcItem->sku,
                            'product_name' => $srcItem->product_name,
                            'price' => $srcItem->price,
                            'qty' => $remaining,
                            'unit_id' => $srcItem->unit_id,
                            'unit_name' => $srcItem->unit_name,
                            'unit_multiplier' => $srcItem->unit_multiplier,
                            'discount_amount' => round($discountPerUnit * $remaining),
                            'subtotal' => round($pricePerUnit * $remaining),
                            'notes' => $srcItem->notes,
                            'staff_user_id' => $srcItem->staff_user_id,
                            'staff_commission_type' => $srcItem->staff_commission_type,
                            'staff_commission_rate' => $srcItem->staff_commission_rate,
                            'staff_commission_amount' => $srcItem->staff_commission_amount,
                            'is_concoction' => $srcItem->is_concoction,
                            'concoction_name' => $srcItem->concoction_name,
                            'concoction_form' => $srcItem->concoction_form,
                            'dosage_instruction' => $srcItem->dosage_instruction,
                            'usage_type' => $srcItem->usage_type,
                            'tuslah_fee' => $srcItem->tuslah_fee,
                            'embalase_fee' => $srcItem->embalase_fee,
                        ]);

                        // Pindahkan record batch stok sejumlah qty yang dipisah
                        $this->splitBatches($srcItem, $newItem, $remaining);

                        $remaining = 0;
                    }
                }

                // ── 3. Hitung ulang kedua bill ────────────────────────────────
                $newSale->load('items');
                $newItems = $newSale->items->where('status', 'sold');
                $newSubtotal = (float) $newItems->sum('subtotal');

                $origTransDiscount = (float) $sourceSale->discount_total;
                $newTransDiscount = $originalSubtotal > 0
                    ? round($origTransDiscount * ($newSubtotal / $originalSubtotal))
                    : 0;

                $newSale->update([
                    'subtotal' => $newSubtotal,
                    'discount_total' => $newTransDiscount,
                    'trans_discount' => $newTransDiscount,
                    'grand_total' => $newSubtotal - $newTransDiscount,
                ]);

                $sourceSale->refresh();
                $sourceSale->load('items');
                $srcItems = $sourceSale->items->where('status', 'sold');
                $srcSubtotal = (float) $srcItems->sum('subtotal');
                $srcTransDiscount = max(0, $origTransDiscount - $newTransDiscount);

                if ($srcItems->isEmpty()) {
                    // Seluruh item pindah — bill sumber tidak diperlukan lagi
                    $sourceSale->delete();
                } else {
                    $sourceSale->update([
                        'subtotal' => $srcSubtotal,
                        'discount_total' => $srcTransDiscount,
                        'trans_discount' => $srcTransDiscount,
                        'grand_total' => $srcSubtotal - $srcTransDiscount,
                    ]);
                }

                return [
                    'new_sale_id' => $newSale->id,
                    'table_number' => $targetTable,
                ];
            });

            return response()->json([
                'message' => 'Bill berhasil dipisah',
                'data' => $splitResult,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal memisah bill: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * API: List sales for the authenticated user and given store (mobile).
     * GET /api/pos/sales?store_id=N&from=YYYY-MM-DD&to=YYYY-MM-DD&page=N&per_page=20
     * Default: last 30 days when no date filter is provided.
     */
    public function apiSales(Request $request)
    {
        $storeId = $request->integer('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        // Pastikan user memiliki akses ke store ini
        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        // Parse & validasi tanggal — default 30 hari terakhir
        try {
            $from = $request->from
                ? Carbon::createFromFormat('Y-m-d', $request->from)->startOfDay()
                : now()->subDays(30)->startOfDay();

            $to = $request->to
                ? Carbon::createFromFormat('Y-m-d', $request->to)->endOfDay()
                : now()->endOfDay();
        } catch (\Exception) {
            return response()->json(['message' => 'Format tanggal tidak valid (YYYY-MM-DD)'], 422);
        }

        if ($from->gt($to)) {
            return response()->json(['message' => 'Tanggal awal tidak boleh melebihi tanggal akhir'], 422);
        }

        $perPage = min((int) $request->query('per_page', 20), 100);

        $customerSearch = trim((string) $request->query('customer_name', ''));
        $paymentStatusFilter = $request->query('payment_status'); // 'lunas' | 'hutang' | null

        Log::alert('API Sales request', [
            'user_id' => auth()->id(),
            'store_id' => $storeId,
            'from' => $from->toDateTimeString(),
            'to' => $to->toDateTimeString(),
            'customer_search' => $customerSearch,
            'payment_status_filter' => $paymentStatusFilter,
        ]);

        $user = auth()->user();
        $user->loadMissing('roles.roles');
        $isAdmin = $user->roles->contains(function ($ru) {
            return $ru->roles && $ru->roles->role_type === 'ADMIN';
        });

        $paginated = Sale::with('payments')
            ->withCount('items')
            ->where('store_id', $storeId)
            ->when(! $isAdmin, function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })
            ->whereNull('ref_sale_id')
            ->whereBetween('sale_date', [$from, $to])
            ->when($customerSearch !== '', function ($q) use ($customerSearch) {
                // Cari di nama pelanggan, nomor telepon, no_invoice, atau nomor/nama meja
                $q->where(function ($q2) use ($customerSearch) {
                    $q2->where('customer_name', 'LIKE', "%{$customerSearch}%")
                        ->orWhere('customer_phone', 'LIKE', "%{$customerSearch}%")
                        ->orWhere('invoice_number', 'LIKE', "%{$customerSearch}%")
                        ->orWhere('table_number', 'LIKE', "%{$customerSearch}%");
                });
            })
            ->when($paymentStatusFilter, function ($q) use ($paymentStatusFilter) {
                if ($paymentStatusFilter === 'hold') {
                    $q->where('status', 'hold');
                } else {
                    $q->where('payment_status', $paymentStatusFilter);
                }
            })
            ->orderByDesc('sale_date')
            ->paginate($perPage);

        $data = $paginated->getCollection()->map(function ($sale) {
            $paymentMethods = $sale->payments
                ->pluck('payment_method')
                ->unique()
                ->values();

            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'sale_date' => $sale->sale_date->format('Y-m-d H:i:s'),
                'customer_name' => $sale->customer_name,
                'grand_total' => (float) $sale->grand_total,
                'paid_amount' => (float) $sale->paid_amount,
                'change_amount' => (float) $sale->change_amount,
                'tip_amount' => (float) ($sale->tip_amount ?? 0),
                'status' => $sale->status,
                'payment_status' => $sale->payment_status,
                'payment_methods' => $paymentMethods,
                'items_count' => $sale->items_count,
            ];
        });

        Log::info('API Sales fetched', [
            'user_id' => auth()->id(),
            'store_id' => $storeId,
            'from' => $from->toDateTimeString(),
            'to' => $to->toDateTimeString(),
            'result_count' => count($data),
        ]);

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
        ]);
    }

    /**
     * API: Sale detail with items and payment breakdown (mobile).
     * GET /api/pos/sales/{id}?store_id=N
     */
    /**
     * GET /api/pos/sales/{id}/receipt?store_id=N
     *
     * Hasilkan Android Intent URI untuk dicetak via RawBT.
     * Response: { paper, intent_uri }
     */
    public function apiReceipt(Request $request, int $id)
    {
        $storeId = $request->integer('store_id');
        $isChecklist = $request->boolean('checklist');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::with([
            'items.product.category.printer',
            'items.variant.product.category.printer',
            'items.product.tenant.printer',
            'items.variant.product.tenant.printer',
            'items.fnbDetail',
            'cashier',
        ])
            ->where('store_id', $storeId)
            ->findOrFail($id);

        $store = Store::findOrFail($storeId);
        $paper = $request->input('paper') ?: ($store->printer_type ?? '80mm');

        if (! in_array($paper, ['58mm', '80mm'])) {
            $paper = '80mm';
        }

        $station = $request->input('station'); // 'kitchen', 'bar', 'tenant_sate', etc.

        $isMultiPrinter = (bool) ($store->addon_multi_printer);

        if ($isChecklist) {
            $filteredItems = $sale->items
                ->filter(fn ($i) => ! in_array($i->status, ['voided', 'exchanged_out']))
                ->filter(function ($item) use ($station, $isMultiPrinter) {
                    $tenant = $item->product?->tenant ?: $item->variant?->product?->tenant;
                    $cat = $item->product?->category ?: $item->variant?->product?->category;
                    // Prioritas 1: Printer Tenant, Prioritas 2: Printer Kategori, Prioritas 3: Station Kategori
                    $itemStation = $tenant?->printer?->code ?: ($cat?->printer?->code ?: $cat?->station);

                    // Jika toko mengaktifkan multi-printer, hormati opsi "-- Tidak dicetak --" (jika null jangan dicetak)
                    if ($isMultiPrinter) {
                        if (! $itemStation) {
                            return false;
                        }
                    } else {
                        $itemStation = $itemStation ?: 'kitchen';
                    }

                    if (! $station || $station === 'all') {
                        return true;
                    }

                    return strtolower($itemStation) === strtolower($station);
                });

            $isReprint = $request->boolean('reprint');

            $items = $filteredItems
                ->map(function ($item) use ($isReprint) {
                    $unprinted = $item->qty - $item->kitchen_printed_qty;
                    if ($unprinted <= 0 && ! $isReprint) {
                        return null;
                    }
                    $printQty = ($unprinted > 0) ? $unprinted : $item->qty;

                    return [
                        'name' => $item->display_name,
                        'sku' => $item->sku,
                        'qty' => $printQty,
                        'price' => round($item->price),
                        'notes' => $item->notes,
                    ];
                })
                ->filter()
                ->values()
                ->toArray();

            if (empty($items)) {
                return response()->json(['message' => 'Semua item untuk stasiun ini sudah dicetak'], 400);
            }

            // Tentukan Judul Tiket Berdasarkan Stasiun
            if ($station === 'bar') {
                $checklistTitle = 'ORDER BAR / MINUMAN';
            } elseif ($station === 'kitchen') {
                $checklistTitle = 'ORDER DAPUR / MAKANAN';
            } elseif ($station) {
                $checklistTitle = 'ORDER: '.strtoupper(str_replace('_', ' ', $station));
            } else {
                $checklistTitle = 'ORDER KITCHEN / KDS';
            }

            $triggerBuzzer = $station
                ? (in_array(strtolower($station), ['kitchen', 'dapur']) || str_contains(strtolower($station), 'sate') || str_contains(strtolower($station), 'tenant'))
                : true;
        } else {
            $items = $sale->items
                ->filter(fn ($i) => ! in_array($i->status, ['voided', 'exchanged_out']))
                ->groupBy(function ($item) {
                    $variantKey = $item->product_variant_id ?? ('null_'.$item->id);
                    $notesKey = trim((string) $item->notes);

                    return $variantKey.'||'.$notesKey;
                })
                ->map(function ($group) {
                    $first = $group->first();
                    $notes = $group->pluck('notes')->filter()->map(fn ($n) => trim($n))->filter()->unique()->implode(', ');

                    return [
                        'name' => $first->display_name,
                        'sku' => $first->sku,
                        'qty' => $group->sum('qty'),
                        'price' => round($first->price),
                        'discount_amount' => round($group->sum('discount_amount')),
                        'subtotal' => round($group->sum('subtotal')),
                        'notes' => $notes !== '' ? $notes : null,
                    ];
                })->values()->toArray();

            $checklistTitle = 'ORDER KITCHEN / KDS';
            $triggerBuzzer = false;
        }

        $grossSubtotal = collect($items)->sum(fn ($i) => ($i['qty'] ?? 0) * ($i['price'] ?? 0));
        if ($grossSubtotal <= 0) {
            $grossSubtotal = round($sale->subtotal + ($sale->discount_total ?? 0));
        }

        $openDrawer = $request->has('open_drawer')
            ? $request->boolean('open_drawer')
            : (strtoupper($sale->status) !== 'HOLD');

        $data = [
            'is_checklist' => $isChecklist,
            'checklist_title' => $checklistTitle,
            'trigger_buzzer' => $triggerBuzzer,
            'open_drawer' => $openDrawer,
            'store' => [
                'name' => $store->name ?? 'RimsPos',
                'address' => $store->address,
                'city' => $store->city,
                'phone' => $store->phone,
                'receipt_header' => $store->receipt_header,
                'receipt_footer' => $store->receipt_footer,
                'logo' => $store->logo,
                'show_receipt_logo' => (bool) ($store->show_receipt_logo ?? false),
                'qris_image' => $store->qris_image,
            ],
            'transaction' => [
                'invoice' => $sale->invoice_number,
                'date' => $sale->sale_date->format('d-m-Y H:i'),
                'cashier' => $sale->cashier?->name ?? 'Admin',
                'customer' => $sale->customer_name ?? 'Umum',
                'status' => strtoupper($sale->status),
                'payment_status' => strtoupper($sale->payment_status),
                'table_number' => $sale->table_number,
            ],
            'items' => $items,
            'summary' => [
                'subtotal' => $grossSubtotal,
                'discount' => round(($sale->discount_total ?? 0) + ($sale->trans_discount ?? 0)),
                'item_discount' => round($sale->discount_total ?? 0),
                'trans_discount' => round($sale->trans_discount ?? 0),
                'discount_name' => $sale->discount_name,
                'total' => round($sale->grand_total),
                'paid' => round($sale->paid_amount),
                'change' => round($sale->change_amount),
                'tip' => round($sale->tip_amount ?? 0),
                'payment_status' => $sale->payment_status,
                'remaining_debt' => round($sale->grand_total - $sale->paid_amount),
                'voucher_code' => $sale->voucher_code,
                'voucher_discount_amount' => round($sale->voucher_discount_amount ?? 0),
                'points_redeemed' => (int) ($sale->points_redeemed ?? 0),
                'point_discount_amount' => round($sale->point_discount_amount ?? 0),
            ],
        ];

        $service = new EscPosReceiptService($paper);
        $base64 = $service->base64($data);

        return response()->json([
            'paper' => $paper,
            'base64' => $base64,
        ]);
    }

    /**
     * POST /api/pos/sales/{id}/mark-kitchen-printed
     *
     * Tandai item dapur/stasiun tertentu telah dicetak.
     */
    public function apiMarkKitchenPrinted(Request $request, int $id)
    {
        $storeId = $request->integer('store_id');
        $station = $request->input('station'); // e.g. 'kitchen', 'bar', 'tenant_sate'

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::with([
            'items.product.category.printer',
            'items.variant.product.category.printer',
            'items.product.tenant.printer',
            'items.variant.product.tenant.printer',
            'items.fnbDetail',
        ])->where('store_id', $storeId)->findOrFail($id);

        $store = Store::find($storeId);
        $isMultiPrinter = (bool) ($store?->addon_multi_printer);

        DB::transaction(function () use ($sale, $station, $isMultiPrinter) {
            foreach ($sale->items as $item) {
                $tenant = $item->product?->tenant ?: $item->variant?->product?->tenant;
                $cat = $item->product?->category ?: $item->variant?->product?->category;
                $itemStation = $tenant?->printer?->code ?: ($cat?->printer?->code ?: $cat?->station);

                if ($isMultiPrinter) {
                    if (! $itemStation) {
                        continue;
                    }
                } else {
                    $itemStation = $itemStation ?: 'kitchen';
                }

                if (! $station || $station === 'all') {
                    if ($item->kitchen_printed_qty < $item->qty) {
                        $item->update(['kitchen_printed_qty' => $item->qty]);
                    }
                } else {
                    if (strtolower($itemStation) === strtolower($station)) {
                        if ($item->kitchen_printed_qty < $item->qty) {
                            $item->update(['kitchen_printed_qty' => $item->qty]);
                        }
                    }
                }
            }

            // Update timestamp stasiun
            $now = now();
            if ($station === 'kitchen' || ! $station || $station === 'all') {
                $sale->kitchen_printed_at = $now;
            }
            if ($station === 'bar' || ! $station || $station === 'all') {
                $sale->bar_printed_at = $now;
            }

            $log = $sale->printed_stations_log ?? [];
            $targetStation = $station ?: 'all';
            $log[$targetStation] = $now->toDateTimeString();
            $sale->printed_stations_log = $log;
            $sale->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Status cetak stasiun berhasil diperbarui',
        ]);
    }

    /**
     * GET /api/pos/print-monitor/today?store_id=N
     *
     * Mengambil daftar transaksi hari ini untuk layar monitor cetakan (Print Monitor).
     */
    public function apiTodayPrintMonitor(Request $request)
    {
        $storeId = $request->integer('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $today = now()->toDateString();

        $sales = Sale::with([
            'items.product.category.printer',
            'items.variant.product.category.printer',
            'items.product.tenant.printer',
            'items.variant.product.tenant.printer',
            'cashier',
        ])
            ->where('store_id', $storeId)
            ->whereDate('sale_date', $today)
            ->whereNotIn('status', ['voided', 'cancelled'])
            ->orderBy('id', 'desc')
            ->limit(100)
            ->get();

        $store = Store::find($storeId);
        $isMultiPrinter = (bool) ($store?->addon_multi_printer);

        $data = $sales->map(function ($sale) use ($isMultiPrinter) {
            $stationsMap = [];

            foreach ($sale->items as $item) {
                if (in_array($item->status, ['voided', 'exchanged_out'])) {
                    continue;
                }

                $tenant = $item->product?->tenant ?: $item->variant?->product?->tenant;
                $cat = $item->product?->category ?: $item->variant?->product?->category;
                // Prioritas 1: Printer Tenant, Prioritas 2: Printer Kategori, Prioritas 3: Station Kategori
                $stationCode = $tenant?->printer?->code ?: ($cat?->printer?->code ?: $cat?->station);

                if ($isMultiPrinter) {
                    if (! $stationCode) {
                        continue;
                    }
                } else {
                    $stationCode = $stationCode ?: 'kitchen';
                }

                $stationName = $tenant?->printer?->name ?: ($cat?->printer?->name ?: (ucfirst(str_replace('_', ' ', $stationCode))));

                if (! isset($stationsMap[$stationCode])) {
                    $stationsMap[$stationCode] = [
                        'code' => $stationCode,
                        'name' => $stationName,
                        'total_qty' => 0,
                        'items' => [],
                        'printed_at' => null,
                        'is_printed' => false,
                    ];
                }

                $stationsMap[$stationCode]['total_qty'] += $item->qty;
                $stationsMap[$stationCode]['items'][] = $item->qty.'x '.$item->product_name.($item->notes ? ' ('.$item->notes.')' : '');
            }

            // Evaluasi status cetak masing-masing stasiun
            $log = $sale->printed_stations_log ?? [];
            $hasUnprintedStation = false;
            $isPaid = strtolower($sale->status) === 'paid';

            foreach ($stationsMap as $code => &$st) {
                $printedTime = $log[$code] ?? null;
                if (! $printedTime) {
                    if ($code === 'kitchen' && $sale->kitchen_printed_at) {
                        $printedTime = $sale->kitchen_printed_at->toDateTimeString();
                    } elseif ($code === 'bar' && $sale->bar_printed_at) {
                        $printedTime = $sale->bar_printed_at->toDateTimeString();
                    } elseif (isset($log['all'])) {
                        $printedTime = $log['all'];
                    }
                }

                // Jika transaksi sudah lunas (PAID) dan stasiun belum tercatat,
                // transaksi pembayaran langsung memang tidak dicetak ke stasiun bar/dapur/tenant,
                // sehingga dianggap terselesaikan agar tidak memicu status gagal cetak di monitor.
                if (! $printedTime && $isPaid) {
                    $st['printed_at'] = $sale->updated_at?->toDateTimeString() ?: $sale->created_at?->toDateTimeString();
                    $st['is_printed'] = true;
                } else {
                    $st['printed_at'] = $printedTime;
                    $st['is_printed'] = ! empty($printedTime);
                }

                if (! $st['is_printed']) {
                    $hasUnprintedStation = true;
                }
            }
            unset($st);

            return [
                'id' => $sale->id,
                'invoice' => $sale->invoice_number,
                'table_number' => $sale->table_number ?: 'Tanpa Meja',
                'customer_name' => $sale->customer_name ?: 'Umum',
                'cashier_name' => $sale->cashier?->name ?: 'Kasir',
                'sale_time' => $sale->sale_date->format('H:i'),
                'grand_total' => round($sale->grand_total),
                'status' => strtoupper($sale->status),
                'has_unprinted_stations' => $hasUnprintedStation,
                'stations' => array_values($stationsMap),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * POST /api/pos/sales/{id}/exchange
     * Tukar barang (mobile). Mirip exchange() versi web tapi gunakan store_id dari body.
     */
    public function apiExchange(Request $request, int $id)
    {
        $storeId = $request->input('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::with(['items.batches'])
            ->where('store_id', $storeId)
            ->findOrFail($id);

        if ($sale->status !== 'paid') {
            return response()->json(['message' => 'Tukar barang hanya bisa dilakukan pada transaksi berstatus paid'], 422);
        }

        $request->validate([
            'old_item_id' => 'required|integer|exists:sale_items,id',
            'new_variant_id' => 'required|integer|exists:product_variants,id',
            'qty' => 'required|integer|min:1',
            'payment_method' => 'nullable|in:cash,transfer',
            'akun_bank' => 'nullable|integer',
        ]);

        try {
            DB::transaction(function () use ($request, $sale, $storeId) {
                $paymentMethod = $request->payment_method ?? 'cash';
                if ($paymentMethod === 'cash') {
                    $accountCode = 0;
                } elseif ($paymentMethod === 'transfer') {
                    $accountCode = $request->akun_bank ?? 0;
                } else {
                    throw new \Exception('Metode pembayaran tidak valid');
                }

                // 1. Validasi item lama milik sale ini
                $originalItem = SaleItem::with('batches')
                    ->where('sale_id', $sale->id)
                    ->whereIn('status', ['sold', 'exchanged_in']) // sold atau refunded
                    ->findOrFail($request->old_item_id);

                if ($request->qty > $originalItem->qty) {
                    throw new \Exception('Qty exchange melebihi qty item');
                }

                $exchangeQty = (int) $request->qty;

                // 2. Partial / full exchange item lama
                if ($exchangeQty < $originalItem->qty) {
                    $originalItem->update([
                        'qty' => $originalItem->qty - $exchangeQty,
                        'subtotal' => ($originalItem->qty - $exchangeQty) * $originalItem->price,
                    ]);

                    $exchangedOutItem = SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $originalItem->product_id,
                        'product_variant_id' => $originalItem->product_variant_id,
                        'sku' => $originalItem->sku,
                        'product_name' => $originalItem->product_name,
                        'price' => $originalItem->price,
                        'qty' => $exchangeQty,
                        'discount_amount' => 0,
                        'subtotal' => $exchangeQty * $originalItem->price,
                        'status' => 'exchanged_out',
                    ]);

                    $this->splitBatches($originalItem, $exchangedOutItem, $exchangeQty);
                } else {
                    $originalItem->update(['status' => 'exchanged_out']);
                    $exchangedOutItem = $originalItem;
                }

                // 3. Kembalikan stok item lama
                foreach ($exchangedOutItem->batches as $batch) {
                    StockBatch::where('id', $batch->stock_batch_id)
                        ->increment('qty_sisa', $batch->qty);

                    StockMovement::create([
                        'product_variant_id' => $exchangedOutItem->product_variant_id,
                        'stock_batch_id' => $batch->stock_batch_id,
                        'posisi' => 'store',
                        'tanggal' => now(),
                        'tipe' => 'in',
                        'direction' => 'in',
                        'qty' => $batch->qty,
                        'ref_type' => 'ExchangeInStore',
                        'ref_id' => $exchangedOutItem->id,
                    ]);
                }

                // 4. Item baru (exchanged_in)
                $variantNew = ProductVariant::with('product')->findOrFail($request->new_variant_id);

                $newItem = SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $variantNew->product_id,
                    'product_variant_id' => $variantNew->id,
                    'sku' => $variantNew->sku,
                    'product_name' => $variantNew->variant_name,
                    'price' => $variantNew->harga_jual,
                    'qty' => $exchangeQty,
                    'discount_amount' => 0,
                    'subtotal' => $exchangeQty * $variantNew->harga_jual,
                    'status' => 'exchanged_in',
                    'ref_sale_item_id' => $exchangedOutItem->id,
                ]);

                $this->issueFIFOWithBatchLog(
                    now(),
                    $variantNew->id,
                    'store',
                    $exchangeQty,
                    $newItem,
                    'ExchangeOutStore'
                );

                // 5. Selisih harga → cash transaction
                $diff = $newItem->subtotal - $exchangedOutItem->subtotal;

                CashTransaction::create([
                    'store_id' => $storeId,
                    'ref_type' => 'Exchange',
                    'ref_id' => $newItem->id,
                    'transaction_type' => $diff >= 0 ? 'exchange_additional' : 'exchange_refund',
                    'payment_method' => $paymentMethod,
                    'account_code' => $accountCode,
                    'amount' => abs($diff),
                    'direction' => $diff >= 0 ? 'in' : 'out',
                    'transaction_date' => now(),
                    'user_id' => auth()->id(),
                    'note' => 'Tukar Barang (Mobile)',
                ]);

                // 6. Update total sale
                $sale->update([
                    'subtotal' => $sale->items()->where('status', '!=', 'exchanged_out')->sum('subtotal'),
                    'grand_total' => $sale->items()->where('status', '!=', 'exchanged_out')->sum('subtotal'),
                    'paid_amount' => $sale->paid_amount + ($diff > 0 ? $diff : 0) - ($diff < 0 ? abs($diff) : 0),
                ]);

                if (config('app.jurnal_transaksi')) {
                    $service = new JournalFromCashTransactionService;
                    $service->createForExchange($newItem->id);
                }
            });

            return response()->json(['message' => 'Tukar barang berhasil']);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal tukar barang: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/pos/sales/{id}/void?store_id=N
     * Batalkan transaksi hari ini (hanya boleh di hari yang sama).
     */
    public function apiVoid(Request $request, int $id)
    {
        $storeId = $request->integer('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $currentUser = auth()->user();
        $isWaiter = $currentUser && $currentUser->roles->contains(function ($ru) {
            return $ru->roles && $ru->roles->role_type === 'WAITER';
        });

        if ($isWaiter) {
            return response()->json(['message' => 'Akun Waiter tidak diizinkan untuk membatalkan/void transaksi.'], 403);
        }

        $hasAccess = $currentUser
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::with(['items.batches'])
            ->where('store_id', $storeId)
            ->findOrFail($id);

        if ($sale->status === 'void') {
            return response()->json(['message' => 'Transaksi sudah di-void'], 422);
        }

        if ($sale->status !== 'hold' && ! $sale->sale_date->isToday()) {
            return response()->json(['message' => 'Void hanya bisa dilakukan di hari yang sama dengan transaksi'], 422);
        }

        try {
            DB::transaction(function () use ($sale, $request) {

                // 1. Kembalikan stok (reverse FIFO atau resep)
                foreach ($sale->items->whereIn('status', ['sold', 'exchanged_in']) as $item) {
                    $product = Product::find($item->product_id);
                    if ($product && $product->product_type === 'RECIPE') {
                        app(IngredientInventoryService::class)->restoreRecipeStock(
                            $sale->store_id,
                            $product->id,
                            (float) $item->qty,
                            $sale->id,
                            $item
                        );
                    } else {
                        foreach ($item->batches as $batch) {
                            StockBatch::where('id', $batch->stock_batch_id)
                                ->increment('qty_sisa', $batch->qty);

                            $variantId = $item->product_variant_id ?: ($batch->stockBatch?->product_variant_id);
                            StockMovement::create([
                                'product_variant_id' => $variantId,
                                'stock_batch_id' => $batch->stock_batch_id,
                                'posisi' => 'store',
                                'tanggal' => now(),
                                'tipe' => 'in',
                                'direction' => 'in',
                                'qty' => $batch->qty,
                                'ref_type' => 'SaleVoid',
                                'ref_id' => $sale->id,
                            ]);
                        }
                    }
                    if ($item->product_variant_id) {
                        $variantObj = ProductVariant::find($item->product_variant_id);
                        if ($variantObj && ! $variantObj->track_stock) {
                            $restoreQty = (int) ($item->qty * ($item->unit_multiplier ?? 1));
                            $variantObj->restoreDailyQuota($restoreQty);
                        }
                    }
                    $item->update(['status' => 'voided']);
                }

                // 2. Update status sale
                $saleUpdates = ['status' => 'void'];
                if ($request->filled('reason')) {
                    $saleUpdates['notes'] = ($sale->notes ? $sale->notes.' | ' : '').'Void Reason: '.$request->input('reason');
                }
                $sale->update($saleUpdates);

                // Revert member loyalty points
                app(LoyaltyPointService::class)->revertPointsForVoid($sale);

                // 3. Hapus cash transaction & jurnal
                $cashTrx = CashTransaction::whereIn('transaction_type', ['sale', 'nse', 'tip'])
                    ->where('ref_id', $sale->id)
                    ->get();
                $jurnalService = new JournalEntryService;
                foreach ($cashTrx as $trx) {
                    if ($trx->nojurnal) {
                        $jurnalService->delete($trx->nojurnal);
                    }
                    $trx->delete();
                }
            });

            // 4. Sinkronisasi status void ke Firestore jika F&B / Self-service aktif
            if ($sale->store && $sale->store->business_type === 'fnb' && $sale->store->addon_self_service) {
                try {
                    app(FirestoreService::class)->syncOrder($sale);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Firestore sync on void failed: '.$e->getMessage());
                }
            }

            return response()->json(['message' => 'Transaksi berhasil di-void']);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal void transaksi: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/pos/self-service/{id}/confirm
     * Confirm a self-service order (cashier accepts it).
     */
    public function apiConfirmSelfService(Request $request, $id)
    {
        $storeId = $request->integer('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        // Verify store access
        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::where('store_id', $storeId)->findOrFail($id);

        try {
            DB::transaction(function () use ($sale) {
                // Update cashier user_id when confirmed. KDS status remains 'pending' by default.
                $sale->update(['user_id' => auth()->id()]);
            });

            // Sync updated status to Firestore
            app(FirestoreService::class)->syncOrder($sale);

            return response()->json([
                'success' => true,
                'message' => 'Pesanan berhasil dikonfirmasi dan dikirim ke dapur.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mengkonfirmasi pesanan: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/pos/self-service/{id}/decline
     * Decline / reject a self-service order.
     */
    public function apiDeclineSelfService(Request $request, $id)
    {
        $storeId = $request->integer('store_id');
        $reason = $request->input('reason', 'Ditolak oleh kasir');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        // Verify store access
        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::with(['items.batches'])->where('store_id', $storeId)->findOrFail($id);

        if ($sale->status === 'void') {
            return response()->json(['message' => 'Transaksi sudah dibatalkan'], 422);
        }

        try {
            DB::transaction(function () use ($sale) {
                // 1. Revert stock
                foreach ($sale->items as $item) {
                    foreach ($item->batches as $batch) {
                        StockBatch::where('id', $batch->stock_batch_id)
                            ->increment('qty_sisa', $batch->qty);

                        StockMovement::create([
                            'product_variant_id' => $item->product_variant_id,
                            'stock_batch_id' => $batch->stock_batch_id,
                            'posisi' => 'store',
                            'tanggal' => now(),
                            'tipe' => 'in',
                            'direction' => 'in',
                            'qty' => $batch->qty,
                            'ref_type' => 'SaleQRDecline',
                            'ref_id' => $sale->id,
                        ]);
                    }
                    $item->update(['status' => 'voided']);
                }

                // 2. Void sale in SQL
                $sale->update(['status' => 'void']);
            });

            // Update Firestore document status to 'cancelled'
            $credentials = config('firebase.projects.app.credentials');
            if (! file_exists($credentials)) {
                $credentials = base_path($credentials);
            }
            $json = json_decode(file_get_contents($credentials), true);
            $projectId = $json['project_id'] ?? 'rimspos';

            $scopes = ['https://www.googleapis.com/auth/datastore'];
            $creds = new ServiceAccountCredentials($scopes, $credentials);
            $token = $creds->fetchAuthToken();
            $accessToken = $token['access_token'] ?? null;

            if ($accessToken) {
                $payload = [
                    'fields' => [
                        'status' => ['stringValue' => 'cancelled'],
                        'status_reason' => ['stringValue' => $reason],
                        'updated_at' => ['stringValue' => now()->toIso8601String()],
                    ],
                ];
                $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/stores/{$sale->store_id}/self_service_orders/{$sale->invoice_number}?updateMask.fieldPaths=status&updateMask.fieldPaths=status_reason&updateMask.fieldPaths=updated_at";

                Http::withHeaders([
                    'Authorization' => "Bearer {$accessToken}",
                    'Content-Type' => 'application/json',
                ])->patch($url, $payload);
            }

            return response()->json([
                'success' => true,
                'message' => 'Pesanan berhasil ditolak.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal menolak pesanan: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/pos/sales/{id}/refund?store_id=N
     * Refund transaksi yang sudah lewat hari ini.
     */
    public function apiRefund(Request $request, int $id)
    {
        $storeId = $request->integer('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::with(['items.batches', 'payments'])
            ->where('store_id', $storeId)
            ->findOrFail($id);

        if ($sale->status === 'void') {
            return response()->json(['message' => 'Transaksi sudah di-void'], 422);
        }

        if ($sale->refunds()->exists()) {
            return response()->json(['message' => 'Transaksi sudah pernah di-refund'], 422);
        }

        try {
            DB::transaction(function () use ($sale, $storeId) {

                // Tentukan metode pembayaran dari transaksi asli
                $paymentMethod = $sale->payments->first()?->payment_method ?? 'cash';

                // 1. Buat sale refund
                $refund = Sale::create([
                    'store_id' => $storeId,
                    'invoice_number' => 'RF-'.$sale->invoice_number,
                    'sale_date' => now(),
                    'sale_type' => $sale->sale_type,
                    'customer_id' => $sale->customer_id,
                    'customer_name' => $sale->customer_name,
                    'user_id' => auth()->id(),
                    'subtotal' => -$sale->subtotal,
                    'discount_total' => -$sale->discount_total,
                    'trans_discount' => -($sale->trans_discount ?? 0),
                    'tax_total' => 0,
                    'grand_total' => -$sale->grand_total,
                    'paid_amount' => 0,
                    'change_amount' => 0,
                    'status' => 'paid',
                    'ref_sale_id' => $sale->id,
                ]);

                // 2. Loop item & kembalikan stok dari batch asli
                foreach ($sale->items->whereIn('status', ['sold', 'exchanged_in']) as $item) {
                    $refundItem = SaleItem::create([
                        'sale_id' => $refund->id,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'sku' => $item->sku,
                        'product_name' => $item->product_name,
                        'price' => $item->price,
                        'qty' => $item->qty,
                        'discount_amount' => -$item->discount_amount,
                        'subtotal' => -$item->subtotal,
                        'status' => 'refunded',
                    ]);

                    foreach ($item->batches as $batch) {
                        $batch->stockBatch->increment('qty_sisa', $batch->qty);

                        StockMovement::create([
                            'product_variant_id' => $item->product_variant_id,
                            'stock_batch_id' => $batch->stock_batch_id,
                            'posisi' => 'store',
                            'tanggal' => now(),
                            'tipe' => 'in',
                            'direction' => 'in',
                            'qty' => $batch->qty,
                            'ref_type' => 'SaleRefund',
                            'ref_id' => $refundItem->id,
                        ]);
                    }
                }

                // 3. Cash transaction refund
                CashTransaction::create([
                    'store_id' => $storeId,
                    'ref_type' => 'SalePosRefund',
                    'ref_id' => $refund->id,
                    'transaction_type' => 'refund',
                    'payment_method' => $paymentMethod,
                    'account_code' => 0,
                    'amount' => $sale->grand_total,
                    'direction' => 'out',
                    'transaction_date' => now(),
                    'user_id' => auth()->id(),
                    'notes' => 'Refund POS Mobile #'.$sale->invoice_number,
                ]);

                // Pembukuan jurnal
                if (config('app.jurnal_transaksi')) {
                    $service = new JournalFromCashTransactionService;
                    $service->createForRefund($refund->id);
                }

                // Revert member loyalty points
                app(LoyaltyPointService::class)->revertPointsForVoid($sale);
            });

            return response()->json(['message' => 'Refund berhasil diproses']);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal proses refund: '.$e->getMessage(),
            ], 500);
        }
    }

    public function apiPayDebt(Request $request, int $id)
    {
        $storeId = $request->input('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::where('store_id', $storeId)->findOrFail($id);

        if ($sale->payment_status !== 'hutang') {
            return response()->json(['message' => 'Transaksi ini bukan hutang'], 422);
        }

        if ($sale->status === 'void') {
            return response()->json(['message' => 'Transaksi sudah di-void'], 422);
        }

        $amount = (float) $request->input('amount', 0);
        $paymentMethod = $request->input('payment_method', 'cash');
        $akunBank = $request->input('akun_bank');
        $alreadyPaid = (float) $sale->paid_amount;
        $remaining = $sale->grand_total - $alreadyPaid;

        if ($amount <= 0) {
            return response()->json(['message' => 'Jumlah pembayaran harus lebih dari 0'], 422);
        }

        if ($amount > $remaining + 0.01) {
            return response()->json([
                'message' => 'Jumlah melebihi sisa hutang (Rp '.number_format($remaining, 0, ',', '.').')',
            ], 422);
        }

        $effectiveAmount = min($amount, $remaining);

        // Handle bukti_bayar upload (optional, for transfer)
        $buktiBayarPath = null;
        if ($request->hasFile('bukti_bayar') && $request->file('bukti_bayar')->isValid()) {
            $buktiBayarPath = $request->file('bukti_bayar')
                ->store('bukti_bayar', 'public');
        }

        try {
            $result = DB::transaction(function () use ($sale, $effectiveAmount, $paymentMethod, $akunBank, $storeId, $alreadyPaid, $buktiBayarPath) {
                CashTransaction::create([
                    'store_id' => $storeId,
                    'ref_type' => 'SaleDebt',
                    'ref_id' => $sale->id,
                    'transaction_type' => 'sale',
                    'payment_method' => $paymentMethod,
                    'account_code' => $paymentMethod === 'transfer' ? ($akunBank ?? 0) : 0,
                    'amount' => $effectiveAmount,
                    'direction' => 'in',
                    'transaction_date' => now(),
                    'user_id' => auth()->id(),
                    'notes' => 'Bayar Hutang #'.$sale->invoice_number,
                    'bukti_bayar' => $buktiBayarPath,
                ]);

                $newPaidTotal = $alreadyPaid + $effectiveAmount;
                $newRemaining = $sale->grand_total - $newPaidTotal;
                $isLunas = $newRemaining <= 0.01;

                $sale->update([
                    'paid_amount' => $isLunas ? (float) $sale->grand_total : $newPaidTotal,
                    'payment_status' => $isLunas ? 'lunas' : 'hutang',
                ]);

                return [
                    'isLunas' => $isLunas,
                    'newPaidTotal' => $newPaidTotal,
                    'newRemaining' => $newRemaining,
                ];
            });

            return response()->json([
                'message' => $result['isLunas'] ? 'Hutang lunas!' : 'Pembayaran berhasil diterima',
                'payment_status' => $result['isLunas'] ? 'lunas' : 'hutang',
                'paid_total' => (float) $result['newPaidTotal'],
                'remaining' => (float) max(0, $result['newRemaining']),
            ]);
        } catch (\Exception $e) {
            if ($buktiBayarPath) {
                \Storage::disk('public')->delete($buktiBayarPath);
            }

            return response()->json(['message' => 'Gagal: '.$e->getMessage()], 500);
        }
    }

    public function apiSaleDetail(Request $request, int $id)
    {
        $storeId = $request->integer('store_id');

        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $hasAccess = auth()->user()
            ->stores()
            ->where('stores.id', $storeId)
            ->exists();

        if (! $hasAccess) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $sale = Sale::with(['items', 'payments', 'cashier'])
            ->where('store_id', $storeId)
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        $items = $sale->items->groupBy(function ($item) {
            return $item->product_variant_id ?? ('null_'.$item->id);
        })->map(function ($group) {
            $first = $group->first();

            return [
                'id' => $first->id,
                'sku' => $first->sku,
                'product_name' => $first->product_name,
                'price' => (float) $first->price,
                'qty' => (int) $group->sum('qty'),
                'discount_amount' => (float) $group->sum('discount_amount'),
                'subtotal' => (float) $group->sum('subtotal'),
                'status' => $first->status,
                'ref_sale_item_id' => $first->ref_sale_item_id,
            ];
        })->values()->toArray();

        $payments = $sale->payments->map(function ($p) {
            return [
                'method' => $p->payment_method,
                'amount' => (float) $p->amount,
            ];
        });

        // tambahkan payment dari cash transaction dari ref_id barang yang ditukar (exchange)
        if ($sale->items->where('status', 'exchanged_out')->count() > 0) {
            $exchangePayment = CashTransaction::where('ref_type', 'Exchange')
                ->whereIn('ref_id', $sale->items->where('status', 'exchanged_in')->pluck('id'))
                ->get()
                ->map(function ($p) {
                    return [
                        'method' => $p->payment_method,
                        'amount' => (float) $p->amount,
                    ];
                });
            $payments = $payments->concat($exchangePayment)->values();
        }

        return response()->json([
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'sale_date' => $sale->sale_date->format('Y-m-d H:i:s'),
            'customer_name' => $sale->customer_name,
            'cashier_name' => $sale->cashier?->name ?? '-',
            'subtotal' => (float) $sale->subtotal,
            'discount_total' => (float) $sale->discount_total,
            'trans_discount' => (float) $sale->trans_discount,
            'grand_total' => (float) $sale->grand_total,
            'paid_amount' => (float) $sale->paid_amount,
            'change_amount' => (float) $sale->change_amount,
            'tip_amount' => (float) ($sale->tip_amount ?? 0),
            'payment_status' => $sale->payment_status,
            'status' => $sale->status,
            'voucher_code' => $sale->voucher_code,
            'voucher_discount_amount' => (float) $sale->voucher_discount_amount,
            'points_redeemed' => (int) $sale->points_redeemed,
            'point_discount_amount' => (float) $sale->point_discount_amount,
            'bukti_bayar_url' => (function () use ($sale) {
                $path = CashTransaction::where('ref_id', $sale->id)
                    ->whereIn('ref_type', ['SalePos', 'SaleDebt'])
                    ->whereNotNull('bukti_bayar')
                    ->latest()
                    ->value('bukti_bayar');

                return $path ? asset('storage/'.$path) : null;
            })(),
            'items' => $items,
            'payments' => $payments,
        ]);
    }

    protected function issueFIFOWithBatchLog(
        string $transactionDate,
        int $variantId,
        string $posisi,
        int $qty,
        SaleItem $saleItem,
        string $refType = 'SalePos'
    ) {
        $variant = ProductVariant::with('product')->find($variantId);
        if (! $variant || ! $variant->track_stock || ($variant->product && $variant->product->product_type === 'SERVICE')) {
            return;
        }

        $store = Store::find(session('store_id') ?: $variant->store_id);
        $useFEFO = (bool) ($store && ($store->addon_fefo || $store->business_type === 'pharmacy'));
        $today = now()->toDateString();

        $query = StockBatch::where('product_variant_id', $variantId)
            ->where('posisi', $posisi)
            ->where('qty_sisa', '>', 0);

        if ($useFEFO) {
            // First-Expired, First-Out:
            // 1. Skip batch yang sudah kadaluarsa (keamanan pasien apotik)
            // 2. Prioritaskan expired_date paling awal, disusul batch tanpa ED
            $batches = $query->where(function ($q) use ($today) {
                $q->whereNull('expired_date')->orWhere('expired_date', '>=', $today);
            })
                ->orderByRaw('CASE WHEN expired_date IS NOT NULL THEN 0 ELSE 1 END')
                ->orderBy('expired_date', 'asc')
                ->orderBy('tanggal_masuk', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();
        } else {
            $batches = $query->orderBy('tanggal_masuk', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();
        }

        $sisa = $qty;

        foreach ($batches as $batch) {
            if ($sisa <= 0) {
                break;
            }

            $ambil = min($batch->qty_sisa, $sisa);

            $batch->decrement('qty_sisa', $ambil);

            // LOG FIFO / FEFO DETAIL
            SaleItemBatch::create([
                'sale_item_id' => $saleItem->id,
                'stock_batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'expired_date' => $batch->expired_date,
                'qty' => $ambil,
                'cost_price' => $batch->harga_beli,
                'sell_price' => $saleItem->price,
            ]);

            // OPTIONAL: movement log (kalau belum dipanggil di StockService)
            StockMovement::create([
                'product_variant_id' => $variantId,
                'stock_batch_id' => $batch->id,
                'posisi' => $posisi,
                'tanggal' => $transactionDate,
                'tipe' => 'out',
                'direction' => 'out',
                'qty' => $ambil,
                'ref_type' => $refType,
                'ref_id' => $saleItem->id,
            ]);

            $sisa -= $ambil;
        }

        if ($sisa > 0) {
            $msg = $useFEFO
                ? 'Stok aktif (non-kadaluarsa) tidak mencukupi'
                : 'Stok tidak mencukupi';
            throw new \Exception($msg);
        }
    }

    public function void(Sale $sale)
    {
        if ($sale->status === 'void') {
            abort(400, 'Transaksi sudah void');
        }
        try {
            DB::transaction(function () use ($sale) {

                // 1️⃣ Kembalikan stok (reverse FIFO atau resep)
                foreach ($sale->items->whereIn('status', ['sold', 'exchanged_in']) as $item) {
                    $product = Product::find($item->product_id);
                    if ($product && $product->product_type === 'RECIPE') {
                        app(IngredientInventoryService::class)->restoreRecipeStock(
                            $sale->store_id,
                            $product->id,
                            (float) $item->qty,
                            $sale->id,
                            $item
                        );
                    } else {
                        foreach ($item->batches as $batch) {

                            // Tambah kembali qty_sisa batch
                            StockBatch::where('id', $batch->stock_batch_id)
                                ->increment('qty_sisa', $batch->qty);

                            // Log movement IN
                            $variantId = $item->product_variant_id ?: ($batch->stockBatch?->product_variant_id);
                            StockMovement::create([
                                'product_variant_id' => $variantId,
                                'stock_batch_id' => $batch->stock_batch_id,
                                'posisi' => 'store',
                                'tanggal' => now(),
                                'tipe' => 'in',
                                'direction' => 'in',
                                'qty' => $batch->qty,
                                'ref_type' => $sale->sale_type === 'nse' ? 'NSEVoid' : 'SaleVoid',
                                'ref_id' => $sale->id,
                            ]);
                        }
                    }
                    if ($item->product_variant_id) {
                        $variantObj = ProductVariant::find($item->product_variant_id);
                        if ($variantObj && ! $variantObj->track_stock) {
                            $variantObj->restoreDailyQuota((int) $item->qty);
                        }
                    }
                    $item->update([
                        'status' => 'voided',
                    ]);

                    // if ($sale->sale_type === 'nse') {
                    //     // Update juga status di tabel seragam_distribusi
                    //     DB::connection('nsedb')->table('seragam_distribusi')
                    //         ->where('sale_item_id', $item->id)
                    //         ->update(['status' => 'fulfilled', 'scanned_at' => null, 'scanned_by' => 0, 'sale_item_id' => 0]);

                    //     $pendingWajib = SeragamDistribusi::where('id_biodata', $sale->customer_id)
                    //         ->where('status', 'pending')
                    //         ->whereRelation('seragam', 'wajib', 'Y')
                    //         ->exists();

                    //     $siswa = NseCalonSiswa::findOrFail($sale->customer_id);
                    //     $siswa->update([
                    //         'ambil_seragam'   => $pendingWajib ? 'S' : 'N',
                    //         'voucher_seragam' => 'N'
                    //     ]);
                    // }
                }

                // 2️⃣ Update status sale
                $sale->update([
                    'status' => 'void',
                ]);

                // Revert member loyalty points
                app(LoyaltyPointService::class)->revertPointsForVoid($sale);

                // 3️⃣ Hapus cash transaction
                $cashTrx = CashTransaction::whereIn('transaction_type', ['sale', 'nse', 'tip'])
                    ->where('ref_id', $sale->id)
                    ->get();
                $jurnalService = new JournalEntryService;
                foreach ($cashTrx as $trx) {
                    if ($trx->nojurnal) {
                        $jurnalService->delete($trx->nojurnal);
                    }
                    $trx->delete();
                }

                // Hapus jurnal terkait exchanged jika ada
                $dataexchange = $sale->items()->whereNotNull('ref_sale_item_id')->get();
                foreach ($dataexchange as $item) {
                    $cashTrxExchange = CashTransaction::where('ref_type', 'Exchange')
                        ->where('ref_id', $item->id)
                        ->get();
                    foreach ($cashTrxExchange as $trx) {
                        if ($trx->nojurnal) {
                            $jurnalService->delete($trx->nojurnal);
                        }
                        $trx->delete();
                    }
                }
            });

            // Sinkronisasi status void ke Firestore jika F&B / Self-service aktif
            if ($sale->store && $sale->store->business_type === 'fnb' && $sale->store->addon_self_service) {
                try {
                    app(FirestoreService::class)->syncOrder($sale);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Firestore sync on void failed: '.$e->getMessage());
                }
            }

            return back()->with('success', 'Transaksi berhasil di-VOID');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal void transaksi: '.$e->getMessage());
        }
    }

    /**
     * ======================================================
     * PARTIAL VOID — void sebagian qty dari satu item
     * POST /sales/{sale}/void-item
     * ======================================================
     */
    public function voidItem(Request $request, Sale $sale)
    {
        $request->validate([
            'sale_item_id' => 'required|exists:sale_items,id',
            'void_qty' => 'required|integer|min:1',
        ]);

        if ($sale->status === 'void') {
            return back()->with('error', 'Transaksi sudah di-void sepenuhnya.');
        }

        $item = SaleItem::with('batches')->findOrFail($request->sale_item_id);

        // Pastikan item milik sale ini
        if ($item->sale_id !== $sale->id) {
            abort(403, 'Item tidak termasuk dalam transaksi ini.');
        }

        if (! in_array($item->status, ['sold', 'exchanged_in'])) {
            return back()->with('error', 'Item ini tidak dapat di-void (status: '.$item->status.').');
        }

        $voidQty = (int) $request->void_qty;

        if ($voidQty > $item->qty) {
            return back()->with('error', "Qty void ({$voidQty}) melebihi qty item ({$item->qty}).");
        }

        try {
            DB::transaction(function () use ($sale, $item, $voidQty) {
                $isFullVoid = ($voidQty === $item->qty);

                // ── 1. Handle item: full void vs partial void ─────────────────
                if ($isFullVoid) {
                    // Tandai item asli sebagai voided
                    $voidedItem = $item;
                    $item->update(['status' => 'voided']);
                } else {
                    // Partial void — kurangi qty item asli
                    $originalQty = $item->qty;
                    $remainingQty = $originalQty - $voidQty;

                    // Hitung ulang subtotal proporsional per-unit
                    $pricePerUnit = $item->qty > 0 ? ($item->subtotal / $item->qty) : $item->price;

                    $item->update([
                        'qty' => $remainingQty,
                        'subtotal' => round($pricePerUnit * $remainingQty),
                    ]);

                    // Buat item baru untuk void qty
                    $voidedItem = SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'sku' => $item->sku,
                        'product_name' => $item->product_name,
                        'price' => $item->price,
                        'qty' => $voidQty,
                        'discount_amount' => 0,
                        'subtotal' => round($pricePerUnit * $voidQty),
                        'status' => 'voided',
                    ]);

                    // Split batches dari item asli ke item voided
                    $this->splitBatches($item, $voidedItem, $voidQty);
                }

                // ── 2. Kembalikan stok (reverse FIFO dari batch voided item) ──
                foreach ($voidedItem->batches as $batch) {
                    StockBatch::where('id', $batch->stock_batch_id)
                        ->increment('qty_sisa', $batch->qty);

                    StockMovement::create([
                        'product_variant_id' => $voidedItem->product_variant_id,
                        'stock_batch_id' => $batch->stock_batch_id,
                        'posisi' => 'store',
                        'tanggal' => now(),
                        'tipe' => 'in',
                        'direction' => 'in',
                        'qty' => $batch->qty,
                        'ref_type' => 'PartialVoid',
                        'ref_id' => $voidedItem->id,
                    ]);
                }

                if ($voidedItem->product_variant_id) {
                    $variantObj = ProductVariant::find($voidedItem->product_variant_id);
                    if ($variantObj && ! $variantObj->track_stock) {
                        $variantObj->restoreDailyQuota((int) $voidQty);
                    }
                }

                // ── 3. Recalculate total sale ─────────────────────────────────
                $sale->refresh();
                $newSubtotal = $sale->items()->whereNotIn('status', ['voided', 'exchanged_out'])->sum('subtotal');
                $newGrandTotal = $newSubtotal; // simplified; discount sudah di-embed di subtotal per-item
                // Jika ada diskon trans level, proporsikan
                // (Untuk saat ini kita gunakan subtotal items saja; bisa dikembangkan lebih lanjut)

                $updateData = [
                    'subtotal' => $newSubtotal,
                    'grand_total' => $newGrandTotal,
                ];

                // Jika hutang, sesuaikan paid_amount agar sisa hutang tidak negatif
                if ($sale->payment_status === 'hutang') {
                    $currentPaid = $sale->paid_amount;
                    // Sisa hutang baru = grand_total baru - paid lama
                    // Jika paid_amount sudah melebihi grand_total baru (overpaid), bataskan
                    $newPaidAmount = min($currentPaid, $newGrandTotal);
                    $updateData['paid_amount'] = $newPaidAmount;
                    $updateData['payment_status'] = ($newPaidAmount >= $newGrandTotal) ? 'lunas' : 'hutang';
                }

                // ── 4. Cek apakah semua item sudah voided ────────────────────
                $activeItemsCount = $sale->items()->whereNotIn('status', ['voided', 'exchanged_out'])->count();
                if ($activeItemsCount === 0) {
                    $updateData['status'] = 'void';
                }

                $sale->update($updateData);

                // ── 5. Revert loyalty points jika sale penuh di-void ─────────
                if (isset($updateData['status']) && $updateData['status'] === 'void') {
                    app(LoyaltyPointService::class)->revertPointsForVoid($sale);
                }
            });

            // Hitung refund info untuk flash message
            $sale->refresh();
            $voidedSubtotal = SaleItem::where('sale_id', $sale->id)
                ->where('status', 'voided')
                ->orderByDesc('created_at')
                ->first();

            $refundAmount = $voidedSubtotal ? $voidedSubtotal->subtotal : 0;
            $successMsg = 'Partial void berhasil. ';

            if ($sale->payment_status === 'lunas' || $sale->status === 'void') {
                $successMsg .= 'Uang dikembalikan ke pelanggan sebesar Rp '.number_format($refundAmount).' (catat cash out jika diperlukan).';
            } elseif ($sale->payment_status === 'hutang') {
                $successMsg .= 'Grand total dan sisa hutang sudah diperbarui. Total transaksi baru: Rp '.number_format($sale->grand_total).'.';
            }

            return back()->with('success', $successMsg);
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal partial void: '.$e->getMessage());
        }
    }

    public function refund(Request $request, Sale $sale)
    {
        // 🔒 Validasi
        if ($sale->refunds()->exists()) {
            return back()->with('error', 'Transaksi sudah pernah di-refund');
        }
        try {
            DB::transaction(function () use ($request, $sale) {

                // 1️⃣ BUAT SALE REFUND
                $refund = Sale::create([
                    'store_id' => session('store_id'),
                    'invoice_number' => 'RF-'.$sale->invoice_number,
                    'sale_date' => now(),
                    'sale_type' => $sale->sale_type,

                    'customer_id' => $sale->customer_id,
                    'customer_name' => $sale->customer_name,
                    'user_id' => auth()->id(),

                    'subtotal' => -$sale->subtotal,
                    'discount_total' => -$sale->discount_total,
                    'tax_total' => 0,
                    'grand_total' => -$sale->grand_total,

                    'paid_amount' => 0,
                    'change_amount' => 0,
                    'status' => 'paid',

                    'ref_sale_id' => $sale->id,
                ]);

                // 2️⃣ LOOP ITEM SALE ASLI
                foreach ($sale->items->whereIn('status', ['sold', 'exchanged_in']) as $item) {

                    $refundItem = SaleItem::create([
                        'sale_id' => $refund->id,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,

                        'sku' => $item->sku,
                        'product_name' => $item->product_name,

                        'price' => $item->price,
                        'qty' => $item->qty,
                        'discount_amount' => -$item->discount_amount,
                        'subtotal' => -$item->subtotal,
                        'status' => 'refunded',
                    ]);

                    // 3️⃣ KEMBALIKAN STOK DARI BATCH ASLI
                    foreach ($item->batches as $batch) {

                        // tambah stok batch
                        $batch->stockBatch->increment('qty_sisa', $batch->qty);

                        StockMovement::create([
                            'product_variant_id' => $item->product_variant_id,
                            'stock_batch_id' => $batch->stock_batch_id,
                            'posisi' => 'store',
                            'tanggal' => now(),
                            'tipe' => 'in',
                            'direction' => 'in',
                            'qty' => $batch->qty,
                            'ref_type' => 'SaleRefund',
                            'ref_id' => $refundItem->id,
                        ]);
                    }

                    // if ($sale->sale_type === 'nse') {
                    //     // Update juga status di tabel seragam_distribusi
                    //     DB::connection('nsedb')->table('seragam_distribusi')
                    //         ->where('sale_item_id', $item->id)
                    //         ->update(['status' => 'pending', 'scanned_at' => null, 'sale_item_id' => 0]);
                    // }
                }
                // 4️⃣ CASH TRANSACTION REFUND
                CashTransaction::create([
                    'store_id' => session('store_id'),
                    'ref_type' => 'SalePosRefund',
                    'ref_id' => $refund->id,
                    'transaction_type' => 'refund',
                    'payment_method' => $request->payment_method,
                    'account_code' => $request->akun_bank,
                    'amount' => $request->paid_amount,
                    'direction' => 'out',
                    'transaction_date' => now(),
                    'user_id' => auth()->id(),
                    'notes' => 'Refund penjualan POS #'.$sale->invoice_number,
                ]);

                // Pembukuan jurnal
                if (config('app.jurnal_transaksi')) {
                    $service = new JournalFromCashTransactionService;
                    $service->createForRefund($refund->id);
                }

                // Revert member loyalty points
                app(LoyaltyPointService::class)->revertPointsForVoid($sale);
            });

            return back()->with('success', 'Refund berhasil diproses');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal proses refund: '.$e->getMessage());
        }
    }

    public function exchange(Request $request, Sale $sale)
    {
        $request->validate([
            'old_item_id' => 'required|exists:sale_items,id',
            'new_variant_id' => 'required|exists:product_variants,id',
            'qty' => 'required|integer|min:1',
        ]);

        DB::transaction(function () use ($request, $sale) {
            $paymentMethod = $request->payment_method ?? 'cash';
            if ($paymentMethod === 'cash') {
                $akunkasir = 0;
                $accountCode = $akunkasir;
            } elseif ($paymentMethod === 'transfer') {
                $accountCode = $request->akun_bank;
            } else {
                throw new \Exception('Metode pembayaran tidak valid');
            }
            /** ======================================================
             * 1️⃣ VALIDASI ITEM LAMA
             * ====================================================== */
            $originalItem = SaleItem::with('batches')->findOrFail($request->old_item_id);

            if ($request->qty > $originalItem->qty) {
                throw new \Exception('Qty exchange melebihi qty item');
            }

            $exchangeQty = (int) $request->qty;

            /** ======================================================
             * 2️⃣ HANDLE PARTIAL / FULL EXCHANGE (ITEM LAMA)
             * ====================================================== */
            if ($exchangeQty < $originalItem->qty) {

                // Kurangi item lama (yang tetap sold)
                $originalItem->update([
                    'qty' => $originalItem->qty - $exchangeQty,
                    'subtotal' => ($originalItem->qty - $exchangeQty) * $originalItem->price,
                ]);

                // Buat item khusus untuk exchanged_out
                $exchangedOutItem = SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $originalItem->product_id,
                    'product_variant_id' => $originalItem->product_variant_id,
                    'sku' => $originalItem->sku,
                    'product_name' => $originalItem->product_name,
                    'price' => $originalItem->price,
                    'qty' => $exchangeQty,
                    'discount_amount' => 0,
                    'subtotal' => $exchangeQty * $originalItem->price,
                    'status' => 'exchanged_out',
                ]);

                // SPLIT BATCH
                $this->splitBatches($originalItem, $exchangedOutItem, $exchangeQty);
            } else {

                // Full exchange
                $originalItem->update(['status' => 'exchanged_out']);
                $exchangedOutItem = $originalItem;
            }

            /** ======================================================
             * 3️⃣ KEMBALIKAN STOK ITEM LAMA
             * ====================================================== */
            foreach ($exchangedOutItem->batches as $batch) {

                StockBatch::where('id', $batch->stock_batch_id)
                    ->increment('qty_sisa', $batch->qty);

                StockMovement::create([
                    'product_variant_id' => $exchangedOutItem->product_variant_id,
                    'stock_batch_id' => $batch->stock_batch_id,
                    'posisi' => 'store',
                    'tanggal' => now(),
                    'tipe' => 'in',
                    'direction' => 'in',
                    'qty' => $batch->qty,
                    'ref_type' => 'ExchangeInStore',
                    'ref_id' => $exchangedOutItem->id,
                ]);
            }

            /** ======================================================
             * 4️⃣ ITEM BARU (EXCHANGED_IN)
             * ====================================================== */
            $variantNew = ProductVariant::with('product')->findOrFail($request->new_variant_id);

            $newItem = SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $variantNew->product_id,
                'product_variant_id' => $variantNew->id,
                'sku' => $variantNew->sku,
                'product_name' => $variantNew->product->nama_produk,
                'price' => $variantNew->harga_jual,
                'qty' => $exchangeQty,
                'discount_amount' => 0,
                'subtotal' => $exchangeQty * $variantNew->harga_jual,
                'status' => 'exchanged_in',
                'ref_sale_item_id' => $exchangedOutItem->id,
            ]);

            // FIFO ambil stok baru
            // app(\App\Services\StockService::class)->issueFIFO(
            //     $variantNew->id,
            //     'store',
            //     $exchangeQty,
            //     'ExchangeIn',
            //     $newItem->id
            // );
            $this->issueFIFOWithBatchLog(
                now(),
                $variantNew->id,
                'store', // atau outlet
                $exchangeQty,
                $newItem,
                'ExchangeOutStore'
            );

            /** ======================================================
             * 5️⃣ SELISIH HARGA → CASH TRANSACTION
             * ====================================================== */
            $oldTotal = $exchangedOutItem->subtotal;
            $newTotal = $newItem->subtotal;
            $diff = $newTotal - $oldTotal;

            $cashtrx = CashTransaction::create([
                'store_id' => session('store_id'),
                'ref_type' => 'Exchange',
                'ref_id' => $newItem->id,
                'transaction_type' => $diff >= 0 ? 'exchange_additional' : 'exchange_refund',
                'payment_method' => $paymentMethod,
                'account_code' => $accountCode,
                'amount' => abs($diff),
                'direction' => $diff >= 0 ? 'in' : 'out', // kalau in berarti customer bayar tambahan, kalau out berarti refund ke customer
                'transaction_date' => now(),
                'user_id' => auth()->id(),
                'note' => 'Exchange barang',
            ]);

            /** ======================================================
             * 6️⃣ UPDATE TOTAL SALE
             * ====================================================== */
            $sale->update([
                'subtotal' => $sale->items()
                    ->where('status', '!=', 'exchanged_out')
                    ->sum('subtotal'),

                'grand_total' => $sale->items()
                    ->where('status', '!=', 'exchanged_out')
                    ->sum('subtotal'),
                'paid_amount' => $sale->paid_amount + ($diff > 0 ? $diff : 0) - ($diff < 0 ? abs($diff) : 0), // kalau customer bayar tambahan, tambahkan ke paid_amount
            ]);

            // Pembukuan jurnal
            if (config('app.jurnal_transaksi')) {
                if ($sale->sale_type === 'nse') {
                    $akun = DB::connection('nsedb')
                        ->table('biaya_du as p')
                        ->join('master_daftar_harga as q', 'p.id_komponen', '=', 'q.id')
                        ->where('p.id_biodata', $sale->customer_id)
                        ->where('q.nama', 'like', '%UNIFORM%')
                        ->value('q.kdbeban');
                    $cashtrx->update(['account_code' => $akun]);
                    $service = new JournalFromCashTransactionService;
                    $service->createForNseExchange($newItem->id, $akun);
                } else {
                    $service = new JournalFromCashTransactionService;
                    $service->createForExchange($newItem->id);
                }
            }
        });

        return redirect()
            ->route('sales.show', $sale)
            ->with('success', 'Exchange berhasil');
    }

    /**
     * ======================================================
     * SPLIT SALE ITEM BATCHES (PARTIAL EXCHANGE)
     * ======================================================
     */
    private function splitBatches(SaleItem $fromItem, SaleItem $toItem, int $qty)
    {
        foreach ($fromItem->batches as $batch) {

            if ($qty <= 0) {
                break;
            }

            if ($batch->qty > $qty) {

                // Kurangi batch lama
                $batch->update([
                    'qty' => $batch->qty - $qty,
                ]);

                // Batch baru untuk exchanged_out
                SaleItemBatch::create([
                    'sale_item_id' => $toItem->id,
                    'stock_batch_id' => $batch->stock_batch_id,
                    'qty' => $qty,
                    'cost_price' => $batch->cost_price,
                    'sell_price' => $batch->sell_price,
                ]);

                $qty = 0;
            } else {

                // Pindahkan batch utuh
                $batch->update([
                    'sale_item_id' => $toItem->id,
                ]);

                $qty -= $batch->qty;
            }
        }
    }

    public function printThermal(Sale $sale)
    {
        $store = Store::findOrFail(session('store_id'));
        $paper = $store->printer_type ?? '80mm';
        $data = $this->printReceipt($sale->id)->getData(true);
        $service = new EscPosReceiptService($paper);
        $intentUri = $service->intentUri($data);

        return response($intentUri, 200, ['Content-Type' => 'text/plain']);
    }

    public function printReceipt($id)
    {
        $sale = Sale::with(['items' => function ($query) {
            $query->whereIn('status', ['sold', 'exchanged_in'])->with(['product', 'variant.product']);
        }, 'cashier', 'refunds', 'store'])->findOrFail($id);

        $store = $sale->store ?? (session('store_id') ? Store::find(session('store_id')) : Store::first());

        return response()->json([
            'store' => [
                'name' => $store->name ?? 'RimsPos',
                'address' => $store->address,
                'city' => $store->city,
                'phone' => $store->phone,
                'receipt_header' => $store->receipt_header,
                'receipt_footer' => $store->receipt_footer,
                'logo' => $store?->logo ? Storage::url($store->logo) : null,
                'show_receipt_logo' => (bool) ($store?->show_receipt_logo ?? false),
                'qris_image' => $store?->qris_image ? Storage::url($store->qris_image) : null,
            ],
            'transaction' => [
                'invoice' => $sale->invoice_number,
                'date' => $sale->sale_date->format('d-m-Y H:i'),
                'cashier' => $sale->cashier->name ?? 'Admin',
                'customer' => $sale->customer_name ?? 'Umum',
                'status' => $sale->refunds->isNotEmpty() ? 'REFUNDED' : strtoupper($sale->status),
                'payment_status' => strtoupper($sale->payment_status),
                'table_number' => $sale->table_number,
            ],
            'items' => $sale->items->map(function ($item) {
                return [
                    'name' => $item->display_name,
                    'sku' => $item->sku,
                    'qty' => $item->qty,
                    'price' => round($item->price),
                    'discount_amount' => round($item->discount_amount ?? 0),
                    'subtotal' => round($item->subtotal ?? ($item->qty * $item->price)),
                ];
            })->toArray(),
            'summary' => [
                'subtotal' => ($sale->items->sum(fn ($i) => $i->qty * $i->price) > 0)
                    ? round($sale->items->sum(fn ($i) => $i->qty * $i->price))
                    : round($sale->subtotal + ($sale->discount_total ?? 0)),
                'discount' => round(($sale->discount_total ?? 0) + ($sale->trans_discount ?? 0)),
                'item_discount' => round($sale->discount_total ?? 0),
                'trans_discount' => round($sale->trans_discount ?? 0),
                'discount_name' => $sale->discount_name,
                'total' => round($sale->grand_total),
                'paid' => round($sale->paid_amount),
                'change' => round($sale->change_amount),
                'tip' => round($sale->tip_amount ?? 0),
                'payment_status' => $sale->payment_status,
                'remaining_debt' => round($sale->grand_total - $sale->paid_amount),
                'voucher_code' => $sale->voucher_code,
                'voucher_discount_amount' => round($sale->voucher_discount_amount ?? 0),
                'points_redeemed' => (int) $sale->points_redeemed,
                'point_discount_amount' => round($sale->point_discount_amount ?? 0),
            ],
        ]);
    }

    /**
     * Endpoint plain-text mirip CI3 showticketprint.
     *
     * POST /sales/{id}/showticketprint
     *
     * Kembalikan Android Intent URI sebagai plain text.
     * Dipakai oleh cetakStruk() via fetch → lalu:
     *   - Android : window.location.href = intentUri
     *   - PC      : WebSocket ws://127.0.0.1:40213/ → kirim intentUri
     */
    public function showticketprint($id)
    {
        $store = Store::findOrFail(session('store_id'));
        $paper = $store->printer_type ?? '80mm';
        $data = $this->printReceipt($id)->getData(true);
        $service = new EscPosReceiptService($paper);
        $intentUri = $service->intentUri($data);
        // dd(substr($intentUri, 0, 100));
        // dd(substr($intentUri, -200));

        return response($intentUri, 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Cetak via RawBT (Android).
     *
     * GET /sales/{id}/rawbt          → pakai printer_type dari setting toko
     * GET /sales/{id}/rawbt/58mm     → paksa 58mm
     * GET /sales/{id}/rawbt/80mm     → paksa 80mm
     *
     * Response JSON:
     *   intent_uri  → langsung pakai: window.location.href = data.intent_uri
     *   base64      → untuk WebPrint API RawBT (POST ke http://localhost:8080/rawbt)
     *   paper       → ukuran kertas yang digunakan
     */
    public function printRawbt(Request $request, $id, ?string $paper = null)
    {
        $store = Store::findOrFail(session('store_id'));
        $paper = $paper ?? $store->printer_type ?? '80mm';

        if (! in_array($paper, ['58mm', '80mm'])) {
            $paper = '80mm';
        }

        $data = $this->printReceipt($id)->getData(true);
        $service = new EscPosReceiptService($paper);

        return response()->json([
            'paper' => $paper,
            'intent_uri' => $service->intentUri($data),
            'base64' => $service->base64($data),
        ]);
    }

    /**
     * Halaman cetak RawBT untuk Android/mobile.
     *
     * Browser navigasi langsung ke halaman ini (bukan lewat fetch async),
     * sehingga intent URI tetap terikat ke user-gesture dan Chrome Android
     * dapat membuka RawBT yang sudah terinstall dengan benar.
     *
     * GET /sales/{id}/rawbt-print
     * GET /sales/{id}/rawbt-print/58mm
     * GET /sales/{id}/rawbt-print/80mm
     */
    public function printRawbtPage($id, ?string $paper = null)
    {
        $store = Store::findOrFail(session('store_id'));
        $paper = $paper ?? $store->printer_type ?? '80mm';

        if (! in_array($paper, ['58mm', '80mm'])) {
            $paper = '80mm';
        }

        $data = $this->printReceipt($id)->getData(true);
        $service = new EscPosReceiptService($paper);
        $intentUri = $service->intentUri($data);
        $backUrl = route('sales.show', $id);

        return view('pos.rawbt-print', compact('intentUri', 'backUrl'));
    }

    /**
     * Tampilkan halaman struk untuk window.print
     * Menggunakan data yang sama dengan printReceipt()
     */
    public function showReceipt($id)
    {
        $sale = Sale::with('store')->findOrFail($id);
        $store = $sale->store ?? (session('store_id') ? Store::find(session('store_id')) : Store::first());
        $data = $this->printReceipt($id)->getData(true);

        if ($store && $store->printer_type === 'pdf') {
            $pdf = \PDF::loadView('pos.receipt-pdf', [
                'store' => $data['store'],
                'transaction' => $data['transaction'],
                'items' => $data['items'],
                'summary' => $data['summary'],
            ])->setPaper('a4', 'portrait');

            return $pdf->stream('Invoice-'.$data['transaction']['invoice'].'.pdf');
        }

        $view = ($store && $store->printer_type === '58mm') ? 'pos.receipt-58mm' : 'pos.receipt';

        return view($view, [
            'store' => $data['store'],
            'transaction' => $data['transaction'],
            'items' => $data['items'],
            'summary' => $data['summary'],
        ]);
    }

    protected function generateInvoice()
    {
        return 'POS-'.now()->format('YmdHis');
    }

    protected function resolveItemName(array $item, ?int $productId = null, ?int $variantId = null, ?string $fallback = null): string
    {
        $name = trim($item['name'] ?? '');
        $variant = trim($item['variant'] ?? '');

        if ($variant === '') {
            return $name ?: ($fallback ?: 'Item');
        }

        if ($name === '') {
            return $variant;
        }

        // 1. If variant already contains the entire product name (e.g. name="AYAM", variant="AYAM DADA")
        if (stripos($variant, $name) !== false) {
            return $variant;
        }

        // 2. If product name already contains variant (e.g. name="Ayam Geprek (Level 1)", variant="Level 1")
        if (stripos($name, $variant) !== false) {
            return $name;
        }

        // 3. If variant already contains all significant words of the product name (e.g. "AYAM ORI" -> "AYAM DADA ORI")
        $nameWords = array_filter(preg_split('/\s+/', strtolower($name)), fn ($w) => strlen($w) >= 3);
        $matched = 0;
        foreach ($nameWords as $w) {
            if (stripos($variant, $w) !== false) {
                $matched++;
            }
        }
        if (! empty($nameWords) && $matched >= count($nameWords)) {
            return $variant;
        }

        // 4. If product name is a generic category (e.g. "MINUMAN", "SAMBAL", "SNACK", "FOOD")
        $genericCategories = ['minuman', 'makanan', 'sambal', 'snack', 'food', 'beverage', 'dessert', 'aneka', 'paket', 'menu'];
        if (in_array(strtolower($name), $genericCategories)) {
            return $variant;
        }

        // 5. Otherwise, variant is a modifier like "Level 1", "Pedas", "XL", etc.
        return "{$name} ({$variant})";
    }

    /**
     * GET /api/pos/menu-availability?store_id=N&tenant_id=M&q=keyword
     * Returns products & variants with availability and daily quota for quick 86 / portion control.
     */
    public function apiGetMenuAvailability(Request $request)
    {
        $storeId = session('store_id') ?: $request->input('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $user = auth()->user();
        if ($user) {
            $hasAccess = $user->stores()->where('stores.id', $storeId)->exists();
            if (! $hasAccess) {
                return response()->json(['message' => 'Akses ke toko ini ditolak'], 403);
            }
        }

        // Set tenant context
        Tenant::set($storeId);

        $q = trim($request->input('q', ''));
        $filterTenantId = $request->input('tenant_id');

        // If user is a tenant user, strictly limit to their tenant_id
        if ($user && $user->tenant_id) {
            $filterTenantId = $user->tenant_id;
        }

        $query = ProductVariant::with(['product.tenant', 'product.category', 'units'])
            ->where('store_id', $storeId)
            ->where('is_active', 'Y')
            ->whereHas('product', function ($pq) use ($filterTenantId) {
                if ($filterTenantId) {
                    $pq->where('tenant_id', $filterTenantId);
                }
            });

        if (! empty($q)) {
            $query->where(function ($vq) use ($q) {
                $vq->where('variant_name', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhereHas('product', function ($pq) use ($q) {
                        $pq->where('nama_produk', 'like', "%{$q}%");
                    });
            });
        }

        $variants = $query->orderBy('product_id')->orderBy('id')->get();

        $data = $variants->map(function ($v) {
            $productName = $v->product?->nama_produk ?? $v->variant_name;
            $variantLabel = $v->variant_label;
            $effStock = (int) $v->effective_stock;
            $units = $v->units ? $v->units->map(function ($u) {
                return [
                    'id' => $u->id,
                    'unit_name' => $u->unit_name,
                    'conversion_value' => (int) $u->conversion_value,
                    'price' => (float) $u->price,
                    'barcode' => $u->barcode,
                ];
            })->toArray() : [];

            return [
                'id' => $v->id,
                'product_id' => $v->product_id,
                'sku' => $v->sku,
                // Format standar ProductVariant.fromJson
                'name' => $productName,
                'variant' => $variantLabel,
                'stok' => $effStock,
                'price' => (float) $v->harga_jual,
                'track_stock' => (bool) $v->track_stock,
                'is_available' => (bool) ($v->is_available ?? true),
                'daily_quota' => $v->daily_quota !== null ? (int) $v->daily_quota : null,
                'quota_date' => $v->quota_date ? $v->quota_date->toDateString() : null,
                'is_sold_out' => (bool) $v->is_sold_out,
                'image_url' => $v->image_url,
                'category_id' => $v->product?->category_id,
                'category_name' => $v->product?->category?->name ?? 'Tanpa Kategori',
                'category_sort_order' => (int) ($v->product?->category?->sort_order ?? 999),
                'tenant_id' => $v->product?->tenant_id,
                'tenant_name' => $v->product?->tenant?->nama_tenant ?? 'Umum',
                'product_type' => $v->product?->product_type ?? 'SINGLE',
                'base_unit' => $v->product?->base_unit ?? 'Pcs',
                'units' => $units,
                // Backward-compatible alias
                'product_name' => $productName,
                'variant_name' => $variantLabel,
                'effective_stock' => $effStock,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * POST /api/pos/menu-availability/update
     * Update is_available and/or daily_quota for a variant or entire product.
     */
    public function apiUpdateMenuAvailability(Request $request)
    {
        $storeId = session('store_id') ?: $request->input('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $user = auth()->user();
        if ($user) {
            $hasAccess = $user->stores()->where('stores.id', $storeId)->exists();
            if (! $hasAccess) {
                return response()->json(['message' => 'Akses ditolak'], 403);
            }
        }

        $request->validate([
            'variant_id' => 'nullable|integer',
            'product_id' => 'nullable|integer',
            'is_available' => 'required|boolean',
            'daily_quota' => 'nullable|integer|min:0',
        ]);

        $variantId = $request->input('variant_id');
        $productId = $request->input('product_id');
        $isAvailable = $request->boolean('is_available');
        $dailyQuota = $request->has('daily_quota') && $request->input('daily_quota') !== null
            ? (int) $request->input('daily_quota')
            : null;

        if (! $variantId && ! $productId) {
            return response()->json(['message' => 'variant_id atau product_id wajib diisi'], 422);
        }

        $query = ProductVariant::where('store_id', $storeId);
        if ($variantId) {
            $query->where('id', $variantId);
        } else {
            $query->where('product_id', $productId);
        }

        $variants = $query->with('product')->get();
        if ($variants->isEmpty()) {
            return response()->json(['message' => 'Produk/varian tidak ditemukan'], 404);
        }

        // Authorization check: Tenant users can only edit their own tenant's products
        if ($user && $user->tenant_id) {
            foreach ($variants as $v) {
                if ($v->product && $v->product->tenant_id != $user->tenant_id) {
                    return response()->json([
                        'message' => 'Anda hanya berhak mengatur ketersediaan menu milik tenant Anda sendiri',
                    ], 403);
                }
            }
        }

        $today = now()->toDateString();
        foreach ($variants as $v) {
            $v->is_available = $isAvailable;
            $v->daily_quota = $dailyQuota;
            $v->quota_date = $today;
            // If quota is set to 0, mark as unavailable
            if ($dailyQuota !== null && $dailyQuota <= 0) {
                $v->is_available = false;
            }
            $v->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Ketersediaan menu berhasil diperbarui',
            'data' => $variants->map(function ($v) {
                return [
                    'id' => $v->id,
                    'is_available' => (bool) $v->is_available,
                    'daily_quota' => $v->daily_quota,
                    'quota_date' => $v->quota_date ? $v->quota_date->toDateString() : null,
                    'effective_stock' => (int) $v->effective_stock,
                    'is_sold_out' => (bool) $v->is_sold_out,
                ];
            }),
        ]);
    }

    /**
     * POST /api/pos/menu-availability/reset-all
     * Reset all daily quotas to unlimited and set is_available = true for store (or tenant).
     */
    public function apiResetAllMenuAvailability(Request $request)
    {
        $storeId = session('store_id') ?: $request->input('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $user = auth()->user();
        $filterTenantId = $request->input('tenant_id');
        if ($user && $user->tenant_id) {
            $filterTenantId = $user->tenant_id;
        }

        $query = ProductVariant::where('store_id', $storeId)
            ->where('is_active', 'Y');

        if ($filterTenantId) {
            $query->whereHas('product', fn ($q) => $q->where('tenant_id', $filterTenantId));
        }

        $query->update([
            'is_available' => true,
            'daily_quota' => null,
            'quota_date' => now()->toDateString(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Semua menu berhasil di-reset menjadi Tersedia (Tanpa Batas)',
        ]);
    }

    /**
     * POST /pos/menu-availability/tenant-toggle
     * POST /api/pos/menu-availability/tenant-toggle
     * Set all product variants under a specific tenant to available or unavailable (habis / tutup).
     */
    public function apiSetTenantMenuAvailability(Request $request)
    {
        $storeId = session('store_id') ?: $request->input('store_id');
        if (! $storeId) {
            return response()->json(['message' => 'store_id diperlukan'], 422);
        }

        $request->validate([
            'tenant_id' => 'required|exists:tenants,id',
            'is_available' => 'required|boolean',
        ]);

        $user = auth()->user();
        $tenantId = $request->input('tenant_id');

        if ($user && $user->tenant_id && $user->tenant_id != $tenantId) {
            return response()->json([
                'message' => 'Anda hanya berhak mengatur ketersediaan menu milik tenant Anda sendiri',
            ], 403);
        }

        $isAvailable = $request->boolean('is_available');

        $query = ProductVariant::where('store_id', $storeId)
            ->where('is_active', 'Y')
            ->whereHas('product', fn ($q) => $q->where('tenant_id', $tenantId));

        if ($isAvailable) {
            $query->update([
                'is_available' => true,
                'daily_quota' => null,
                'quota_date' => now()->toDateString(),
            ]);
        } else {
            $query->update([
                'is_available' => false,
                'daily_quota' => 0,
                'quota_date' => now()->toDateString(),
            ]);
        }

        $tenant = Tenant::find($tenantId);
        $statusText = $isAvailable ? 'dibuka kembali (Semua menu Tersedia)' : 'ditutup (Semua menu Ditandai Habis)';

        return response()->json([
            'success' => true,
            'message' => "Tenant '{$tenant?->nama_tenant}' berhasil {$statusText}",
            'is_available' => $isAvailable,
        ]);
    }
}
