@extends('admin.layouts.app')
@section('title', 'Inward Stock (Goods Received Notes)')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-1"><i class="fas fa-boxes-packing me-2 text-success"></i> Inward Stock Management (GRN)</h2>
        <p class="text-muted mb-0">Record incoming stock from vendors, create batches with expiry dates, calculate landed costs, and update live store inventory.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.inventory.batches') }}" class="btn btn-outline-info"><i class="fas fa-clock-rotate-left me-1"></i> Inventory & Expiry Date</a>
        <a href="{{ route('admin.inward.create') }}" class="btn btn-success"><i class="fas fa-plus me-1"></i> New Inward Entry</a>
    </div>
</div>

<div class="card mb-4 shadow-sm border-0 border-start border-success border-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-3">
            <div>
                <h5 class="mb-1"><i class="fas fa-file-excel me-2 text-success"></i>Bulk Inward Excel Upload</h5>
                <p class="text-muted small mb-1">Upload an <strong>.xlsx</strong> or <strong>.csv</strong> file with one row per product/packaging/batch. Matching <strong>vendor_name</strong> and <strong>vendor_invoice_no</strong> rows automatically group into a single GRN.</p>
                <div class="small text-muted">
                    <i class="fas fa-circle-info me-1 text-success"></i>
                    <strong>Required:</strong> <code>product</code> (name or SKU), <code>received_qty</code> (or <code>qty</code>), <code>purchase_rate</code>, and <code>vendor_name</code> (or select Default Vendor below).
                    <span class="ms-1"><strong>Auto-filled if blank/omitted:</strong> <code>vendor_invoice_no</code>, <code>payment_status</code>, <code>packaging</code> (for single-size products), <code>batch_number</code>, <code>mfg_date</code>, <code>expiry_date</code>, <code>accepted_qty</code>, <code>mrp</code>, <code>gst_rate</code>.</span>
                </div>
            </div>
            <a href="{{ route('admin.inward.importTemplate') }}" class="btn btn-outline-success text-nowrap">
                <i class="fas fa-download me-1"></i> Download Excel Template (with Product &amp; Vendor Guide)
            </a>
        </div>

        <form method="POST" action="{{ route('admin.inward.importStore') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Default Vendor <span class="text-muted fw-normal">(if not in Excel)</span></label>
                <select name="default_vendor_id" class="form-select form-select-sm">
                    <option value="">Use vendor_name column from Excel</option>
                    @foreach($vendors as $v)
                        <option value="{{ $v->id }}" @selected(old('default_vendor_id') == $v->id)>{{ $v->display_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Default Payment <span class="text-muted fw-normal">(if omitted)</span></label>
                <select name="default_payment_status" class="form-select form-select-sm">
                    <option value="unpaid" @selected(old('default_payment_status', 'unpaid') === 'unpaid')>Unpaid</option>
                    <option value="paid" @selected(old('default_payment_status') === 'paid')>Paid</option>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold mb-1">Excel / CSV File <span class="text-danger">*</span></label>
                <input type="file" name="file" class="form-control form-control-sm" accept=".xlsx,.csv,.txt" required>
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-success btn-sm py-2 text-nowrap"><i class="fas fa-upload me-1"></i> Import &amp; Update Stock</button>
            </div>
        </form>

        @if($errors->has('file'))
            <div class="alert alert-danger mt-3 mb-0 small">
                <strong>Please fix the following in your Excel file:</strong>
                <ul class="mb-0 mt-1 ps-3">
                    @foreach(array_filter(explode("\n", $errors->first('file'))) as $errLine)
                        <li>{{ $errLine }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</div>

<div class="card mb-4 shadow-sm border-0 border-start border-primary border-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <div>
                <h5 class="mb-1"><i class="fas fa-file-export me-2 text-primary"></i>Export Inward Stock Report (Excel)</h5>
                <p class="text-muted small mb-0">Download `.xlsx` inward stock sheets by <strong>Per Day, Weekly, Monthly, Yearly</strong>, or custom dates for <strong>All Products</strong> or <strong>Individual / Selected Product(s)</strong>.</p>
            </div>
        </div>
        <form method="GET" action="{{ route('admin.inward.export') }}" class="row g-2 align-items-end mt-1" id="inwardExportForm">
            @include('admin.partials.export_period_controls', ['exportPrefix' => 'inwardExport', 'defaultPeriod' => 'monthly'])

            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-bold mb-1">Products (All or Selected)</label>
                <div class="dropdown w-100">
                    <button type="button" class="form-select form-select-sm text-start text-truncate" id="inwardProductPickerBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                        All Products
                    </button>
                    <div class="dropdown-menu p-2 shadow w-100" aria-labelledby="inwardProductPickerBtn" style="min-width: 280px;">
                        <input type="text" class="form-control form-control-sm mb-2" id="inwardProductSearch" placeholder="Search product...">
                        <div class="d-flex justify-content-between align-items-center mb-2 px-1">
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="inwardProductsClearBtn">All Products</button>
                            <small class="text-muted" id="inwardProductsCountHint">0 selected</small>
                        </div>
                        <div class="overflow-auto border rounded p-1" style="max-height: 220px;" id="inwardProductCheckboxList">
                            @foreach($products as $prod)
                                <label class="dropdown-item rounded px-2 py-1 d-flex align-items-center gap-2 small text-wrap inward-product-option" style="cursor: pointer;">
                                    <input type="checkbox" class="form-check-input mt-0 inward-product-checkbox" name="product_ids[]" value="{{ $prod->id }}" data-name="{{ $prod->name }}">
                                    <span>{{ $prod->name }} @if($prod->sku)<span class="text-muted">({{ $prod->sku }})</span>@endif</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-bold mb-1">Vendor (Optional)</label>
                <select name="vendor_id" class="form-select form-select-sm">
                    <option value="">All Vendors</option>
                    @foreach($vendors as $v)
                        <option value="{{ $v->id }}" @selected(request('vendor_id') == $v->id)>{{ $v->display_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2 col-sm-6">
                <button type="submit" class="btn btn-success btn-sm w-100 fw-semibold py-2">
                    <i class="fas fa-file-excel me-1"></i> Export Excel
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const pickerBtn = document.getElementById('inwardProductPickerBtn');
    const searchInput = document.getElementById('inwardProductSearch');
    const clearBtn = document.getElementById('inwardProductsClearBtn');
    const countHint = document.getElementById('inwardProductsCountHint');
    const checkboxes = Array.from(document.querySelectorAll('.inward-product-checkbox'));

    function refreshProductPickerLabel() {
        const selected = checkboxes.filter((cb) => cb.checked);
        if (countHint) countHint.textContent = selected.length ? `${selected.length} selected` : 'All products';
        if (!pickerBtn) return;
        if (selected.length === 0) {
            pickerBtn.textContent = 'All Products';
        } else if (selected.length === 1) {
            pickerBtn.textContent = selected[0].dataset.name || '1 Product Selected';
        } else {
            pickerBtn.textContent = `${selected.length} Products Selected`;
        }
    }

    checkboxes.forEach((cb) => cb.addEventListener('change', refreshProductPickerLabel));

    clearBtn?.addEventListener('click', function () {
        checkboxes.forEach((cb) => { cb.checked = false; });
        refreshProductPickerLabel();
    });

    searchInput?.addEventListener('input', function () {
        const term = this.value.trim().toLowerCase();
        document.querySelectorAll('.inward-product-option').forEach((row) => {
            const matches = row.textContent.toLowerCase().includes(term);
            row.classList.toggle('d-none', !matches);
        });
    });

    refreshProductPickerLabel();
});
</script>
@endpush

<div class="card mb-4 shadow-sm border-0">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control" placeholder="Search by GRN #, Invoice #, or Vendor..." value="{{ request('search') }}">
            </div>
            <div class="col-md-3">
                <select name="vendor_id" class="form-select">
                    <option value="">All Vendors</option>
                    @foreach($vendors as $v)
                        <option value="{{ $v->id }}" @selected(request('vendor_id') == $v->id)>{{ $v->display_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}" title="Received from date">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary px-3"><i class="fas fa-filter me-1"></i> Filter</button>
                <a href="{{ route('admin.inward.index') }}" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>GRN Number</th>
                    <th>Vendor</th>
                    <th>Vendor Invoice</th>
                    <th>Received Date</th>
                    <th class="text-center">Accepted Items</th>
                    <th>Taxable Value</th>
                    <th>GST Amount</th>
                    <th>Freight / Landed</th>
                    <th>Total Landed Cost</th>
                    <th class="text-center">Payment</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($grns as $grn)
                <tr>
                    <td>
                        <a href="{{ route('admin.inward.show', $grn) }}" class="fw-bold font-monospace text-primary text-decoration-none">
                            {{ $grn->grn_number }}
                        </a>
                        @if($grn->receiver)
                            <div class="small text-muted">By: {{ $grn->receiver->name }}</div>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $grn->vendor?->display_name }}</strong>
                        @if($grn->vendor?->gstin)
                            <div class="small text-muted font-monospace">{{ $grn->vendor->gstin }}</div>
                        @endif
                    </td>
                    <td>
                        @if($grn->vendor_invoice_no)
                            <span class="badge bg-light text-dark border font-monospace">{{ $grn->vendor_invoice_no }}</span>
                            @if($grn->invoice_date)<div class="small text-muted">{{ $grn->invoice_date->format('d M, Y') }}</div>@endif
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                    <td>{{ $grn->received_date->format('d M, Y') }}</td>
                    <td class="text-center">
                        <span class="badge bg-success bg-opacity-10 text-success fw-bold px-2 py-1">
                            {{ $grn->items->sum('accepted_qty') }} units
                        </span>
                        <div class="small text-muted">{{ $grn->items->count() }} line item(s)</div>
                    </td>
                    <td>₹{{ number_format($grn->total_items_taxable, 2) }}</td>
                    <td>₹{{ number_format($grn->total_tax_amount, 2) }}</td>
                    <td>
                        @php $expenses = $grn->total_landed_expenses; @endphp
                        @if($expenses > 0)
                            <span class="text-primary">+₹{{ number_format($expenses, 2) }}</span>
                        @else
                            <span class="text-muted">₹0</span>
                        @endif
                    </td>
                    <td>
                        <strong class="text-success fs-6">₹{{ number_format($grn->total_landed_cost, 2) }}</strong>
                    </td>
                    <td class="text-center">
                        @if($grn->payment_status === 'paid' || $grn->purchaseBill?->payment_status === 'paid')
                            <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Paid</span>
                        @else
                            <span class="badge bg-danger"><i class="fas fa-clock me-1"></i>Not Paid</span>
                        @endif
                    </td>
                    <td class="text-center">
                        <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Stock Verified</span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('admin.inward.show', $grn) }}" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-eye me-1"></i> View Details
                        </a>
                        <a href="{{ route('admin.inward.edit', $grn) }}" class="btn btn-sm btn-outline-warning" title="Edit inward entry">
                            <i class="fas fa-edit"></i>
                        </a>
                        <a href="{{ route('admin.inward.print', $grn) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Print GRN">
                            <i class="fas fa-print"></i>
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="11" class="text-center py-5 text-muted">
                        <i class="fas fa-boxes-packing fa-3x mb-3 d-block text-secondary opacity-50"></i>
                        No stock inward records found. Click <strong>"New Inward Entry"</strong> above to record incoming stock.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($grns->hasPages())
    <div class="card-footer bg-white border-0 py-3">
        {{ $grns->links() }}
    </div>
    @endif
</div>
@endsection
