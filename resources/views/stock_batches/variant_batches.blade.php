@extends('layouts.main.main')
@section('title', 'Daftar Batch - ' . ($variant->product->nama_produk ?? ''))

@section('content')
<div class="row">
    <div class="col-12">
        <div class="page-title-box">
            <div class="page-title-right">
                <a href="{{ route('stock-batches.index') }}" class="btn btn-secondary"><i class="mdi mdi-arrow-left"></i> Kembali</a>
            </div>
            <h4 class="page-title">Daftar Batch: {{ $variant->product->nama_produk ?? '' }} {{ $variant->variant_name ? '- '.$variant->variant_name : '' }}</h4>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-body">
                <form method="GET" action="{{ route('stock-batches.variant-batches', $variant->id) }}" class="mb-4">
                    <div class="row">
                        <div class="col-md-4 mb-2">
                            <label>Posisi</label>
                            <select name="posisi" class="form-select">
                                <option value="">Semua Posisi</option>
                                <option value="warehouse" {{ request('posisi') == 'warehouse' ? 'selected' : '' }}>Gudang Utama (Warehouse)</option>
                                <option value="store" {{ request('posisi') == 'store' ? 'selected' : '' }}>Toko (Store)</option>
                            </select>
                        </div>
                        <div class="col-md-4 mb-2">
                            <label>Sumber</label>
                            <select name="sumber" class="form-select">
                                <option value="">Semua Sumber</option>
                                <option value="purchase" {{ request('sumber') == 'purchase' ? 'selected' : '' }}>Pembelian</option>
                                <option value="transfer" {{ request('sumber') == 'transfer' ? 'selected' : '' }}>Transfer</option>
                                <option value="opname" {{ request('sumber') == 'opname' ? 'selected' : '' }}>Opname</option>
                                <option value="adjust" {{ request('sumber') == 'adjust' ? 'selected' : '' }}>Adjustment</option>
                            </select>
                        </div>
                        <div class="col-md-4 mb-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100"><i class="mdi mdi-filter"></i> Filter</button>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-centered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Tanggal Masuk</th>
                                <th>No. Batch</th>
                                <th>Expired Date</th>
                                <th>Posisi</th>
                                <th>Sumber</th>
                                <th>Qty Awal</th>
                                <th>Qty Sisa</th>
                                <th>Harga Modal (Rp)</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($batches as $batch)
                            <tr>
                                <td>{{ $batch->tanggal_masuk?->format('d/m/Y') }}</td>
                                <td><code>{{ $batch->batch_number ?: 'Tanpa Batch' }}</code></td>
                                <td>
                                    @if($batch->expired_date)
                                        <span class="{{ $batch->expired_status === 'expired' ? 'text-danger fw-bold' : '' }}">
                                            {{ $batch->expired_date->format('d/m/Y') }}
                                        </span>
                                        @if($batch->expired_status === 'expired')
                                            <span class="badge bg-danger ms-1">Kadaluarsa</span>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    @if($batch->posisi == 'warehouse')
                                        <span class="badge bg-info">Gudang Utama</span>
                                    @else
                                        <span class="badge bg-primary">Toko</span>
                                    @endif
                                </td>
                                <td><span class="badge bg-secondary">{{ strtoupper($batch->sumber) }}</span></td>
                                <td>{{ number_format($batch->qty_awal) }}</td>
                                <td>{{ number_format($batch->qty_sisa) }}</td>
                                <td class="text-end fw-bold">{{ number_format($batch->harga_beli, 0, ',', '.') }}</td>
                                <td>
                                    <a href="{{ route('stock-batches.show', $batch->id) }}" class="btn btn-sm btn-info">
                                        <i class="mdi mdi-eye"></i> Detail & Edit
                                    </a>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-3">Tidak ada data batch ditemukan.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                
                <div class="mt-3">
                    {{ $batches->links('pagination::bootstrap-5') }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
