@extends('layouts.main.main')
@section('title', 'Laporan Penjualan')

@section('breadcrumb')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Laporan</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="#"><i class="bx bx-home-alt"></i> Laporan Harian</a></li>
                </ol>
            </nav>
        </div>
    </div>
@endsection

@section('content')
    <div class="container-fluid">
        @if (session('error'))
            <div class="alert alert-danger">
                {{ session('error') }}
            </div>
        @endif
        <div class="row">
            <div class="col-sm-12">
                <div class="card rounded-4 p-2">
                    <div class="card-header d-flex justify-content-between align-items-center mb-3 flex-wrap">
                        <div class="d-flex align-items-start">
                            <img src={{ asset('assets/images/alazca_logo.png') }} alt="Logo"
                                style="width: 35px; height: 35px;" class="me-2 mt-1">
                            <div>
                                <h5 class="fw-bold mb-0" style="color: #7c3aed">Laporan Harian</h5>
                                <small class="text-muted">{{ session('store_name') }}</small>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <form id="searchForm" method="POST">
                            @csrf
                            <div class="row g-2 align-items-end">
                                <div class="col-md-{{ !empty($isFnB) ? '4' : '5' }} col-sm-12">
                                    <label for="datefilter" class="form-label fw-semibold small mb-1">Periode Tanggal & Jam</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="bx bx-calendar"></i></span>
                                        <input type="text" name="date_filter" id="datefilter" class="form-control"
                                            required placeholder="Pilih tanggal dan jam">
                                    </div>
                                </div>
                                <div class="col-md-{{ !empty($isFnB) ? '3' : '4' }} col-sm-12">
                                    <label for="category_filter" class="form-label fw-semibold small mb-1">Filter Kategori</label>
                                    <select name="category_id" id="category_filter" class="form-select">
                                        <option value="">-- Semua Kategori --</option>
                                        @if(isset($categories) && count($categories))
                                            @foreach ($categories as $cat)
                                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                                @if (!empty($isFnB))
                                    <div class="col-md-3 col-sm-12">
                                        <label for="tenant_filter" class="form-label fw-semibold small mb-1">Pemilik / Tenant</label>
                                        <select name="tenant_filter" id="tenant_filter" class="form-select">
                                            <option value="">-- Semua (Store + Tenant) --</option>
                                            <option value="own">Milik Sendiri (Non-Tenant)</option>
                                            <option value="all_tenants">Semua Tenant Saja</option>
                                            @if (isset($tenants) && count($tenants))
                                                @foreach ($tenants as $t)
                                                    <option value="{{ $t->id }}">Tenant: {{ $t->nama_tenant }}</option>
                                                @endforeach
                                            @endif
                                        </select>
                                    </div>
                                @endif
                                <div class="col-md-{{ !empty($isFnB) ? '2' : '3' }} col-sm-12">
                                    <button class="btn btn-primary w-100 fw-semibold" type="button" id="searchBtn">
                                        <i class="fa fa-search me-1"></i> Tampilkan
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div id="dataContainer" style="margin-top: 15px;">
                        <!-- Data hasil pencarian akan ditampilkan di sini -->
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css">
@endpush

@push('scripts')
    <script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
    <script>
        $(function() {
            var start = moment().startOf('day');
            var end = moment().endOf('day');

            $('#datefilter').daterangepicker({
                startDate: start,
                endDate: end,
                timePicker: true,
                timePicker24Hour: true,
                timePickerIncrement: 1,
                alwaysShowCalendars: true,
                ranges: {
                    'Hari Ini': [moment().startOf('day'), moment().endOf('day')],
                    'Kemarin': [moment().subtract(1, 'days').startOf('day'), moment().subtract(1, 'days').endOf('day')],
                    '7 Hari Terakhir': [moment().subtract(6, 'days').startOf('day'), moment().endOf('day')],
                    '30 Hari Terakhir': [moment().subtract(29, 'days').startOf('day'), moment().endOf('day')],
                    'Bulan Ini': [moment().startOf('month').startOf('day'), moment().endOf('month').endOf('day')],
                    'Bulan Lalu': [moment().subtract(1, 'month').startOf('month').startOf('day'), moment().subtract(1, 'month').endOf('month').endOf('day')]
                },
                locale: {
                    format: 'YYYY-MM-DD HH:mm',
                    separator: ' - ',
                    applyLabel: 'Terapkan',
                    cancelLabel: 'Batal',
                    customRangeLabel: 'Pilih Manual',
                    daysOfWeek: ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'],
                    monthNames: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                                 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
                    firstDay: 1
                }
            });

            // Set default value in input
            $('#datefilter').val(start.format('YYYY-MM-DD HH:mm') + ' - ' + end.format('YYYY-MM-DD HH:mm'));

            $('#datefilter').on('apply.daterangepicker', function(ev, picker) {
                $(this).val(picker.startDate.format('YYYY-MM-DD HH:mm') + ' - ' + picker.endDate.format('YYYY-MM-DD HH:mm'));
            });

            // Auto-load data hari ini
            loadData(start.format('YYYY-MM-DD HH:mm'), end.format('YYYY-MM-DD HH:mm'));

            $('#searchForm').on('submit', function(e) {
                e.preventDefault();
                $('#searchBtn').trigger('click');
            });

            // Handle button search
            $('#searchBtn').click(function() {
                var datefilter = $('#datefilter').val();
                if (!datefilter) {
                    alert('Silakan pilih periode tanggal dan jam terlebih dahulu');
                    return;
                }
                var dates = datefilter.split(' - ');
                var mulai = dates[0] ? dates[0].trim() : '';
                var akhir = dates[1] ? dates[1].trim() : mulai;
                loadData(mulai, akhir);
            });

            // Auto reload when category or tenant filter changes
            $('#category_filter, #tenant_filter').change(function() {
                $('#searchBtn').trigger('click');
            });

            function loadData(mulai, akhir, categoryId, tenantFilter) {
                categoryId = categoryId !== undefined ? categoryId : $('#category_filter').val();
                tenantFilter = tenantFilter !== undefined ? tenantFilter : ($('#tenant_filter').length ? $('#tenant_filter').val() : '');
                $('#dataContainer').html(
                    '<div class="text-center py-5"><i class="fa fa-spinner fa-spin fa-2x text-primary"></i><div class="mt-2 text-muted small">Memuat laporan...</div></div>');

                $.ajax({
                    url: "{{ route('laporan.harian.data') }}",
                    type: "POST",
                    data: {
                        _token: $('input[name="_token"]').val(),
                        mulai: mulai,
                        akhir: akhir,
                        category_id: categoryId,
                        tenant_filter: tenantFilter
                    },
                    success: function(response) {
                        $('#dataContainer').html(response);
                    },
                    error: function(xhr) {
                        $('#dataContainer').html('<div class="alert alert-danger">Terjadi kesalahan: ' +
                            xhr.statusText + '</div>');
                    }
                });
            }
        });
    </script>
@endpush
