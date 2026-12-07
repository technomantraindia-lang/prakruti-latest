@extends('admin.layouts.app')

@section('title', 'Discounts & Delivery')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-1"><i class="fas fa-tags text-success me-2"></i>Discounts &amp; Delivery</h2>
        <p class="text-muted mb-0">Control free delivery and automatic bill discounts from one page.</p>
    </div>
    <a href="{{ route('admin.settings.index') }}" class="btn btn-outline-secondary">
        <i class="fas fa-key me-1"></i> Change Password
    </a>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form action="{{ route('admin.discounts.update') }}" method="POST">
    @csrf
    @method('PUT')

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-1"><i class="fas fa-truck text-success me-2"></i>Free Delivery Rule</h5>
                    <small class="text-muted">Example: set ₹1,000 to make delivery free for orders of ₹1,000 and above.</small>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <label class="form-label fw-semibold">Free delivery above order value (₹)</label>
                        <input type="number" name="free_shipping_min_amount" class="form-control form-control-lg" min="0" step="0.01" value="{{ old('free_shipping_min_amount', $settings['free_shipping_min_amount'] ?? 1000) }}" required>
                        <div class="form-text">This amount is changeable anytime. Set 0 to disable the threshold.</div>
                    </div>
                    <div>
                        <label class="form-label fw-semibold">Delivery charge below the threshold (₹)</label>
                        <input type="number" name="standard_shipping_charge" class="form-control" min="0" step="0.01" value="{{ old('standard_shipping_charge', $settings['standard_shipping_charge'] ?? 50) }}" required>
                        <div class="form-text">This charge applies only when the order is below the free-delivery amount.</div>
                    </div>
                    <div class="alert alert-success mt-4 mb-0 small">
                        <i class="fas fa-circle-check me-1"></i>
                        Current rule: orders of <strong>₹{{ number_format((float) old('free_shipping_min_amount', $settings['free_shipping_min_amount'] ?? 1000), 2) }}</strong> or more get free delivery.
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="mb-1"><i class="fas fa-percent text-success me-2"></i>Automatic Bill Discount</h5>
                        <small class="text-muted">The highest matching slab is applied at checkout.</small>
                    </div>
                    <div class="form-check form-switch">
                        <input type="checkbox" name="bill_discount_enabled" value="1" class="form-check-input" id="billDiscountEnabled" @checked(old('bill_discount_enabled', ($settings['bill_discount_enabled'] ?? '0') === '1'))>
                        <label class="form-check-label small fw-semibold" for="billDiscountEnabled">Enable</label>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table align-middle" id="discountRulesTable">
                            <thead>
                                <tr>
                                    <th>Minimum order value (₹)</th>
                                    <th>Discount (%)</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rules as $rule)
                                    <tr class="discount-rule-row">
                                        <td><input type="number" name="bill_discount_min_amount[]" class="form-control" min="0" step="0.01" value="{{ old('bill_discount_min_amount.' . $loop->index, $rule['min_amount'] ?? '') }}" placeholder="1000"></td>
                                        <td><input type="number" name="bill_discount_percent[]" class="form-control" min="0" max="100" step="0.01" value="{{ old('bill_discount_percent.' . $loop->index, $rule['percent'] ?? '') }}" placeholder="5"></td>
                                        <td><button type="button" class="btn btn-outline-danger remove-discount-rule" aria-label="Remove discount rule"><i class="fas fa-trash"></i></button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-outline-success btn-sm" id="addDiscountRule"><i class="fas fa-plus me-1"></i>Add discount slab</button>
                    <p class="text-muted small mb-0 mt-3">Example: ₹1,000 = 3%, ₹2,500 = 5%, ₹5,000 = 8%.</p>
                </div>
            </div>
        </div>

        <!-- Product Promotional Offers & BOGO Deals (Read-Only Ongoing Offers Summary) -->
        <div class="col-12 mt-2">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-1"><i class="fas fa-gift text-success me-2"></i>Ongoing Product Offers &amp; BOGO Deals</h5>
                        <small class="text-muted">Overview of which products currently have an active offer. Manage each product's offer from its Edit Product page.</small>
                    </div>
                    <div class="form-check form-switch">
                        <input type="hidden" name="product_offers_enabled" value="0">
                        <input type="checkbox" name="product_offers_enabled" value="1" class="form-check-input" id="productOffersEnabled" @checked(old('product_offers_enabled', ($settings['product_offers_enabled'] ?? '1') === '1'))>
                        <label class="form-check-label small fw-semibold" for="productOffersEnabled">Enable Product Offers</label>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0" id="ongoingProductOffersTable">
                            <thead class="table-light">
                                <tr>
                                    <th>Product</th>
                                    <th>Offer / Campaign</th>
                                    <th>Offer Type</th>
                                    <th>Active Offer</th>
                                    <th>Badge</th>
                                    <th class="text-end">Manage</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ongoingProductOffers as $offer)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold text-dark">{{ $offer['product_name'] }}</div>
                                            @if(!empty($offer['product_sku']))
                                                <small class="text-muted font-monospace">{{ $offer['product_sku'] }}</small>
                                            @endif
                                        </td>
                                        <td>{{ $offer['title'] }}</td>
                                        <td>
                                            <span class="badge bg-light text-dark border">{{ $offer['type_label'] }}</span>
                                        </td>
                                        <td>
                                            <span class="fw-semibold text-success">{{ $offer['offer_summary'] }}</span>
                                        </td>
                                        <td>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">{{ $offer['badge_text'] }}</span>
                                        </td>
                                        <td class="text-end">
                                            @if(!empty($offer['edit_url']))
                                                <a href="{{ $offer['edit_url'] }}#sec-offer" class="btn btn-sm btn-outline-success">
                                                    <i class="fas fa-edit me-1"></i> Edit Offer
                                                </a>
                                            @else
                                                <span class="text-muted small">Storewide</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">
                                            No product offers are currently going on. You can enable an offer on any product in <a href="{{ route('admin.products.index') }}" class="text-success fw-semibold">Products</a>.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end mt-4">
        <button type="submit" class="btn btn-success btn-lg px-4"><i class="fas fa-save me-2"></i>Save Settings</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tableBody = document.querySelector('#discountRulesTable tbody');
    const addButton = document.getElementById('addDiscountRule');

    function bindRemoveButtons() {
        document.querySelectorAll('.remove-discount-rule').forEach(function (button) {
            button.onclick = function () {
                const rows = tableBody.querySelectorAll('.discount-rule-row');
                if (rows.length > 1) {
                    button.closest('tr').remove();
                } else {
                    button.closest('tr').querySelectorAll('input').forEach(function (input) { input.value = ''; });
                }
            };
        });
    }

    addButton.addEventListener('click', function () {
        const row = document.createElement('tr');
        row.className = 'discount-rule-row';
        row.innerHTML = '<td><input type="number" name="bill_discount_min_amount[]" class="form-control" min="0" step="0.01" placeholder="1000"></td>'
            + '<td><input type="number" name="bill_discount_percent[]" class="form-control" min="0" max="100" step="0.01" placeholder="5"></td>'
            + '<td><button type="button" class="btn btn-outline-danger remove-discount-rule" aria-label="Remove discount rule"><i class="fas fa-trash"></i></button></td>';
        tableBody.appendChild(row);
        bindRemoveButtons();
    });

    bindRemoveButtons();
});
</script>
@endsection
