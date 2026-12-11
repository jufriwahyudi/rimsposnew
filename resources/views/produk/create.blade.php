@extends('layouts.main.main')
@section('title', 'Tambah Produk')

@section('breadcrumb')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Pengaturan Produk</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="#"><i class="bx bx-home-alt"></i> Pengaturan</a></li>
                </ol>
            </nav>
        </div>
    </div>
@endsection

@section('content')
    <div class="row">
        <div class="col-sm-12">
            <div class="card rounded-4 p-2">
                <div class="card-header d-flex justify-content-between align-items-center mb-3 flex-wrap">
                    <div class="d-flex align-items-start">
                        <img src={{ asset('assets/images/alazca_logo.png') }} alt="Logo"
                            style="width: 35px; height: 35px;" class="me-2 mt-1">
                        <div>
                            <h5 class="fw-bold mb-0" style="color: #7c3aed">Tambah Produk</h5>
                            <small class="text-muted">{{ session('store_name') }}</small>
                        </div>
                    </div>
                    <a href="{{ route('produk.index') }}" class="btn btn-success btn-sm mb-3"><i
                            class="bi bi-arrow-left"></i> Kembali</a>
                </div>
                <div class="card-body">
                    @if (session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if (session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('produk.store') }}" enctype="multipart/form-data">
                        @csrf

                        {{-- Info Produk --}}
                        <div class="card mb-3">
                            <div class="card-header fw-semibold">Informasi Produk</div>
                            <div class="card-body">
                                <div class="mb-2">
                                    <label>Kode Produk</label>
                                    <input name="kode" class="form-control" value="{{ old('kode') }}" required
                                        placeholder="Contoh: PRD-001">
                                </div>
                                <div class="row">
                                    <div class="col-md-8 mb-2">
                                        <label>Nama Produk</label>
                                        <input name="nama" class="form-control" value="{{ old('nama') }}" required placeholder="Contoh: Kaos Polos / Paracetamol">
                                    </div>
                                    <div class="col-md-4 mb-2">
                                        <label>Satuan Dasar / Terkecil</label>
                                        <input name="base_unit" class="form-control" value="{{ old('base_unit', 'Pcs') }}" required placeholder="Pcs, Botol, Tablet, dll">
                                        <small class="text-muted">Satuan fisik dasar penyimpanan stok</small>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label>Deskripsi Produk</label>
                                    <textarea name="deskripsi" class="form-control" rows="3">{{ old('deskripsi') }}</textarea>
                                </div>
                                <div class="row">
                                    <div class="col-md-4 mb-2">
                                        <label class="fw-semibold">Tipe Produk / Layanan</label>
                                        <select name="product_type" id="product_type" class="form-select" onchange="toggleCommissionFields()">
                                            <option value="SINGLE" {{ old('product_type') == 'SINGLE' ? 'selected' : '' }}>Barang Fisik / Ritel (Lacak Stok)</option>
                                            <option value="SERVICE" {{ old('product_type') == 'SERVICE' ? 'selected' : '' }}>Layanan / Jasa Servis (Non-Stok)</option>
                                            @if ($isFnB)
                                                <option value="RECIPE" {{ old('product_type') == 'RECIPE' ? 'selected' : '' }}>Menu FnB (Resep Bahan)</option>
                                            @endif
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-2">
                                        <label class="fw-semibold">Tipe Komisi Staff</label>
                                        <select name="default_commission_type" id="default_commission_type" class="form-select" onchange="toggleCommissionRateInput()">
                                            <option value="none" {{ old('default_commission_type') == 'none' ? 'selected' : '' }}>Tanpa Komisi</option>
                                            <option value="percentage" {{ old('default_commission_type') == 'percentage' ? 'selected' : '' }}>Persentase (%)</option>
                                            <option value="fixed" {{ old('default_commission_type') == 'fixed' ? 'selected' : '' }}>Nominal Tetap (Rp)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-2" id="commission_rate_wrapper">
                                        <label class="fw-semibold" id="commission_rate_label">Nilai Komisi</label>
                                        <input type="number" step="any" name="default_commission_rate" id="default_commission_rate" class="form-control" value="{{ old('default_commission_rate', 0) }}" placeholder="0">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-{{ $isFnB ? '6' : '12' }} mb-2">
                                        <label>Kategori Produk</label>
                                        <select name="category_id" class="form-select">
                                            <option value="">-- Pilih Kategori (Opsional) --</option>
                                            @foreach ($categories as $cat)
                                                <option value="{{ $cat->id }}" {{ old('category_id') == $cat->id ? 'selected' : '' }}>
                                                    {{ $cat->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @if ($isFnB)
                                        <div class="col-md-6 mb-2">
                                            <label>Tenant / Stelling Provider</label>
                                            <select name="tenant_id" class="form-select">
                                                <option value="">-- Tanpa Tenant (Umum) --</option>
                                                @foreach ($tenants as $t)
                                                    <option value="{{ $t->id }}" {{ old('tenant_id') == $t->id ? 'selected' : '' }}>
                                                        {{ $t->nama_tenant }} ({{ $t->kode_tenant }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                </div>
                                @if ($isFnB)
                                    <div class="mb-2">
                                        <label>Foto Produk</label>
                                        <input type="file" name="image" class="form-control" accept="image/*">
                                        <small class="text-muted">Maksimal 2MB, JPG atau PNG</small>
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- Daftar Varian --}}
                        <div class="card mb-3">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span class="fw-semibold">Daftar Varian</span>
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="addVariantRow()">
                                    <i class="bi bi-plus-circle"></i> Tambah Varian
                                </button>
                            </div>
                            <div class="card-body">
                                <div id="variantContainer" class="d-flex flex-column gap-3">
                                    {{-- Old Input Variants --}}
                                    @if (old('variants'))
                                        @foreach (old('variants') as $i => $v)
                                            <div class="card border-0 rounded-4 mb-3 variant-card position-relative shadow-sm" style="border: 1px solid #e2e8f0 !important;">
                                                <div class="card-header bg-white border-bottom-0 pt-3 pb-0 d-flex justify-content-between align-items-center">
                                                    <span class="fw-bold text-secondary" style="font-size: 0.9rem;">
                                                        <i class="bi bi-tag-fill me-1 text-primary"></i> Varian #{{ $i + 1 }}
                                                    </span>
                                                    <button type="button" class="btn-close text-danger" 
                                                        onclick="removeRow(this)" style="font-size: 0.75rem;" title="Hapus Varian"></button>
                                                </div>
                                                <div class="card-body pt-2 pb-3">
                                                    <div class="row g-3">
                                                        <!-- Left Panel: General Info -->
                                                        <div class="col-md-{{ $isFnB ? '6' : '12' }} {{ $isFnB ? 'border-end pe-3' : '' }}">
                                                            <h6 class="fw-semibold text-primary mb-3" style="font-size: 0.85rem;"><i class="bi bi-info-circle me-1"></i> Informasi Dasar & Harga</h6>
                                                            <div class="row g-2">
                                                                <div class="col-md-6">
                                                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Nama Varian <small class="text-muted fw-normal">(opsional)</small></label>
                                                                    <input name="variants[{{ $i }}][nama]" class="form-control form-control-sm" value="{{ $v['nama'] ?? '' }}" placeholder="Opsional jika tanpa varian">
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Barcode <small class="text-muted fw-normal">(kosongkan = auto)</small></label>
                                                                    <input name="variants[{{ $i }}][barcode]" class="form-control form-control-sm barcode-input" value="{{ $v['barcode'] ?? '' }}" placeholder="Auto-generate">
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Harga Jual</label>
                                                                    <div class="input-group input-group-sm">
                                                                        <span class="input-group-text">Rp</span>
                                                                        <input name="variants[{{ $i }}][harga]" class="form-control" type="number" min="0" value="{{ $v['harga'] ?? '' }}" placeholder="0" required>
                                                                    </div>
                                                                </div>
                                                                @if ($showRewardPoints)
                                                                    <div class="col-md-6">
                                                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Reward Poin</label>
                                                                        <input name="variants[{{ $i }}][reward_points]" class="form-control form-control-sm" type="number" min="0" value="{{ $v['reward_points'] ?? '0' }}">
                                                                    </div>
                                                                @endif
                                                            </div>

                                                            <div class="initial-stock-section mt-3 pt-2 border-top">
                                                                <h6 class="fw-semibold text-secondary mb-2" style="font-size: 0.8rem;">
                                                                    <i class="bi bi-box-seam me-1"></i> Stok Awal <small class="text-muted fw-normal">(opsional)</small>
                                                                </h6>
                                                                <div class="row g-2">
                                                                    <div class="col-md-4">
                                                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Jumlah Stok</label>
                                                                        <input name="variants[{{ $i }}][initial_stock]" class="form-control form-control-sm initial-stock-input" type="number" min="0" value="{{ $v['initial_stock'] ?? '' }}" placeholder="0">
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Posisi Stok</label>
                                                                        <select name="variants[{{ $i }}][initial_posisi]" class="form-select form-select-sm initial-stock-input">
                                                                            <option value="store" {{ ($v['initial_posisi'] ?? 'store') == 'store' ? 'selected' : '' }}>Toko (Siap Jual)</option>
                                                                            <option value="warehouse" {{ ($v['initial_posisi'] ?? 'store') == 'warehouse' ? 'selected' : '' }}>Gudang</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Harga Modal</label>
                                                                        <div class="input-group input-group-sm">
                                                                            <span class="input-group-text">Rp</span>
                                                                            <input name="variants[{{ $i }}][initial_cost]" class="form-control initial-stock-input" type="number" min="0" value="{{ $v['initial_cost'] ?? '' }}" placeholder="0">
                                                                        </div>
                                                                    </div>
                                                                    @if (!empty($hasFEFO))
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold" style="font-size: 0.8rem;">Expired Date <small class="text-muted fw-normal">(opsional)</small></label>
                                                                            <input name="variants[{{ $i }}][initial_expired_date]" class="form-control form-control-sm initial-stock-input" type="date" value="{{ $v['initial_expired_date'] ?? '' }}">
                                                                        </div>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <!-- Right Panel: FnB Settings -->
                                                        @if ($isFnB)
                                                            <div class="col-md-6 ps-3">
                                                                <h6 class="fw-semibold text-success mb-3" style="font-size: 0.85rem;"><i class="bi bi-gear-fill me-1"></i> Pengaturan FnB (Stok & Komisi)</h6>
                                                                <div class="row g-2">
                                                                    <div class="col-md-6">
                                                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Track Stock (Punya Stok)?</label>
                                                                        <select name="variants[{{ $i }}][track_stock]" class="form-select form-select-sm" onchange="toggleInitialStockVisibility()">
                                                                            <option value="1" {{ ($v['track_stock'] ?? '1') == '1' ? 'selected' : '' }}>Ya</option>
                                                                            <option value="0" {{ ($v['track_stock'] ?? '1') == '0' ? 'selected' : '' }}>Tidak</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">HPP Manual (Cost)</label>
                                                                        <div class="input-group input-group-sm">
                                                                            <span class="input-group-text">Rp</span>
                                                                            <input name="variants[{{ $i }}][cost_price_manual]" class="form-control" type="number" min="0" value="{{ $v['cost_price_manual'] ?? '0' }}">
                                                                        </div>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Tipe Komisi</label>
                                                                        <select name="variants[{{ $i }}][commission_type]" class="form-select form-select-sm">
                                                                            <option value="global" {{ ($v['commission_type'] ?? 'global') == 'global' ? 'selected' : '' }}>Global Tenant</option>
                                                                            <option value="percentage" {{ ($v['commission_type'] ?? 'global') == 'percentage' ? 'selected' : '' }}>Persentase (%)</option>
                                                                            <option value="nominal" {{ ($v['commission_type'] ?? 'global') == 'nominal' ? 'selected' : '' }}>Nominal Flat (Rp)</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Rate Komisi</label>
                                                                        <input name="variants[{{ $i }}][commission_rate]" class="form-control form-control-sm" type="number" min="0" value="{{ $v['commission_rate'] ?? '0' }}">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    @endif
                                </div>
                            </div>
                        </div>

                        {{-- Satuan Kemasan Bertingkat (Multi-Satuan) --}}
                        @if ($hasMultiUnit)
                            <div class="card mb-3 border-0 rounded-4 shadow-sm" style="border: 1px solid #e2e8f0 !important;">
                                <div class="card-header bg-white border-bottom-0 pt-3 pb-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <div>
                                        <h6 class="fw-bold mb-0" style="color: #7c3aed;">
                                            <i class="bi bi-boxes me-1"></i> Satuan Kemasan Bertingkat (Multi-Satuan)
                                        </h6>
                                        <small class="text-muted">Contoh: Lusin (12 Pcs), Dus (24 Pcs), Strip (10 Tablet), Box (100 Tablet)</small>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addUnitRow()">
                                        <i class="bi bi-plus-circle me-1"></i> Tambah Satuan Kemasan
                                    </button>
                                </div>
                                <div class="card-body pt-0 pb-3">
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover align-middle mb-0" id="tableProductUnits">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 25%;">Nama Satuan / Kemasan</th>
                                                    <th style="width: 20%;">Isi (Pengali Satuan Dasar)</th>
                                                    <th style="width: 25%;">Harga Jual Satuan Ini (Rp)</th>
                                                    <th style="width: 25%;">Barcode Kemasan (Opsional)</th>
                                                    <th style="width: 5%; text-align: center;">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody id="unitContainer">
                                                @if (old('units'))
                                                    @foreach (old('units') as $uIdx => $u)
                                                        <tr class="unit-row">
                                                            <td>
                                                                <input name="units[{{ $uIdx }}][name]" class="form-control form-control-sm" value="{{ $u['name'] ?? '' }}" placeholder="Misal: Lusin, Box, Strip" required>
                                                            </td>
                                                            <td>
                                                                <div class="input-group input-group-sm">
                                                                    <input type="number" name="units[{{ $uIdx }}][multiplier]" class="form-control" value="{{ $u['multiplier'] ?? '' }}" min="2" placeholder="12" required>
                                                                    <span class="input-group-text base-unit-label">{{ old('base_unit', 'Pcs') }}</span>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <div class="input-group input-group-sm">
                                                                    <span class="input-group-text">Rp</span>
                                                                    <input type="number" name="units[{{ $uIdx }}][price]" class="form-control" value="{{ $u['price'] ?? '' }}" min="0" placeholder="0" required>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <input name="units[{{ $uIdx }}][barcode]" class="form-control form-control-sm barcode-input" value="{{ $u['barcode'] ?? '' }}" placeholder="Barcode kemasan">
                                                            </td>
                                                            <td class="text-center">
                                                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeUnitRow(this)" title="Hapus Satuan">
                                                                    <i class="bi bi-trash"></i>
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                @endif
                                            </tbody>
                                        </table>
                                    </div>
                                    <small class="text-muted mt-2 d-block">
                                        <i class="bi bi-info-circle me-1"></i> Saat kasir menjual satuan ini di POS, stok fisik dasar otomatis terpotong sebesar <code>Qty x Pengali</code>.
                                    </small>
                                </div>
                            </div>
                        @endif

                        <a href="{{ route('produk.index') }}" class="btn btn-secondary">
                            <i class="bi bi-arrow-left"></i> Kembali
                        </a>
                        <button class="btn btn-primary">
                            <i class="bi bi-save"></i> Simpan Produk
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        let rowIndex = {{ old('variants') ? count(old('variants')) : 0 }};
        const isFnB = {{ $isFnB ? 'true' : 'false' }};
        const showRewardPoints = {{ $showRewardPoints ? 'true' : 'false' }};
        const hasFEFO = {{ !empty($hasFEFO) ? 'true' : 'false' }};

        function addVariantRow() {
            const container = document.getElementById('variantContainer');
            const i = rowIndex++;
            
            let rewardPointsField = '';
            if (showRewardPoints) {
                rewardPointsField = `
                <div class="col-md-6">
                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Reward Poin</label>
                    <input name="variants[${i}][reward_points]" class="form-control form-control-sm" type="number" min="0" value="0">
                </div>
                `;
            }

            const card = `
            <div class="card border-0 rounded-4 mb-3 variant-card position-relative shadow-sm" style="border: 1px solid #e2e8f0 !important;">
                <div class="card-header bg-white border-bottom-0 pt-3 pb-0 d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-secondary" style="font-size: 0.9rem;">
                        <i class="bi bi-tag-fill me-1 text-primary"></i> Varian Baru
                    </span>
                    <button type="button" class="btn-close text-danger" onclick="removeRow(this)" style="font-size: 0.75rem;" title="Hapus Varian"></button>
                </div>
                <div class="card-body pt-2 pb-3">
                    <div class="row g-3">
                        <!-- Left Panel: General Info -->
                        <div class="col-md-${isFnB ? '6' : '12'} ${isFnB ? 'border-end pe-3' : ''}">
                            <h6 class="fw-semibold text-primary mb-3" style="font-size: 0.85rem;"><i class="bi bi-info-circle me-1"></i> Informasi Dasar & Harga</h6>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Nama Varian <small class="text-muted fw-normal">(opsional)</small></label>
                                    <input name="variants[${i}][nama]" class="form-control form-control-sm" placeholder="Opsional jika tanpa varian">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Barcode <small class="text-muted fw-normal">(kosongkan = auto)</small></label>
                                    <input name="variants[${i}][barcode]" class="form-control form-control-sm barcode-input" placeholder="Auto-generate">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Harga Jual</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">Rp</span>
                                        <input name="variants[${i}][harga]" class="form-control" type="number" min="0" placeholder="0" required>
                                    </div>
                                </div>
                                ${rewardPointsField}
                            </div>
                            <div class="initial-stock-section mt-3 pt-2 border-top">
                                <h6 class="fw-semibold text-secondary mb-2" style="font-size: 0.8rem;">
                                    <i class="bi bi-box-seam me-1"></i> Stok Awal <small class="text-muted fw-normal">(opsional)</small>
                                </h6>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Jumlah Stok</label>
                                        <input name="variants[${i}][initial_stock]" class="form-control form-control-sm initial-stock-input" type="number" min="0" placeholder="0">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Posisi Stok</label>
                                        <select name="variants[${i}][initial_posisi]" class="form-select form-select-sm initial-stock-input">
                                            <option value="store" selected>Toko (Siap Jual)</option>
                                            <option value="warehouse">Gudang</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Harga Modal</label>
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text">Rp</span>
                                            <input name="variants[${i}][initial_cost]" class="form-control initial-stock-input" type="number" min="0" placeholder="0">
                                        </div>
                                    </div>
                                    ${hasFEFO ? `
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold" style="font-size: 0.8rem;">Expired Date <small class="text-muted fw-normal">(opsional)</small></label>
                                        <input name="variants[${i}][initial_expired_date]" class="form-control form-control-sm initial-stock-input" type="date">
                                    </div>
                                    ` : ''}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Right Panel: FnB Settings -->
                        ${isFnB ? `
                        <div class="col-md-6 ps-3">
                            <h6 class="fw-semibold text-success mb-3" style="font-size: 0.85rem;"><i class="bi bi-gear-fill me-1"></i> Pengaturan FnB (Stok & Komisi)</h6>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Track Stock (Punya Stok)?</label>
                                    <select name="variants[${i}][track_stock]" class="form-select form-select-sm track-stock-select" onchange="toggleInitialStockVisibility()">
                                        <option value="1">Ya</option>
                                        <option value="0">Tidak</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">HPP Manual (Cost)</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">Rp</span>
                                        <input name="variants[${i}][cost_price_manual]" class="form-control" type="number" min="0" value="0">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Tipe Komisi</label>
                                    <select name="variants[${i}][commission_type]" class="form-select form-select-sm">
                                        <option value="global">Global Tenant</option>
                                        <option value="percentage">Persentase (%)</option>
                                        <option value="nominal">Nominal Flat (Rp)</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" style="font-size: 0.8rem;">Rate Komisi</label>
                                    <input name="variants[${i}][commission_rate]" class="form-control form-control-sm" type="number" min="0" value="0">
                                </div>
                            </div>
                        </div>
                        ` : ''}
                    </div>
                </div>
            </div>`;
            container.insertAdjacentHTML('beforeend', card);
            toggleInitialStockVisibility();
        }

        function toggleInitialStockVisibility() {
            const productType = document.getElementById('product_type')?.value || 'SINGLE';
            document.querySelectorAll('.variant-card').forEach(card => {
                const section = card.querySelector('.initial-stock-section');
                if (!section) return;
                const trackSelect = card.querySelector('select[name$="[track_stock]"]');
                const trackEnabled = !isFnB || !trackSelect || trackSelect.value === '1';
                const show = productType === 'SINGLE' && trackEnabled;
                section.style.display = show ? '' : 'none';
                section.querySelectorAll('.initial-stock-input').forEach(el => {
                    el.disabled = !show;
                });
            });
        }

        function removeRow(btn) {
            const card = btn.closest('.variant-card');
            const container = document.getElementById('variantContainer');
            if (container.querySelectorAll('.variant-card').length <= 1) {
                Swal.fire('Perhatian', 'Minimal harus ada 1 varian.', 'warning');
                return;
            }
            card.remove();
        }

        // Tambah 1 baris kosong jika belum ada old input
        document.addEventListener('DOMContentLoaded', function() {
            const container = document.getElementById('variantContainer');
            if (container.querySelectorAll('.variant-card').length === 0) {
                addVariantRow();
            }
            document.getElementById('product_type')?.addEventListener('change', toggleInitialStockVisibility);
            toggleInitialStockVisibility();
        });

        // Prevent form submission when Enter key is pressed in barcode fields (e.g. from scanner)
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' && event.target.classList.contains('barcode-input')) {
                event.preventDefault();
            }
        });

        // Dynamic Multi-Satuan Rows
        let unitIndex = {{ old('units') ? count(old('units')) : 0 }};
        function addUnitRow() {
            const container = document.getElementById('unitContainer');
            if (!container) return;
            const baseUnit = document.querySelector('input[name="base_unit"]')?.value || 'Pcs';
            const rowHtml = `
                <tr class="unit-row">
                    <td>
                        <input name="units[${unitIndex}][name]" class="form-control form-control-sm" placeholder="Misal: Lusin, Box, Dus, Strip" required>
                    </td>
                    <td>
                        <div class="input-group input-group-sm">
                            <input type="number" name="units[${unitIndex}][multiplier]" class="form-control" min="2" placeholder="12" required>
                            <span class="input-group-text base-unit-label">${baseUnit}</span>
                        </div>
                    </td>
                    <td>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">Rp</span>
                            <input type="number" name="units[${unitIndex}][price]" class="form-control" min="0" placeholder="0" required>
                        </div>
                    </td>
                    <td>
                        <input name="units[${unitIndex}][barcode]" class="form-control form-control-sm barcode-input" placeholder="Barcode kemasan">
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeUnitRow(this)" title="Hapus Satuan">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                </tr>
            `;
            container.insertAdjacentHTML('beforeend', rowHtml);
            unitIndex++;
        }

        function removeUnitRow(btn) {
            btn.closest('tr').remove();
        }

        // Update label satuan dasar pada tabel satuan kemasan saat base_unit diubah
        document.querySelector('input[name="base_unit"]')?.addEventListener('input', function() {
            const val = this.value || 'Pcs';
            document.querySelectorAll('.base-unit-label').forEach(el => el.textContent = val);
        });
    </script>
@endpush
