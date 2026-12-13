<?php

namespace App\Exports;

use App\Exports\Sheets\LaporanHarianCategorySheet;
use App\Exports\Sheets\LaporanHarianProductSheet;
use App\Exports\Sheets\LaporanHarianVariantSheet;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LaporanHarianExport implements WithMultipleSheets
{
    protected $mulai;
    protected $akhir;
    protected $categoryId;
    protected $viewType;
    protected $tenantFilter;

    public function __construct($mulai, $akhir, $categoryId = null, $viewType = 'all', $tenantFilter = null)
    {
        $this->mulai = $mulai;
        $this->akhir = $akhir;
        $this->categoryId = $categoryId;
        $this->viewType = $viewType ?: 'all';
        $this->tenantFilter = trim((string) $tenantFilter);
    }

    public static function applyTenantFilterToItems($query, ?string $tenantFilter): void
    {
        $tenantFilter = trim((string) $tenantFilter);
        if ($tenantFilter === '') {
            return;
        }

        if ($tenantFilter === 'own') {
            $query->where(function ($q) {
                $q->whereNull('product_variant_id')
                    ->orWhereHas('variant.product', fn($p) => $p->whereNull('tenant_id'));
            });
        } elseif ($tenantFilter === 'all_tenants') {
            $query->whereHas('variant.product', fn($p) => $p->whereNotNull('tenant_id'));
        } elseif (ctype_digit($tenantFilter)) {
            $tenantId = (int) $tenantFilter;
            $query->whereHas('variant.product', fn($p) => $p->where('tenant_id', $tenantId));
        }
    }

    public static function applyTenantFilterToSales($salesQuery, ?string $tenantFilter): void
    {
        $tenantFilter = trim((string) $tenantFilter);
        if ($tenantFilter === '') {
            return;
        }

        if ($tenantFilter === 'own') {
            $salesQuery->whereHas('items', function ($iq) {
                $iq->whereNull('product_variant_id')
                    ->orWhereHas('variant.product', fn($p) => $p->whereNull('tenant_id'));
            });
        } elseif ($tenantFilter === 'all_tenants') {
            $salesQuery->whereHas('items.variant.product', fn($p) => $p->whereNotNull('tenant_id'));
        } elseif (ctype_digit($tenantFilter)) {
            $tenantId = (int) $tenantFilter;
            $salesQuery->whereHas('items.variant.product', fn($p) => $p->where('tenant_id', $tenantId));
        }
    }

    public function sheets(): array
    {
        if ($this->viewType === 'produk') {
            return [
                new LaporanHarianProductSheet($this->mulai, $this->akhir, $this->categoryId, $this->tenantFilter),
            ];
        }

        if ($this->viewType === 'kategori') {
            return [
                new LaporanHarianCategorySheet($this->mulai, $this->akhir, $this->categoryId, $this->tenantFilter),
            ];
        }

        if ($this->viewType === 'varian') {
            return [
                new LaporanHarianVariantSheet($this->mulai, $this->akhir, $this->categoryId, $this->tenantFilter),
            ];
        }

        // Default: Export all 3 sheets in one comprehensive Excel workbook
        return [
            new LaporanHarianProductSheet($this->mulai, $this->akhir, $this->categoryId, $this->tenantFilter),
            new LaporanHarianCategorySheet($this->mulai, $this->akhir, $this->categoryId, $this->tenantFilter),
            new LaporanHarianVariantSheet($this->mulai, $this->akhir, $this->categoryId, $this->tenantFilter),
        ];
    }
}
