@extends('layouts.main.main')
@section('title', 'Detail Produk')

@section('breadcrumb')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Pengaturan Produk</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="#"><i class="bx bx-home-alt"></i> Pengaturan</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('produk.index') }}">Produk</a></li>
                    <li class="breadcrumb-item active">Detail</li>
                </ol>
            </nav>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .stat-card {
            border: none;
            border-radius: 16px;
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .stat-card .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .stat-card.warehouse {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .stat-card.store {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }

        .stat-card.variant-count {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .stat-card .stat-icon {
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
        }

        .stat-card .stat-value {
            font-size: 1.75rem;
            font-weight: 700;
            color: #fff;
        }

        .stat-card .stat-label {
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.85);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .product-header-card {
            border: none;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
        }

        .product-title {
            color: #7c3aed;
            font-weight: 700;
            font-size: 1.25rem;
        }

        .product-code {
            display: inline-block;
            background: #f3f0ff;
            color: #7c3aed;
            padding: 2px 10px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .filter-card {
            border: none;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .filter-card .form-control,
        .filter-card .form-select {
            border-radius: 10px;
            border: 1.5px solid #e5e7eb;
            font-size: 0.875rem;
        }

        .filter-card .form-control:focus,
        .filter-card .form-select:focus {
            border-color: #7c3aed;
            box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.1);
        }

        .variant-table-card {
            border: none;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
        }

        .variant-table thead th {
            background: #f8f7ff;
            color: #4a4a6a;
            font-weight: 600;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            border-bottom: 2px solid #ede9fe;
            padding: 12px 16px;
        }

        .variant-table tbody td {
            vertical-align: middle;
            padding: 12px 16px;
            font-size: 0.875rem;
            border-bottom: 1px solid #f3f4f6;
        }

        .variant-table tbody tr:hover {
            background-color: #faf8ff;
        }

        .variant-table .group-header td {
            background: linear-gradient(90deg, #f3f0ff, #fff);
            font-weight: 700;
            color: #7c3aed;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
            border-left: 4px solid #7c3aed;
            padding: 10px 16px;
        }

        .badge-attr {
            display: inline-block;
            background: #f0f0ff;
            color: #5b21b6;
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 0.75rem;
            margin: 2px 2px;
            font-weight: 500;
        }

        .badge-sku {
            font-family: 'Courier New', monospace;
            font-weight: 600;
            color: #374151;
        }

        .badge-barcode {
            font-family: 'Courier New', monospace;
            font-size: 0.75rem;
            color: #9ca3af;
        }

        .badge-status {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-status.active {
            background: #ecfdf5;
            color: #059669;
        }

        .badge-status.inactive {
            background: #fef2f2;
            color: #dc2626;
        }

        .btn-action {
            width: 32px;
            height: 32px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            font-size: 0.85rem;
            border: none;
            transition: all 0.2s;
        }

        .btn-action:hover {
            transform: scale(1.1);
        }

        .btn-action.view {
            background: #fef3c7;
            color: #d97706;
        }

        .btn-action.view:hover {
            background: #fde68a;
            color: #b45309;
        }

        .btn-action.edit {
            background: #d1fae5;
            color: #059669;
        }

        .btn-action.edit:hover {
            background: #a7f3d0;
            color: #047857;
        }

        .btn-action.barcode {
            background: #dbeafe;
            color: #2563eb;
        }

        .btn-action.barcode:hover {
            background: #bfdbfe;
            color: #1d4ed8;
        }

        .filter-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #ede9fe;
            color: #7c3aed;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }

        .filter-badge:hover {
            background: #ddd6fe;
        }

        .filter-badge.active {
            background: #7c3aed;
            color: #fff;
        }

        .variant-count-badge {
            background: #ede9fe;
            color: #7c3aed;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .no-results-row {
            text-align: center;
            padding: 40px !important;
            color: #9ca3af;
        }

        .no-results-row i {
            font-size: 2rem;
            display: block;
            margin-bottom: 8px;
        }
    </style>
@endpush

@section('content')
    {{-- Flash Messages --}}
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm" role="alert">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Product Header --}}
    <div class="card product-header-card mb-4">
        <div class="card-body py-3 px-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-3">
                    <div
                        style="width:48px; height:48px; background: linear-gradient(135deg, #7c3aed, #a78bfa); border-radius:14px; display:flex; align-items:center; justify-content:center;">
                        <img src="{{ asset('assets/images/alazca_logo.png') }}" alt="Logo"
                            style="width:30px; height:30px; filter:brightness(0) invert(1);">
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                            <h5 class="product-title mb-0">{{ $product->nama_produk }}</h5>
                            <span class="product-code">{{ $product->kode_produk }}</span>
                            @if (!empty($product->base_unit))
                                <span class="badge bg-purple-subtle text-purple border px-2 py-1" style="background:#f3f0ff; color:#7c3aed; font-size:0.75rem; border-radius:6px;">
                                    <i class="bi bi-tag-fill me-1"></i>Satuan Dasar: <strong>{{ $product->base_unit }}</strong>
                                </span>
                            @endif
                        </div>
                        <small class="text-muted"><i class="bi bi-building me-1"></i>{{ session('store_name') }}</small>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="{{ route('produk.edit', $product->id) }}" class="btn btn-primary btn-sm rounded-3 px-3">
                        <i class="bi bi-pencil me-1"></i> Edit Produk
                    </a>
                    <button type="button" class="btn btn-danger btn-sm rounded-3 px-3" id="btn-delete-current-product">
                        <i class="bi bi-trash me-1"></i> Hapus Produk
                    </button>
                    <a href="{{ route('produk.index') }}" class="btn btn-outline-secondary btn-sm rounded-3 px-3">
                        <i class="bi bi-arrow-left me-1"></i> Kembali
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Stat Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card stat-card warehouse h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <div class="stat-icon"><i class="bi bi-box-seam"></i></div>
                    <div>
                        <div class="stat-value">
                            {{ number_format($product->stock_warehouse ?? 0) }}
                            <span style="font-size:0.85rem; font-weight:normal; opacity:0.9;">{{ $product->base_unit ?? 'Pcs' }}</span>
                        </div>
                        <div class="stat-label">Stok Gudang</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card store h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <div class="stat-icon"><i class="bi bi-shop"></i></div>
                    <div>
                        <div class="stat-value">
                            {{ number_format($product->stock_store ?? 0) }}
                            <span style="font-size:0.85rem; font-weight:normal; opacity:0.9;">{{ $product->base_unit ?? 'Pcs' }}</span>
                        </div>
                        <div class="stat-label">Stok Toko</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card variant-count h-100">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <div class="stat-icon"><i class="bi bi-layers"></i></div>
                    <div>
                        <div class="stat-value">{{ $product->variants->count() }}</div>
                        <div class="stat-label">Total Varian</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Multi-Satuan Dinamis / Konversi Stok Section --}}
    @if (($hasMultiUnit ?? false) && $product->units && $product->units->count() > 0)
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <div style="width:38px; height:38px; background:#f3f0ff; border-radius:10px; display:flex; align-items:center; justify-content:center;">
                            <i class="bi bi-boxes text-primary" style="font-size: 1.25rem;"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-dark mb-0" style="font-size: 1.05rem;">Konversi Stok & Satuan Kemasan Bertingkat</h6>
                            <small class="text-muted">Kemasan grosir/pack yang otomatis terkonversi dan memotong stok satuan dasar saat penjualan POS</small>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill" style="font-size: 0.8rem; font-weight: 600;">
                            <i class="bi bi-tag-fill me-1"></i> Satuan Dasar: <strong>{{ $product->base_unit ?? 'Pcs' }}</strong>
                        </span>
                    </div>
                </div>

                <div class="table-responsive rounded-3 border">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 50px;">#</th>
                                <th>Nama Satuan Kemasan</th>
                                <th>Rasio Konversi</th>
                                <th>Harga Jual Kemasan</th>
                                <th>Barcode Kemasan</th>
                                <th>Estimasi Stok Toko</th>
                                <th class="text-center" style="width: 100px;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($product->units as $index => $u)
                                @php
                                    $estStokToko = ($product->stock_store ?? 0) > 0 && $u->multiplier > 0 
                                        ? floor($product->stock_store / $u->multiplier) 
                                        : 0;
                                    $sisaStokDasar = ($product->stock_store ?? 0) > 0 && $u->multiplier > 0 
                                        ? ($product->stock_store % $u->multiplier) 
                                        : 0;
                                @endphp
                                <tr>
                                    <td class="text-center text-muted fw-semibold">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge px-2.5 py-1 rounded" style="background: #f3f0ff; color: #7c3aed; font-weight: 600; font-size: 0.85rem; border: 1px solid #ddd6fe;">
                                                <i class="bi bi-box-seam me-1"></i>{{ $u->name }}
                                            </span>
                                            @if ($u->is_default_purchase)
                                                <span class="badge bg-info-subtle text-info border px-2 py-0.5 rounded-pill" style="font-size: 0.7rem;">Default Beli</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark">1 {{ $u->name }}</span>
                                        <span class="text-muted mx-1">=</span>
                                        <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 0.8rem;">
                                            {{ number_format($u->multiplier) }} {{ $product->base_unit ?? 'Pcs' }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-success" style="font-size: 0.95rem;">
                                            Rp {{ number_format($u->price, 0, ',', '.') }}
                                        </span>
                                    </td>
                                    <td>
                                        @if ($u->barcode)
                                            <span class="font-monospace text-secondary bg-light px-2 py-1 rounded border" style="font-size: 0.8rem;">
                                                <i class="bi bi-upc-scan me-1 text-muted"></i>{{ $u->barcode }}
                                            </span>
                                        @else
                                            <span class="text-muted fst-italic" style="font-size: 0.8rem;">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-1">
                                            <span class="fw-bold text-primary">{{ number_format($estStokToko) }}</span>
                                            <span class="text-muted" style="font-size: 0.85rem;">{{ $u->name }}</span>
                                            @if ($sisaStokDasar > 0)
                                                <small class="text-muted ms-1" style="font-size: 0.75rem;">(+{{ $sisaStokDasar }} {{ $product->base_unit ?? 'Pcs' }})</small>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        @if ($u->is_active)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                <i class="bi bi-check-circle me-1"></i>Aktif
                                            </span>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                <i class="bi bi-x-circle me-1"></i>Nonaktif
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- FEFO / Batch & Expired Date Monitoring Section --}}
    @if (($hasFEFO ?? false) && isset($activeBatches) && $activeBatches->count() > 0)
        @php
            $canEditBatch = isset($roleactive) && in_array(strtoupper($roleactive->role_type ?? ''), ['ADMIN', 'WAREHOUSE', 'SUPERADMIN']);
        @endphp
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <div style="width:38px; height:38px; background:#fef3c7; border-radius:10px; display:flex; align-items:center; justify-content:center;">
                            <i class="bi bi-calendar-event text-warning" style="font-size: 1.25rem;"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold text-dark mb-0" style="font-size: 1.05rem;">Daftar Batch & Pemantauan Kadaluarsa (FEFO)</h6>
                            <small class="text-muted">Urutan prioritas stok keluar berdasarkan tanggal kadaluarsa terawal (First-Expired, First-Out)</small>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 rounded-pill" style="font-size: 0.8rem; font-weight: 600;">
                            <i class="bi bi-shield-check me-1"></i> Metode: <strong>FEFO Aktif</strong>
                        </span>
                    </div>
                </div>

                <div class="table-responsive rounded-3 border">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 50px;">#</th>
                                <th>No. Batch</th>
                                <th>Varian</th>
                                <th>Posisi</th>
                                <th>Tgl Masuk</th>
                                <th>Expired Date</th>
                                <th>Sisa Waktu</th>
                                <th>Sisa Stok</th>
                                <th class="text-center" style="width: 130px;">Status</th>
                                @if ($canEditBatch)
                                    <th class="text-center" style="width: 100px;">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($activeBatches as $idx => $b)
                                @php
                                    $status = $b->expired_status;
                                    $days = $b->days_until_expired;
                                @endphp
                                <tr>
                                    <td class="text-center text-muted fw-semibold">{{ $idx + 1 }}</td>
                                    <td>
                                        <span class="font-monospace fw-bold text-dark px-2 py-1 rounded bg-light border" style="font-size:0.85rem;">
                                            <i class="bi bi-qr-code me-1 text-muted"></i>{{ $b->batch_number ?: 'Tanpa Batch' }}
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted fw-semibold">{{ $b->variant?->variant_label ?: 'Reguler' }}</small>
                                    </td>
                                    <td>
                                        <span class="badge {{ $b->posisi === 'store' ? 'bg-success-subtle text-success border-success-subtle' : 'bg-primary-subtle text-primary border-primary-subtle' }} border px-2 py-0.5 rounded-pill" style="font-size: 0.75rem;">
                                            <i class="bi {{ $b->posisi === 'store' ? 'bi-shop' : 'bi-building' }} me-1"></i>{{ ucfirst($b->posisi) }}
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted">{{ $b->tanggal_masuk ? $b->tanggal_masuk->format('d M Y') : '-' }}</small>
                                    </td>
                                    <td>
                                        @if ($b->expired_date)
                                            <span class="fw-semibold {{ $status === 'expired' || $status === 'danger' ? 'text-danger' : 'text-dark' }}">
                                                <i class="bi bi-calendar2-x me-1 text-muted"></i>{{ $b->expired_date->format('d M Y') }}
                                            </span>
                                        @else
                                            <span class="text-muted fst-italic">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if (is_null($days))
                                            <span class="text-muted fst-italic" style="font-size: 0.8rem;">Tidak diset</span>
                                        @elseif ($days < 0)
                                            <span class="badge bg-danger text-white px-2 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                Lewat {{ abs($days) }} hari
                                            </span>
                                        @elseif ($days <= 30)
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                Sisa {{ $days }} hari
                                            </span>
                                        @elseif ($days <= 90)
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                Sisa {{ $days }} hari
                                            </span>
                                        @else
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                {{ $days }} hari lagi
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark">{{ number_format($b->qty_sisa) }}</span>
                                        <small class="text-muted">{{ $product->base_unit ?? 'Pcs' }}</small>
                                    </td>
                                    <td class="text-center">
                                        @if ($status === 'expired')
                                            <span class="badge bg-danger text-white px-2.5 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                <i class="bi bi-x-octagon-fill me-1"></i>Kadaluarsa
                                            </span>
                                        @elseif ($status === 'danger')
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2.5 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                <i class="bi bi-exclamation-triangle-fill me-1"></i>Kritis (&le;30 hr)
                                            </span>
                                        @elseif ($status === 'warning')
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                <i class="bi bi-exclamation-circle-fill me-1"></i>Perhatian
                                            </span>
                                        @elseif ($status === 'safe')
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                <i class="bi bi-check-circle-fill me-1"></i>Aman
                                            </span>
                                        @else
                                            <span class="badge bg-light text-muted border px-2 py-1 rounded-pill" style="font-size: 0.75rem;">
                                                Standar
                                            </span>
                                        @endif
                                    </td>
                                    @if ($canEditBatch)
                                        <td class="text-center">
                                            <button type="button"
                                                class="btn btn-outline-primary btn-sm rounded-3 px-2 py-1 btn-edit-batch"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditBatch"
                                                data-batch-id="{{ $b->id }}"
                                                data-batch-number="{{ $b->batch_number }}"
                                                data-expired-date="{{ $b->expired_date ? $b->expired_date->format('Y-m-d') : '' }}"
                                                data-variant="{{ $b->variant?->variant_label ?: 'Reguler' }}"
                                                data-posisi="{{ ucfirst($b->posisi) }}"
                                                data-qty="{{ number_format($b->qty_sisa) }} {{ $product->base_unit ?? 'Pcs' }}"
                                                title="Edit No. Batch & Expired Date">
                                                <i class="bi bi-pencil-square"></i> Edit
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- Filter Section --}}
    <div class="card filter-card mb-4">
        <div class="card-body py-3 px-4">
            <div class="d-flex align-items-center gap-2 mb-3">
                <i class="bi bi-funnel-fill text-primary"></i>
                <span class="fw-semibold" style="font-size:0.9rem;">Filter Varian</span>
                <button class="btn btn-link btn-sm text-decoration-none p-0 ms-auto" id="btnResetFilter"
                    style="font-size:0.8rem;">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                </button>
            </div>
            <div class="row g-2">
                <div class="col-md-4">
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-end-0"
                            style="border-radius:10px 0 0 10px; border:1.5px solid #e5e7eb; border-right:none;">
                            <i class="bi bi-search text-muted"></i>
                        </span>
                        <input type="text" class="form-control border-start-0 ps-0" id="filterSearch"
                            placeholder="Cari SKU, barcode, atau atribut..."
                            style="border-radius:0 10px 10px 0; border-left:none;">
                    </div>
                </div>
                @php
                    $allAttributes = collect();
                    foreach ($variantsByGroup as $variants) {
                        foreach ($variants as $v) {
                            foreach ($v->variantAttributes as $va) {
                                $attrName = $va->attribute->nama;
                                $valName = $va->value->nama;
                                $valKode = $va->value->kode;
                                if (!$allAttributes->has($attrName)) {
                                    $allAttributes[$attrName] = collect();
                                }
                                $allAttributes[$attrName][$valKode] = $valName;
                            }
                        }
                    }
                @endphp
                @foreach ($allAttributes as $attrName => $values)
                    <div class="col-md">
                        <select class="form-select filter-attribute" data-attribute="{{ $attrName }}">
                            <option value="">{{ $attrName }}</option>
                            @foreach ($values as $kode => $nama)
                                <option value="{{ $kode }}">{{ $nama }} ({{ $kode }})</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="col-md-auto">
                    <select class="form-select" id="filterStatus">
                        <option value="">Status</option>
                        <option value="Y">Aktif</option>
                        <option value="N">Nonaktif</option>
                    </select>
                </div>
            </div>
            <div class="mt-2" id="activeFilters"></div>
        </div>
    </div>

    {{-- Variants Grid --}}
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-4">
            <div class="d-flex align-items-center justify-content-between mb-4">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-grid-3x3-gap-fill text-primary" style="font-size: 1.25rem;"></i>
                    <span class="fw-bold text-dark" style="font-size: 1.1rem;">Daftar Varian</span>
                    <span class="variant-count-badge" id="filteredCount">{{ $product->variants->count() }} varian</span>
                </div>
            </div>

            <div id="variantListContainer" class="row g-3">
                @foreach ($variantsByGroup as $groupName => $variants)
                    @if ($hasDivisi)
                        <div class="col-12 mt-4 mb-2 group-header" data-group="{{ strtolower($groupName) }}">
                            <div class="px-3 py-2 bg-light rounded-3 fw-bold text-primary" style="font-size: 0.9rem; border-left: 4px solid #7c3aed;">
                                <i class="bi bi-folder2-open me-1"></i> DIVISI: {{ strtoupper($groupName) }}
                                <span class="ms-2 variant-count-badge bg-white text-primary">{{ $variants->count() }}</span>
                            </div>
                        </div>
                    @endif
                    @foreach ($variants as $v)
                        @php
                            $variantAttrData = [];
                            foreach ($v->variantAttributes->sortBy(fn($va) => $va->attribute->urutan) as $va) {
                                $variantAttrData[] = [
                                    'attr' => $va->attribute->nama,
                                    'value' => $va->value->nama,
                                    'kode' => $va->value->kode,
                                ];
                            }
                        @endphp
                        <div class="col-md-6 col-lg-4 variant-row" data-sku="{{ strtolower($v->sku) }}"
                            data-barcode="{{ strtolower(optional($v->barcodeActive)->barcode) }}"
                            data-status="{{ $v->is_active }}" data-attrs='@json($variantAttrData)'
                            data-search="{{ strtolower($v->sku . ' ' . optional($v->barcodeActive)->barcode . ' ' . $v->variant_name . ' ' . collect($variantAttrData)->pluck('value')->join(' ') . ' ' . collect($variantAttrData)->pluck('kode')->join(' ')) }}"
                            @if ($hasDivisi) data-group="{{ strtolower(collect($variantAttrData)->firstWhere('attr', 'Divisi')['value'] ?? 'lainnya') }}" @endif>
                            
                            <div class="card h-100 border-0 rounded-4 shadow-sm" style="border: 1px solid #e2e8f0 !important; background-color: #ffffff;">
                                <!-- Card Header: Title and Status -->
                                <div class="card-header bg-white border-bottom-0 pt-3 pb-0 d-flex justify-content-between align-items-start gap-2">
                                    <div class="text-truncate">
                                        <h6 class="fw-bold text-dark mb-0 text-truncate" title="{{ $v->variant_label ?: '-' }}">
                                            @if ($v->variant_label)
                                                <span class="badge bg-light text-primary border" style="font-size: 0.8rem; font-weight: 600;">{{ $v->variant_label }}</span>
                                            @else
                                                <span class="text-muted fst-italic" style="font-size:0.8rem;">Varian Utama</span>
                                            @endif
                                        </h6>
                                        <div class="badge-sku mt-2" style="font-size: 0.8rem;">SKU: {{ $v->sku }}</div>
                                        <div class="badge-barcode mt-1" style="font-size: 0.75rem; color: #6b7280;">
                                            <i class="bi bi-upc me-1"></i>Barcode: {{ optional($v->barcodeActive)->barcode ?? '-' }}
                                        </div>
                                    </div>
                                    <span class="badge-status {{ $v->is_active == 'Y' ? 'active' : 'inactive' }}" style="font-size: 0.7rem; padding: 4px 10px; border-radius: 20px;">
                                        <i class="bi {{ $v->is_active == 'Y' ? 'bi-check-circle' : 'bi-x-circle' }} me-1"></i>{{ $v->is_active == 'Y' ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </div>

                                <!-- Card Body: Details Grid -->
                                <div class="card-body py-2">
                                    <div class="row g-2">
                                        <!-- Pricing and Reward -->
                                        <div class="{{ $showRewardPoints ? 'col-6' : 'col-12' }}">
                                            <small class="text-muted d-block" style="font-size: 0.7rem;">Harga Jual</small>
                                            <span class="fw-bold text-primary" style="font-size: 0.9rem;">Rp {{ number_format($v->harga_jual, 0, ',', '.') }}</span>
                                        </div>
                                        @if ($showRewardPoints)
                                            <div class="col-6">
                                                <small class="text-muted d-block" style="font-size: 0.7rem;">Reward Poin</small>
                                                <span class="fw-bold text-warning" style="font-size: 0.9rem;"><i class="bi bi-star-fill me-1"></i>{{ number_format($v->reward_points) }}</span>
                                            </div>
                                        @endif
                                        
                                        <!-- Inventory -->
                                        @if($v->track_stock)
                                            <div class="col-6 border-top pt-2">
                                                <small class="text-muted d-block" style="font-size: 0.7rem;">Stok Toko</small>
                                                <span class="fw-semibold text-dark" style="font-size: 0.85rem;">{{ number_format($v->stok_store ?? 0) }}</span>
                                            </div>
                                            <div class="col-6 border-top pt-2">
                                                <small class="text-muted d-block" style="font-size: 0.7rem;">Stok Gudang</small>
                                                <span class="fw-semibold text-dark" style="font-size: 0.85rem;">{{ number_format($v->stok_warehouse ?? 0) }}</span>
                                            </div>
                                        @endif

                                        <!-- FnB Specific Details -->
                                        @if ($isFnB)
                                            <div class="col-12 border-top pt-2 mt-2">
                                                <div class="p-2 bg-light rounded-3" style="font-size: 0.75rem;">
                                                    <div class="d-flex justify-content-between mb-1">
                                                        <span class="text-muted">Track Stock:</span>
                                                        <span class="fw-bold {{ $v->track_stock ? 'text-success' : 'text-warning' }}">
                                                            {{ $v->track_stock ? 'Ya' : 'Tidak' }}
                                                        </span>
                                                    </div>
                                                    <div class="d-flex justify-content-between mb-1">
                                                        <span class="text-muted">HPP Manual:</span>
                                                        <span class="fw-bold text-dark">Rp {{ number_format($v->cost_price_manual, 0, ',', '.') }}</span>
                                                    </div>
                                                    <div class="d-flex justify-content-between">
                                                        <span class="text-muted">Komisi:</span>
                                                        <span class="fw-bold text-info">
                                                            @if ($v->commission_type === 'global')
                                                                Global Tenant
                                                            @elseif ($v->commission_type === 'percentage')
                                                                {{ number_format($v->commission_rate) }}%
                                                            @else
                                                                Rp {{ number_format($v->commission_rate, 0, ',', '.') }}
                                                            @endif
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <!-- Card Footer: Actions -->
                                <div class="card-footer bg-white border-top-0 pt-0 pb-3 d-flex justify-content-end gap-1">
                                    <a href="{{ route('produk.variants.detail', [$product, $v]) }}"
                                        class="btn btn-outline-info btn-sm rounded-3 px-3" title="Lihat Detail">
                                        <i class="bi bi-eye me-1"></i> Detail
                                    </a>
                                    <button type="button" class="btn btn-outline-success btn-sm rounded-3 px-3 btn-edit-harga"
                                        data-bs-toggle="modal" data-bs-target="#modalEditHarga"
                                        data-id="{{ $v->id }}" data-sku="{{ $v->sku }}"
                                        data-barcode="{{ optional($v->barcodeActive)->barcode }}"
                                        data-harga="{{ $v->harga_jual }}"
                                        data-reward-points="{{ (int)$v->reward_points }}"
                                        @if ($isFnB)
                                            data-track-stock="{{ $v->track_stock ? 1 : 0 }}"
                                            data-cost-price-manual="{{ $v->cost_price_manual }}"
                                            data-commission-type="{{ $v->commission_type }}"
                                            data-commission-rate="{{ $v->commission_rate }}"
                                        @endif
                                        title="Edit Harga">
                                        <i class="bi bi-pencil-square me-1"></i> Edit
                                    </button>
                                    <button class="btn btn-outline-primary btn-sm rounded-3 px-3 btn-barcode" data-bs-toggle="modal"
                                        data-bs-target="#barcodeModal" data-sku="{{ $v->sku }}"
                                        data-id="{{ $v->id }}"
                                        data-barcode="{{ optional($v->barcodeActive)->barcode }}"
                                        data-variant="{{ $v->variant_label }}" title="Barcode">
                                        <i class="bi bi-upc-scan me-1"></i> Barcode
                                    </button>
                                </div>
                            </div>

                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>
    </div>

    {{-- Modal Barcode --}}
    <div class="modal fade" id="barcodeModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px; border:none;">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="bi bi-upc-scan me-2 text-primary"></i>Barcode Produk</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center py-4">
                    <div class="p-3 bg-light rounded-3 d-inline-block mb-3">
                        <img id="barcodeImage" src="" class="img-fluid" style="max-height:120px;">
                    </div>
                    <p class="fw-bold mb-1" id="barcodeSku" style="font-family:'Courier New',monospace;"></p>
                    <small class="text-muted" id="barcodeVariant"></small>
                </div>
                <div class="modal-footer border-0 flex-column gap-2 pt-0">
                    <input type="hidden" id="barcodeVariantId">
                    <div class="d-flex gap-2 w-100">
                        <a id="downloadBarcode" href="#" class="btn btn-success flex-fill rounded-3">
                            <i class="bi bi-download me-1"></i> Download
                        </a>
                        <a id="downloadBarcodeNoPrice" href="#"
                            class="btn btn-outline-success flex-fill rounded-3">
                            <i class="bi bi-download me-1"></i> Tanpa Harga
                        </a>
                    </div>
                    <button class="btn btn-outline-primary w-100 rounded-3" id="generateNewBarcode">
                        <i class="bi bi-arrow-repeat me-1"></i> Barcode Tidak Terbaca? Generate Baru
                    </button>
                    <button class="btn btn-light w-100 rounded-3" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Edit Harga --}}
    <div class="modal fade" id="modalEditHarga" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('produk.variants.updateHarga') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="variant_id" id="variant_id">
                <div class="modal-content" style="border-radius:16px; border:none;">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold"><i class="bi bi-tag-fill me-2 text-success"></i>Edit Harga Varian
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" style="font-size:0.85rem;">SKU</label>
                            <input type="text" class="form-control rounded-3 bg-light" id="variant_sku" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" style="font-size:0.85rem;">Barcode</label>
                            <input type="text" class="form-control rounded-3" id="variant_barcode" name="barcode">
                        </div>
                        <div class="mb-3">
                             <label class="form-label fw-semibold" style="font-size:0.85rem;">Harga Jual</label>
                             <div class="input-group">
                                 <span class="input-group-text bg-transparent rounded-start-3">Rp</span>
                                 <input type="number" class="form-control rounded-end-3" name="harga_jual"
                                     id="harga_jual" required>
                             </div>
                         </div>
                         @if ($showRewardPoints)
                             <div class="mb-3">
                                 <label class="form-label fw-semibold" style="font-size:0.85rem;">Reward Poin</label>
                                 <input type="number" name="reward_points" id="reward_points" class="form-control rounded-3" min="0">
                             </div>
                         @endif
                         @if ($isFnB)
                             <div class="mb-3">
                                 <label class="form-label fw-semibold" style="font-size:0.85rem;">Track Stock</label>
                                 <select class="form-select rounded-3" name="track_stock" id="variant_track_stock">
                                     <option value="1">Ya</option>
                                     <option value="0">Tidak</option>
                                 </select>
                             </div>
                             <div class="mb-3">
                                 <label class="form-label fw-semibold" style="font-size:0.85rem;">HPP Manual (Cost)</label>
                                 <div class="input-group">
                                     <span class="input-group-text bg-transparent rounded-start-3">Rp</span>
                                     <input type="number" class="form-control rounded-end-3" name="cost_price_manual" id="variant_cost_price_manual" min="0">
                                 </div>
                             </div>
                             <div class="mb-3">
                                 <label class="form-label fw-semibold" style="font-size:0.85rem;">Tipe Komisi</label>
                                 <select class="form-select rounded-3" name="commission_type" id="variant_commission_type">
                                     <option value="global">Global Tenant</option>
                                     <option value="percentage">Persentase</option>
                                     <option value="nominal">Nominal Flat</option>
                                 </select>
                             </div>
                             <div class="mb-3">
                                 <label class="form-label fw-semibold" style="font-size:0.85rem;">Rate Komisi</label>
                                 <input type="number" class="form-control rounded-3" name="commission_rate" id="variant_commission_rate" min="0" step="any">
                             </div>
                         @endif
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-3 px-4"
                            data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary rounded-3 px-4">
                            <i class="bi bi-check-lg me-1"></i>Simpan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Batch & Expired Date --}}
    <div class="modal fade" id="modalEditBatch" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" id="formEditBatch" action="">
                @csrf
                @method('PUT')
                <div class="modal-content" style="border-radius:16px; border:none;">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold">
                            <i class="bi bi-calendar-check me-2 text-primary"></i>Edit Batch & Expired Date
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="p-3 bg-light rounded-3 mb-3" style="font-size: 0.85rem;">
                            <div><strong>Varian:</strong> <span id="editBatchVariant">-</span></div>
                            <div><strong>Posisi / Sisa Stok:</strong> <span id="editBatchPosisi">-</span> (<span id="editBatchQty">-</span>)</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" style="font-size:0.85rem;">No. Batch</label>
                            <input type="text" class="form-control rounded-3" name="batch_number" id="editBatchNumber"
                                maxlength="100" placeholder="Kosongkan jika tanpa batch">
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold" style="font-size:0.85rem;">Expired Date</label>
                            <input type="date" class="form-control rounded-3" name="expired_date" id="editBatchExpiredDate"
                                min="2000-01-01" max="2099-12-31">
                            <small class="text-muted d-block mt-1">
                                Tahun valid antara 2000–2099. Kosongkan jika produk tidak memiliki expired date.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary rounded-3 px-4">
                            <i class="bi bi-check-lg me-1"></i>Simpan Perubahan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        const isFnB = {{ $isFnB ? 'true' : 'false' }};

        document.addEventListener('DOMContentLoaded', function() {
            // === Filter Logic ===
            const searchInput = document.getElementById('filterSearch');
            const statusSelect = document.getElementById('filterStatus');
            const attrSelects = document.querySelectorAll('.filter-attribute');
            const btnReset = document.getElementById('btnResetFilter');
            const filteredCountEl = document.getElementById('filteredCount');
            const rows = document.querySelectorAll('.variant-row');
            const groupHeaders = document.querySelectorAll('.group-header');

            function applyFilters() {
                const searchVal = searchInput.value.toLowerCase().trim();
                const statusVal = statusSelect.value;

                const attrFilters = {};
                attrSelects.forEach(sel => {
                    if (sel.value) {
                        attrFilters[sel.dataset.attribute] = sel.value;
                    }
                });

                let visibleCount = 0;
                const visibleGroups = new Set();

                rows.forEach(row => {
                    const matchesSearch = !searchVal || row.dataset.search.includes(searchVal);
                    const matchesStatus = !statusVal || row.dataset.status === statusVal;

                    let matchesAttrs = true;
                    if (Object.keys(attrFilters).length > 0) {
                        const attrs = JSON.parse(row.dataset.attrs);
                        for (const [attrName, attrKode] of Object.entries(attrFilters)) {
                            const found = attrs.find(a => a.attr === attrName && a.kode === attrKode);
                            if (!found) {
                                matchesAttrs = false;
                                break;
                            }
                        }
                    }

                    const visible = matchesSearch && matchesStatus && matchesAttrs;
                    row.style.display = visible ? '' : 'none';
                    if (visible) {
                        visibleCount++;
                        if (row.dataset.group) visibleGroups.add(row.dataset.group);
                    }
                });

                // Show/hide group headers
                groupHeaders.forEach(gh => {
                    gh.style.display = visibleGroups.has(gh.dataset.group) ? '' : 'none';
                });

                filteredCountEl.textContent = visibleCount + ' varian';

                // Show "no results" message
                let noResultsRow = document.getElementById('noResultsRow');
                if (visibleCount === 0) {
                    if (!noResultsRow) {
                        const container = document.getElementById('variantListContainer');
                        const div = document.createElement('div');
                        div.id = 'noResultsRow';
                        div.className = 'col-12 text-center py-5 text-muted';
                        div.innerHTML = `<i class="bi bi-search" style="font-size: 2rem; display: block; margin-bottom: 8px;"></i>Tidak ada varian yang cocok dengan filter`;
                        container.appendChild(div);
                    }
                    noResultsRow = document.getElementById('noResultsRow');
                    noResultsRow.style.display = '';
                } else if (noResultsRow) {
                    noResultsRow.style.display = 'none';
                }

                updateActiveFilters();
            }

            function updateActiveFilters() {
                const container = document.getElementById('activeFilters');
                let html = '';
                if (searchInput.value) {
                    html +=
                        `<span class="filter-badge active"><i class="bi bi-search"></i>"${searchInput.value}"<i class="bi bi-x-lg ms-1" data-clear="search"></i></span> `;
                }
                if (statusSelect.value) {
                    html +=
                        `<span class="filter-badge active"><i class="bi bi-circle-fill" style="font-size:6px;"></i>${statusSelect.value === 'Y' ? 'Aktif' : 'Nonaktif'}<i class="bi bi-x-lg ms-1" data-clear="status"></i></span> `;
                }
                attrSelects.forEach(sel => {
                    if (sel.value) {
                        html +=
                            `<span class="filter-badge active"><i class="bi bi-tag"></i>${sel.dataset.attribute}: ${sel.options[sel.selectedIndex].text}<i class="bi bi-x-lg ms-1" data-clear="attr" data-attr="${sel.dataset.attribute}"></i></span> `;
                    }
                });
                container.innerHTML = html;

                container.querySelectorAll('[data-clear]').forEach(btn => {
                    btn.addEventListener('click', function(e) {
                        e.stopPropagation();
                        const type = this.dataset.clear;
                        if (type === 'search') {
                            searchInput.value = '';
                        } else if (type === 'status') {
                            statusSelect.value = '';
                        } else if (type === 'attr') {
                            const attrName = this.dataset.attr;
                            attrSelects.forEach(s => {
                                if (s.dataset.attribute === attrName) s.value = '';
                            });
                        }
                        applyFilters();
                    });
                });
            }

            searchInput.addEventListener('input', applyFilters);
            statusSelect.addEventListener('change', applyFilters);
            attrSelects.forEach(sel => sel.addEventListener('change', applyFilters));

            btnReset.addEventListener('click', function() {
                searchInput.value = '';
                statusSelect.value = '';
                attrSelects.forEach(sel => sel.value = '');
                applyFilters();
            });

            // === Modal Edit Harga ===
            const modalEditHarga = document.getElementById('modalEditHarga');
            modalEditHarga.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const showRewardPoints = {{ $showRewardPoints ? 'true' : 'false' }};
                document.getElementById('variant_id').value = button.getAttribute('data-id');
                document.getElementById('harga_jual').value = parseInt(button.getAttribute('data-harga'));
                document.getElementById('variant_sku').value = button.getAttribute('data-sku');
                document.getElementById('variant_barcode').value = button.getAttribute('data-barcode');

                if (showRewardPoints) {
                    document.getElementById('reward_points').value = button.getAttribute('data-reward-points') ? parseInt(button.getAttribute('data-reward-points')) : 0;
                }

                if (isFnB) {
                    document.getElementById('variant_track_stock').value = button.getAttribute('data-track-stock');
                    document.getElementById('variant_cost_price_manual').value = button.getAttribute('data-cost-price-manual');
                    document.getElementById('variant_commission_type').value = button.getAttribute('data-commission-type');
                    document.getElementById('variant_commission_rate').value = button.getAttribute('data-commission-rate');
                }
            });

            // === Modal Edit Batch & Expired Date ===
            const modalEditBatch = document.getElementById('modalEditBatch');
            if (modalEditBatch) {
                const editBatchRouteTemplate = "{{ route('stock-batches.update-info', ['batch' => '__BATCH_ID__']) }}";
                modalEditBatch.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const batchId = button.getAttribute('data-batch-id');
                    document.getElementById('formEditBatch').action = editBatchRouteTemplate.replace('__BATCH_ID__', encodeURIComponent(batchId));
                    document.getElementById('editBatchVariant').innerText = button.getAttribute('data-variant') || '-';
                    document.getElementById('editBatchPosisi').innerText = button.getAttribute('data-posisi') || '-';
                    document.getElementById('editBatchQty').innerText = button.getAttribute('data-qty') || '-';
                    document.getElementById('editBatchNumber').value = button.getAttribute('data-batch-number') || '';
                    document.getElementById('editBatchExpiredDate').value = button.getAttribute('data-expired-date') || '';
                });
            }

            // === Modal Barcode ===
            document.querySelectorAll('.btn-barcode').forEach(btn => {
                btn.addEventListener('click', function() {
                    const barcode = this.dataset.barcode;
                    const variant = this.dataset.variant;
                    const sku = this.dataset.sku;
                    const variantId = this.dataset.id;

                    document.getElementById('barcodeImage').src =
                        `/barcode/image/${encodeURIComponent(barcode)}`;
                    document.getElementById('downloadBarcode').href =
                        `/barcode/label/40x30/${encodeURIComponent(variantId)}`;
                    document.getElementById('downloadBarcodeNoPrice').href =
                        `/barcode/label/40x30/${encodeURIComponent(variantId)}/0`;
                    document.getElementById('barcodeSku').innerText = sku;
                    document.getElementById('barcodeVariant').innerText = variant;
                    document.getElementById('barcodeVariantId').value = variantId;
                });
            });

            // === Generate New Barcode ===
            document.getElementById('generateNewBarcode').addEventListener('click', function() {
                const variantId = document.querySelector('#barcodeVariantId').value;

                fetch(`/produk/variants/${encodeURIComponent(variantId)}/generate-barcode`, {
                        method: 'GET',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')
                                .getAttribute('content'),
                            'Content-Type': 'application/json'
                        }
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('Success', 'Barcode baru berhasil digenerate: ' + data.barcode,
                                'success');
                            document.getElementById('barcodeImage').src =
                                `/barcode/image/${encodeURIComponent(data.barcode)}`;
                            document.getElementById('barcodeSku').innerText = data.sku;
                            document.getElementById('downloadBarcode').href =
                                `/barcode/label/40x30/${encodeURIComponent(variantId)}`;
                            document.getElementById('downloadBarcodeNoPrice').href =
                                `/barcode/label/40x30/${encodeURIComponent(variantId)}/0`;
                        } else {
                            Swal.fire('Error', data.message || 'Gagal generate barcode baru', 'error');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire('Error', 'Terjadi kesalahan saat generate barcode baru', 'error');
                    });
            });

            // === Hapus Produk Current ===
            const btnDeleteCurrentProduct = document.getElementById('btn-delete-current-product');
            if (btnDeleteCurrentProduct) {
                btnDeleteCurrentProduct.addEventListener('click', function() {
                    Swal.fire({
                        title: 'Hapus Produk?',
                        html: `Apakah Anda yakin ingin menghapus produk <strong>"{{ addslashes($product->nama_produk) }}"</strong>?<br><small class="text-muted">Jika belum ada transaksi, produk akan dihapus permanen. Jika sudah ada transaksi, produk akan diarsipkan (soft delete) sehingga tidak muncul lagi di POS.</small>`,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#dc3545',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: '<i class="bi bi-trash"></i> Ya, Hapus',
                        cancelButtonText: 'Batal',
                        reverseButtons: true
                    }).then((result) => {
                        if (result.isConfirmed) {
                            Swal.fire({
                                title: 'Memproses...',
                                text: 'Sedang menghapus produk...',
                                allowOutsideClick: false,
                                didOpen: () => {
                                    Swal.showLoading();
                                }
                            });

                            fetch('{{ route('produk.destroy', $product->id) }}', {
                                method: 'DELETE',
                                headers: {
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                    'Accept': 'application/json',
                                    'Content-Type': 'application/json'
                                }
                            })
                            .then(r => r.json())
                            .then(res => {
                                if (res.success) {
                                    Swal.fire({
                                        title: 'Berhasil!',
                                        text: res.message,
                                        icon: 'success'
                                    }).then(() => {
                                        window.location.href = '{{ route('produk.index') }}';
                                    });
                                } else {
                                    Swal.fire('Gagal', res.message || 'Gagal menghapus produk.', 'error');
                                }
                            })
                            .catch(err => {
                                Swal.fire('Gagal', 'Terjadi kesalahan sistem: ' + err.message, 'error');
                            });
                        }
                    });
                });
            }
        });
    </script>
@endpush
