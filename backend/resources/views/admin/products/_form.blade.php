@php
    $oldPackages = old('packages');
    if (is_array($oldPackages)) {
        $packageRows = collect($oldPackages)->values();
    } elseif (isset($product) && $product->relationLoaded('variations') && $product->variations->count()) {
        $packageRows = $product->variations->filter(fn ($variation) => filled($variation->attr_val))->map(fn ($variation) => [
            'id' => $variation->id,
            'label' => $variation->attr_val,
            'sku' => $variation->sku,
            'price' => $variation->price,
            'sale_price' => $variation->sale_price,
            'stock_qty' => $variation->stock_qty,
            'status' => $variation->status,
        ])->values();
    } elseif (isset($product)) {
        // An existing product may contain only multi-attribute variations,
        // which are intentionally managed on the dedicated variations page.
        // Do not submit an empty required-looking package row during edit.
        $packageRows = collect();
    } else {
        $packageRows = collect([[
            'label' => '',
            'sku' => '',
            'price' => $product->price ?? '',
            'sale_price' => $product->sale_price ?? '',
            'stock_qty' => $product->stock_qty ?? 0,
            'status' => 'active',
        ]]);
    }

    $productInfo = old('product_information', $product->product_information ?? []);
    $removedPackageIds = old('removed_packages', []);
    $currentMainUrl = isset($product) && $product->image ? $product->image_url : null;

    $defaultFeatureBoxes = [
        ['title' => 'High in Protein', 'subtitle' => 'Nutritionally dense', 'icon' => 'fa-heartbeat', 'hint' => 'Box 1 (Nutrition / Protein)'],
        ['title' => 'Pure & Natural', 'subtitle' => 'No chemical fertilizer, no preservative, no pesticides', 'icon' => 'fa-leaf', 'hint' => 'Box 2 (Purity / Farming)'],
        ['title' => 'No Preservatives', 'subtitle' => 'Lab test report', 'icon' => 'fa-file-medical-alt', 'hint' => 'Box 3 (Safety / Testing)'],
    ];
    $savedFeatureBoxes = is_array($productInfo['feature_boxes'] ?? null) ? $productInfo['feature_boxes'] : [];

    $clinicalReportPath = $productInfo['clinical_report_image'] ?? ($product->product_information['clinical_report_image'] ?? null);
    $certificateReports = old('certificate_reports', $productInfo['certificate_reports'] ?? []);
    if (empty($certificateReports) && !empty($clinicalReportPath)) {
        $certificateReports = [
            [
                'title' => 'Clinically Tested Claims',
                'short_desc' => !empty($productInfo['clinically_tested']) ? \Illuminate\Support\Str::limit($productInfo['clinically_tested'], 35) : 'Certified',
                'pack_size' => '',
                'image' => $clinicalReportPath,
            ]
        ];
    }

    $availablePackageLabels = $packageRows
        ->pluck('label')
        ->map(fn ($v) => trim((string) $v))
        ->filter()
        ->unique()
        ->values();
@endphp

@foreach($removedPackageIds as $removedPackageId)
    <input type="hidden" name="removed_packages[]" value="{{ $removedPackageId }}">
@endforeach

<div class="product-admin-shell">
    {{-- Sticky Quick-Jump Navigation Bar --}}
    <div class="product-section-nav card border-0 shadow-sm mb-4">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-1">
                <span class="small fw-bold text-muted me-2"><i class="fas fa-compass text-success me-1"></i>Jump to:</span>
                <a href="#sec-basic" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1">1. Basic Info</a>
                <a href="#sec-packages" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1">2. Pack Sizes &amp; Price</a>
                <a href="#sec-offer" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1">3. Promo Offer</a>
                <a href="#sec-highlights" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1">4. 3 Feature Boxes</a>
                <a href="#sec-farmer" class="btn btn-xs btn-outline-success rounded-pill px-2 py-1">Farmer Traceability</a>
                <a href="#sec-specs" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1">5. Specs &amp; Accordions</a>
                <a href="#sec-certificates" class="btn btn-xs btn-outline-success rounded-pill px-2 py-1 fw-semibold">6. Lab Certificates</a>
                <a href="#sec-nutrition" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1">7. Nutrition Facts</a>
            </div>
            <span class="badge bg-success-subtle text-success border border-success-subtle">
                <i class="fas fa-asterisk me-1" style="font-size: 0.6rem;"></i> = Required
            </span>
        </div>
    </div>

    <div class="row g-4 align-items-start">
        {{-- LEFT COLUMN: Clean, flat numbered section cards --}}
        <div class="col-lg-8 d-flex flex-column gap-4">

            {{-- 1. BASIC PRODUCT DETAILS --}}
            <div id="sec-basic" class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom d-flex align-items-center gap-2">
                    <span class="section-step-badge">1</span>
                    <div>
                        <h5 class="mb-0 fw-bold text-dark">Basic Product Details</h5>
                        <small class="text-muted">Product title, SKU, category, and storefront descriptions.</small>
                    </div>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label class="form-label fw-semibold">Product Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $product->name ?? '') }}" placeholder="e.g. A2 Gir Cow Ghee Bilona" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-semibold">Product SKU (Code)</label>
                            <input type="text" name="sku" class="form-control @error('sku') is-invalid @enderror" value="{{ old('sku', $product->sku ?? '') }}" placeholder="Auto-generated if blank">
                            @error('sku')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                        <select name="category_id" class="form-select @error('category_id') is-invalid @enderror" required>
                            <option value="">Select Category</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" @selected(old('category_id', $product->category_id ?? '') == $cat->id)>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Short Description</label>
                        <textarea name="short_desc" class="form-control @error('short_desc') is-invalid @enderror" rows="2" placeholder="1-2 lines shown under the product title on the detail page and product cards.">{{ old('short_desc', $product->short_desc ?? '') }}</textarea>
                        @error('short_desc')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-semibold">Full Description (Overview Tab)</label>
                        <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="5" placeholder="Detailed product overview shown in the Overview tab on the product detail page.">{{ old('description', $product->description ?? '') }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            {{-- 2. PACKAGE SIZE, PRICING & STOCK --}}
            <div id="sec-packages" class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <span class="section-step-badge">2</span>
                            <div>
                                <h5 class="mb-0 fw-bold text-dark">Pack Sizes, Pricing &amp; Stock</h5>
                                <small class="text-muted">Add every pack size (e.g. 500g, 1kg, 5kg family pack). Also used for per-pack lab reports below.</small>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-success px-3 shadow-sm fw-semibold" id="addPackageRow">
                            <i class="fas fa-plus me-1"></i> Add Package
                        </button>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-1 p-2 mt-2 bg-light rounded-2 border">
                        <span class="small text-dark fw-semibold me-1">
                            <i class="fas fa-bolt text-warning me-1"></i>Quick Add:
                        </span>
                        <button type="button" class="btn btn-xs btn-outline-secondary quick-add-size" data-size="500g pack" data-unit="g">+ 500g Pack</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary quick-add-size" data-size="1kg pack" data-unit="kg">+ 1kg Pack</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary quick-add-size" data-size="2kg pack" data-unit="kg">+ 2kg Pack</button>
                        <button type="button" class="btn btn-xs btn-outline-success quick-add-size fw-bold" data-size="5kg family pack" data-unit="family pack">+ 5kg Family Pack ⭐</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary quick-add-size" data-size="10kg pack" data-unit="kg">+ 10kg Pack</button>
                        <button type="button" class="btn btn-xs btn-outline-info quick-add-size" data-size="500ml bottle" data-unit="ml">+ 500ml Bottle</button>
                        <button type="button" class="btn btn-xs btn-outline-info quick-add-size" data-size="1 Litre bottle" data-unit="Litre">+ 1 Litre</button>
                        <button type="button" class="btn btn-xs btn-outline-info quick-add-size" data-size="5 Litre can" data-unit="Litre">+ 5 Litre Can</button>
                    </div>
                </div>
                <div class="card-body p-3 p-md-4">
                    @error('packages')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
                    <div id="packageRows" class="vstack gap-3">
                        @foreach($packageRows as $index => $package)
                            @php
                                $lbl = strtolower($package['label'] ?? '');
                                $presetMatch = '';
                                foreach (['500g pack', '1kg pack', '2kg pack', '5kg family pack', '10kg pack', '250g pack', '100g pack', '500ml bottle', '1 Litre bottle', '1 Litre', '2 Litre', '5 Litre can', '15 Litre tin', '1 Pack', '2 Pack Combo'] as $pOpt) {
                                    if (trim(strtolower($pOpt)) === trim($lbl) || str_contains($lbl, str_replace([' bottle', ' can', ' tin', ' pack'], '', strtolower($pOpt)))) {
                                        $presetMatch = $pOpt;
                                        break;
                                    }
                                }
                            @endphp
                            <div class="package-row border rounded-3 bg-light-subtle p-3 position-relative">
                                <input type="hidden" name="packages[{{ $index }}][id]" value="{{ $package['id'] ?? '' }}">

                                <div class="d-flex justify-content-between align-items-center pb-2 mb-3 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-semibold">
                                            Package #<span class="package-number">{{ $index + 1 }}</span>
                                        </span>
                                        <span class="badge bg-white text-dark border px-2 py-1 package-preview-label fw-bold">
                                            {{ $package['label'] ?: 'New Package' }}
                                        </span>
                                    </div>
                                    <button type="button" class="btn btn-xs btn-outline-danger remove-package-row px-2 py-1" title="Remove this package option">
                                        <i class="fas fa-trash-alt me-1"></i> Remove
                                    </button>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold text-muted mb-1">Preset Size</label>
                                        <select class="form-select form-select-sm package-preset-select">
                                            <option value="">-- Choose Preset --</option>
                                            <optgroup label="Solids (g / kg)">
                                                <option value="100g pack" @selected($presetMatch === '100g pack')>100g pack</option>
                                                <option value="250g pack" @selected($presetMatch === '250g pack')>250g pack</option>
                                                <option value="500g pack" @selected($presetMatch === '500g pack' || $lbl === '500g')>500g pack</option>
                                                <option value="1kg pack" @selected($presetMatch === '1kg pack' || $lbl === '1kg')>1kg pack</option>
                                                <option value="2kg pack" @selected($presetMatch === '2kg pack' || $lbl === '2kg')>2kg pack</option>
                                                <option value="5kg pack" @selected($presetMatch === '5kg pack' || $lbl === '5kg')>5kg pack</option>
                                                <option value="5kg family pack" @selected(str_contains($lbl, 'family'))>5kg family pack ⭐</option>
                                                <option value="10kg pack" @selected($presetMatch === '10kg pack' || $lbl === '10kg')>10kg pack</option>
                                                <option value="25kg sack" @selected($presetMatch === '25kg sack')>25kg sack</option>
                                            </optgroup>
                                            <optgroup label="Liquids (ml / Litre)">
                                                <option value="100ml bottle" @selected($presetMatch === '100ml bottle')>100ml bottle</option>
                                                <option value="250ml bottle" @selected($presetMatch === '250ml bottle')>250ml bottle</option>
                                                <option value="500ml bottle" @selected($presetMatch === '500ml bottle' || $lbl === '500ml')>500ml bottle</option>
                                                <option value="1 Litre bottle" @selected($presetMatch === '1 Litre bottle' || $lbl === '1 litre' || $lbl === '1l')>1 Litre bottle</option>
                                                <option value="2 Litre" @selected($presetMatch === '2 Litre')>2 Litre</option>
                                                <option value="5 Litre can" @selected($presetMatch === '5 Litre can')>5 Litre can</option>
                                                <option value="15 Litre tin" @selected($presetMatch === '15 Litre tin')>15 Litre tin</option>
                                            </optgroup>
                                            <optgroup label="Counts &amp; Combos">
                                                <option value="1 Pack" @selected($presetMatch === '1 Pack')>1 Pack</option>
                                                <option value="2 Pack Combo" @selected($presetMatch === '2 Pack Combo')>2 Pack Combo</option>
                                            </optgroup>
                                        </select>
                                    </div>

                                    <div class="col-md-3">
                                        <label class="form-label small fw-semibold mb-1">Display Label <span class="text-danger">*</span></label>
                                        <input type="text" name="packages[{{ $index }}][label]" class="form-control form-control-sm package-label-input @error("packages.$index.label") is-invalid @enderror" value="{{ $package['label'] ?? '' }}" placeholder="e.g. 500g / 1kg" required>
                                        @error("packages.$index.label")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-md-2">
                                        <label class="form-label small fw-semibold mb-1">Unit</label>
                                        <select class="form-select form-select-sm package-unit-select">
                                            <option value="g" @selected(preg_match('/(?:\b|\d)g(?:m|s)?\b/i', $package['label'] ?? '') && !preg_match('/kg/i', $package['label'] ?? ''))>Grams (g)</option>
                                            <option value="kg" @selected(preg_match('/(?:\b|\d)kg\b/i', $package['label'] ?? '') && !preg_match('/family/i', $package['label'] ?? ''))>Kilograms (kg)</option>
                                            <option value="ml" @selected(preg_match('/(?:\b|\d)ml\b/i', $package['label'] ?? ''))>Millilitres (ml)</option>
                                            <option value="Litre" @selected(preg_match('/(?:litre|ltr|\bl\b)/i', $package['label'] ?? ''))>Litres</option>
                                            <option value="family pack" @selected(preg_match('/family\s*pack/i', $package['label'] ?? ''))>Family Pack</option>
                                            <option value="pack" @selected(preg_match('/pack\b/i', $package['label'] ?? '') && !preg_match('/family/i', $package['label'] ?? ''))>Pack</option>
                                            <option value="pcs">Pieces</option>
                                        </select>
                                    </div>

                                    <div class="col-md-3">
                                        <label class="form-label small fw-semibold mb-1">Package SKU</label>
                                        <input type="text" name="packages[{{ $index }}][sku]" class="form-control form-control-sm @error("packages.$index.sku") is-invalid @enderror" value="{{ $package['sku'] ?? '' }}" placeholder="Auto if empty">
                                        @error("packages.$index.sku")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div>

                                <div class="row g-2 p-2 rounded-2 bg-white border align-items-end">
                                    <div class="col-12 col-md-5">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <label class="form-label small fw-semibold mb-0">Regular Price <span class="text-danger">*</span></label>
                                            <span class="sale-price-auto-badge badge bg-success-subtle text-success border border-success-subtle px-2 py-0" style="font-size: 0.7rem; display: none;"></span>
                                        </div>
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text fw-bold">₹</span>
                                            <input type="number" step="0.01" name="packages[{{ $index }}][price]" class="form-control package-price-input @error("packages.$index.price") is-invalid @enderror" value="{{ $package['price'] ?? '' }}" placeholder="750" required>
                                        </div>
                                        @error("packages.$index.price")<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-6 col-md-4">
                                        <label class="form-label small fw-semibold mb-1">Stock Qty <span class="text-danger">*</span></label>
                                        <input type="number" name="packages[{{ $index }}][stock_qty]" class="form-control form-control-sm @error("packages.$index.stock_qty") is-invalid @enderror" value="{{ $package['stock_qty'] ?? 0 }}" min="0" required>
                                        @error("packages.$index.stock_qty")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-6 col-md-3">
                                        <label class="form-label small fw-semibold mb-1">Status</label>
                                        <select name="packages[{{ $index }}][status]" class="form-select form-select-sm">
                                            <option value="active" @selected(($package['status'] ?? 'active') === 'active')>Active</option>
                                            <option value="inactive" @selected(($package['status'] ?? '') === 'inactive')>Inactive</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="text-muted small mt-2">
                        <i class="fas fa-info-circle text-success me-1"></i>
                        The first active package sets the default listing price; total stock across packages syncs automatically.
                    </div>
                </div>
            </div>

            {{-- 3. PROMOTIONAL OFFER & BOGO DEAL --}}
            @php
                $offer = $currentOffer ?? null;
                $hasOffer = !empty($offer);
                $offerType = old('promotional_offer.offer_type', $offer['offer_type'] ?? 'percentage');
                $discountVal = old('promotional_offer.discount_val', $offer['discount_val'] ?? 20);
                $buyQty = old('promotional_offer.buy_qty', $offer['buy_qty'] ?? 1);
                $getQty = old('promotional_offer.get_qty', $offer['get_qty'] ?? 1);
                $badgeText = old('promotional_offer.badge_text', $offer['badge_text'] ?? '');
                $offerTitle = old('promotional_offer.title', $offer['title'] ?? '');
                $offerActive = old('promotional_offer.is_active', !empty($offer['is_active']) || (!$hasOffer && old('promotional_offer.enabled')));
                $offerEnabled = old('promotional_offer.enabled', $hasOffer ? '1' : '0') == '1';
            @endphp
            <div id="sec-offer" class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="section-step-badge">3</span>
                        <div>
                            <h5 class="mb-0 fw-bold text-dark">Promotional Offer &amp; BOGO Deal</h5>
                            <small class="text-muted">Synced with <a href="{{ route('admin.discounts.index') }}" target="_blank" class="text-success fw-semibold text-decoration-none">Discounts &amp; Delivery <i class="fas fa-external-link-alt fa-xs"></i></a></small>
                        </div>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="promotional_offer[enabled]" value="0">
                        <input type="checkbox" name="promotional_offer[enabled]" value="1" class="form-check-input" id="enableProductOfferSwitch" @checked($offerEnabled)>
                        <label class="form-check-label fw-semibold small text-dark" for="enableProductOfferSwitch">
                            Enable Offer
                        </label>
                    </div>
                </div>
                <div class="card-body p-3 p-md-4" id="productOfferFieldsContainer" style="{{ $offerEnabled ? '' : 'display: none;' }}">
                    <input type="hidden" name="promotional_offer[id]" value="{{ $offer['id'] ?? '' }}">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold mb-1">Offer Title / Campaign</label>
                            <input type="text" name="promotional_offer[title]" id="productOfferTitleInput" class="form-control form-control-sm" value="{{ $offerTitle }}" placeholder="e.g. 20% Special Discount">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Offer Type</label>
                            <select name="promotional_offer[offer_type]" id="productOfferTypeSelect" class="form-select form-select-sm">
                                <option value="percentage" @selected($offerType === 'percentage')>Percentage (%)</option>
                                <option value="flat" @selected($offerType === 'flat')>Flat Amount (₹)</option>
                                <option value="bogo" @selected($offerType === 'bogo')>Buy X Get Y (BOGO)</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">Value</label>
                            <div id="productOfferDiscountBox" style="{{ $offerType === 'bogo' ? 'display: none;' : '' }}">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text fw-bold" id="productOfferValuePrefix">{{ $offerType === 'flat' ? '₹' : '%' }}</span>
                                    <input type="number" step="0.01" min="0" name="promotional_offer[discount_val]" id="productOfferDiscountVal" class="form-control" value="{{ $discountVal }}" placeholder="20">
                                </div>
                            </div>
                            <div id="productOfferBogoBox" style="{{ $offerType === 'bogo' ? '' : 'display: none;' }}">
                                <div class="d-flex align-items-center gap-1">
                                    <input type="number" min="1" name="promotional_offer[buy_qty]" id="productOfferBuyQty" class="form-control form-control-sm text-center px-1" value="{{ $buyQty }}" title="Buy Qty">
                                    <span class="small text-muted">:</span>
                                    <input type="number" min="1" name="promotional_offer[get_qty]" id="productOfferGetQty" class="form-control form-control-sm text-center px-1" value="{{ $getQty }}" title="Free Qty">
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">Badge Label</label>
                            <input type="text" name="promotional_offer[badge_text]" id="productOfferBadgeInput" class="form-control form-control-sm" value="{{ $badgeText }}" placeholder="20% OFF">
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 mt-3 border-top">
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="promotional_offer[is_active]" value="0">
                            <input type="checkbox" name="promotional_offer[is_active]" value="1" class="form-check-input" id="productOfferIsActive" @checked($offerActive)>
                            <label class="form-check-label fw-semibold small" for="productOfferIsActive">Active on Storefront</label>
                        </div>
                        <small class="text-muted">Auto-updates package sale prices and invoice discounts.</small>
                    </div>
                </div>
            </div>

            {{-- 4. STOREFRONT HIGHLIGHT BOXES (3 EDITABLE BOXES) --}}
            <div id="sec-highlights" class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="section-step-badge">4</span>
                        <div>
                            <h5 class="mb-0 fw-bold text-dark">Storefront Feature Highlight Boxes (3 Boxes)</h5>
                            <small class="text-muted">Customize the 3 highlight cards shown below Add to Cart. Leave blank to keep the default text.</small>
                        </div>
                    </div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Product Detail Page</span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row g-3">
                        @foreach($defaultFeatureBoxes as $boxIdx => $defBox)
                            @php
                                $boxVal = $savedFeatureBoxes[$boxIdx] ?? [];
                            @endphp
                            <div class="col-md-4">
                                <div class="feature-admin-preview-card h-100 p-3 rounded-3">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <span class="feature-admin-icon">
                                            <i class="fas {{ $defBox['icon'] }}"></i>
                                        </span>
                                        <span class="small fw-bold text-success">{{ $defBox['hint'] }}</span>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold mb-1">Box Title</label>
                                        <input type="text"
                                               name="product_information[feature_boxes][{{ $boxIdx }}][title]"
                                               class="form-control form-control-sm"
                                               value="{{ $boxVal['title'] ?? '' }}"
                                               placeholder="{{ $defBox['title'] }}">
                                    </div>
                                    <div>
                                        <label class="form-label small fw-semibold mb-1">Box Text / Subtitle</label>
                                        <textarea name="product_information[feature_boxes][{{ $boxIdx }}][subtitle]"
                                                  class="form-control form-control-sm"
                                                  rows="2"
                                                  placeholder="{{ $defBox['subtitle'] }}">{{ $boxVal['subtitle'] ?? '' }}</textarea>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- FARMER TRACEABILITY CARD (PRODUCT ORIGIN) --}}
            <div id="sec-farmer" class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="section-step-badge bg-success-subtle text-success"><i class="fas fa-tractor"></i></span>
                        <div>
                            <h5 class="mb-0 fw-bold text-dark">Farmer Traceability Details (Optional)</h5>
                            <small class="text-muted">Displayed below the product image on the product detail page only when filled. Leave blank to hide for this product.</small>
                        </div>
                    </div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Below Product Image</span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="farmer_name_input">Farmer Name</label>
                            <input type="text"
                                   id="farmer_name_input"
                                   name="product_information[farmer_name]"
                                   class="form-control @error('product_information.farmer_name') is-invalid @enderror"
                                   value="{{ $productInfo['farmer_name'] ?? '' }}"
                                   placeholder="e.g. Rameshbhai Patel">
                            @error('product_information.farmer_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="farmer_location_input">Location / Village / State</label>
                            <input type="text"
                                   id="farmer_location_input"
                                   name="product_information[farmer_location]"
                                   class="form-control @error('product_information.farmer_location') is-invalid @enderror"
                                   value="{{ $productInfo['farmer_location'] ?? '' }}"
                                   placeholder="e.g. Anand, Gujarat">
                            @error('product_information.farmer_location')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="farmer_taluka_district_input">Taluka / District</label>
                            <input type="text"
                                   id="farmer_taluka_district_input"
                                   name="product_information[farmer_taluka_district]"
                                   class="form-control @error('product_information.farmer_taluka_district') is-invalid @enderror"
                                   value="{{ $productInfo['farmer_taluka_district'] ?? '' }}"
                                   placeholder="e.g. Taluka: Borsad, Dist: Anand">
                            @error('product_information.farmer_taluka_district')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- 5. PRODUCT SPECIFICATIONS & DETAIL ACCORDIONS --}}
            <div id="sec-specs" class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom d-flex align-items-center gap-2">
                    <span class="section-step-badge">5</span>
                    <div>
                        <h5 class="mb-0 fw-bold text-dark">Product Specifications &amp; Detail Accordions</h5>
                        <small class="text-muted">Specs table in Overview tab + collapsible accordion sections on the product page.</small>
                    </div>
                </div>
                <div class="card-body p-3 p-md-4">
                    <h6 class="text-uppercase small fw-bold text-success mb-3">
                        <i class="fas fa-table me-1"></i> A. Product Information Table (Optional Defaults)
                    </h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Product Type</label>
                            <input type="text" name="product_information[product_type]" class="form-control form-control-sm" value="{{ $productInfo['product_type'] ?? '' }}" placeholder="Default: selected category">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Shelf Life</label>
                            <input type="text" name="product_information[shelf_life]" class="form-control form-control-sm" value="{{ $productInfo['shelf_life'] ?? '' }}" placeholder="Default: 12 Months">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Main Ingredient</label>
                            <input type="text" name="product_information[ingredient]" class="form-control form-control-sm" value="{{ $productInfo['ingredient'] ?? '' }}" placeholder="Default: Pure product name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Storage</label>
                            <input type="text" name="product_information[storage]" class="form-control form-control-sm" value="{{ $productInfo['storage'] ?? '' }}" placeholder="Default: Store in dry, airtight container">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Packaging Type</label>
                            <div class="row g-2 align-items-center">
                                <div class="col-md-5">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white"><i class="fas fa-box text-success"></i></span>
                                        <select class="form-select" id="packaging_preset_select">
                                            <option value="">-- Choose Preset --</option>
                                            <option value="Glass Jar">🏺 Glass Jar</option>
                                            <option value="PET Jar">🫙 PET Jar</option>
                                            <option value="Glass Bottle">🍾 Glass Bottle</option>
                                            <option value="PET Bottle">🍼 PET Bottle</option>
                                            <option value="Pouch">📦 Pouch</option>
                                            <option value="Vacuum Pack">🔒 Vacuum Pack</option>
                                            <option value="Tin / Can">🥫 Tin / Can</option>
                                            <option value="Paper Box">📄 Paper Box</option>
                                            <option value="__custom__">Custom / Other</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-7">
                                    <input type="text" name="product_information[packaging_type]" id="packaging_type_input" class="form-control form-control-sm" value="{{ $productInfo['packaging_type'] ?? '' }}" placeholder="Default: Food Grade Standing Pouch">
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                <span class="badge bg-light text-dark border packaging-pill" role="button" style="cursor:pointer;" data-val="Glass Jar">🏺 Glass Jar</span>
                                <span class="badge bg-light text-dark border packaging-pill" role="button" style="cursor:pointer;" data-val="PET Jar">🫙 PET Jar</span>
                                <span class="badge bg-light text-dark border packaging-pill" role="button" style="cursor:pointer;" data-val="Glass Bottle">🍾 Glass Bottle</span>
                                <span class="badge bg-light text-dark border packaging-pill" role="button" style="cursor:pointer;" data-val="PET Bottle">🍼 PET Bottle</span>
                                <span class="badge bg-light text-dark border packaging-pill" role="button" style="cursor:pointer;" data-val="Pouch">📦 Pouch</span>
                                <span class="badge bg-light text-dark border packaging-pill" role="button" style="cursor:pointer;" data-val="Vacuum Pack">🔒 Vacuum Pack</span>
                                <span class="badge bg-light text-dark border packaging-pill" role="button" style="cursor:pointer;" data-val="Tin / Can">🥫 Tin / Can</span>
                                <span class="badge bg-light text-dark border packaging-pill" role="button" style="cursor:pointer;" data-val="Paper Box">📄 Paper Box</span>
                            </div>
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h6 class="text-uppercase small fw-bold text-success mb-0">
                            <i class="fas fa-layer-group me-1"></i> B. Storefront Detail Accordions
                        </h6>
                        <small class="text-muted">Click any tab below to edit that accordion section.</small>
                    </div>

                    <ul class="nav nav-pills nav-fill gap-2 p-2 bg-light rounded-3 border mb-3" id="accordionEditorTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active py-1 px-2 small fw-semibold" id="tab-prod-info-btn" data-bs-toggle="pill" data-bs-target="#tab-prod-info" type="button" role="tab">
                                Product Info
                                @if(!empty($productInfo['what_is_it']) || !empty($productInfo['how_it_works']))<span class="ms-1 text-success">●</span>@endif
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1 px-2 small fw-semibold" id="tab-key-ing-btn" data-bs-toggle="pill" data-bs-target="#tab-key-ing" type="button" role="tab">
                                Key Ingredients
                                @if(!empty($productInfo['key_ingredients']))<span class="ms-1 text-success">●</span>@endif
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1 px-2 small fw-semibold" id="tab-how-use-btn" data-bs-toggle="pill" data-bs-target="#tab-how-use" type="button" role="tab">
                                How to Use
                                @if(!empty($productInfo['how_to_use']))<span class="ms-1 text-success">●</span>@endif
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1 px-2 small fw-semibold" id="tab-full-ing-btn" data-bs-toggle="pill" data-bs-target="#tab-full-ing" type="button" role="tab">
                                Full Ingredients
                                @if(!empty($productInfo['full_ingredients_list']))<span class="ms-1 text-success">●</span>@endif
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1 px-2 small fw-semibold" id="tab-faqs-btn" data-bs-toggle="pill" data-bs-target="#tab-faqs" type="button" role="tab">
                                FAQs
                                @if(!empty($productInfo['faqs']))<span class="ms-1 text-success">●</span>@endif
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="accordionEditorTabContent">
                        <div class="tab-pane fade show active" id="tab-prod-info" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">What is it? (Description / Overview)</label>
                                    <textarea name="product_information[what_is_it]" class="form-control form-control-sm" rows="4" placeholder="e.g. 100% natural and unpolished grains sourced directly from organic cooperatives...">{{ $productInfo['what_is_it'] ?? '' }}</textarea>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">How it does? (Key Benefits)</label>
                                    <textarea name="product_information[how_it_works]" class="form-control form-control-sm" rows="4" placeholder="e.g. Rich in natural dietary fiber, plant protein, and micro-nutrients...">{{ $productInfo['how_it_works'] ?? '' }}</textarea>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane fade" id="tab-key-ing" role="tabpanel">
                            <label class="form-label small fw-semibold">Key Ingredients (separate with commas or new lines)</label>
                            <textarea name="product_information[key_ingredients]" class="form-control form-control-sm" rows="4" placeholder="e.g. Single-Origin Emmer Wheat, Cold Pressed Virgin Mustard Seeds">{{ $productInfo['key_ingredients'] ?? '' }}</textarea>
                        </div>
                        <div class="tab-pane fade" id="tab-how-use" role="tabpanel">
                            <label class="form-label small fw-semibold">How to Use</label>
                            <textarea name="product_information[how_to_use]" class="form-control form-control-sm" rows="4" placeholder="e.g. Soak for 30 minutes before boiling. Cook on medium flame until tender...">{{ $productInfo['how_to_use'] ?? '' }}</textarea>
                        </div>
                        <div class="tab-pane fade" id="tab-full-ing" role="tabpanel">
                            <label class="form-label small fw-semibold">Full Ingredients List</label>
                            <textarea name="product_information[full_ingredients_list]" class="form-control form-control-sm" rows="4" placeholder="e.g. 100% Raw Unpolished Moong Dal. Zero added colors or preservatives.">{{ $productInfo['full_ingredients_list'] ?? '' }}</textarea>
                        </div>
                        <div class="tab-pane fade" id="tab-faqs" role="tabpanel">
                            <label class="form-label small fw-semibold">FAQs (Optional — hidden if left empty)</label>
                            <textarea name="product_information[faqs]" class="form-control form-control-sm" rows="4" placeholder="e.g. Q: Is this certified organic? A: Yes, certified by NABL accredited lab.">{{ $productInfo['faqs'] ?? '' }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 6. CERTIFICATE & LAB REPORTS (PER PACK SIZE) --}}
            <div id="sec-certificates" class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="section-step-badge">6</span>
                        <div>
                            <h5 class="mb-0 fw-bold text-dark">Certificate &amp; Lab Reports (Per Pack Size)</h5>
                            <small class="text-muted">Assign each certificate box to a pack size so customers only see reports matching their selected pack.</small>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-success fw-semibold px-3 shadow-sm" id="btnAddCertificateReport">
                        <i class="fas fa-plus me-1"></i> Add Report Box
                    </button>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="alert alert-light border border-success-subtle py-2 px-3 small text-success mb-3">
                        <i class="fas fa-filter me-1"></i>
                        <strong>How pack-size reports work:</strong> Select a specific <strong>Pack Size</strong> (e.g. <code>500g pack</code> or <code>1kg pack</code>) on each report box. On the storefront, selecting <strong>500g</strong> will only show the 500g certificate boxes (and any marked <em>All Pack Sizes</em>).
                    </div>

                    <div id="certificateReportsList" class="d-flex flex-column gap-3">
                        @forelse($certificateReports as $cIndex => $cReport)
                            @php
                                $savedPackSize = trim((string) ($cReport['pack_size'] ?? ''));
                            @endphp
                            <div class="certificate-report-row border rounded-3 bg-light-subtle p-3 position-relative">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-3 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold">
                                            <i class="fas fa-file-medical-alt me-1"></i> Report Box #<span class="report-box-num">{{ $loop->iteration }}</span>
                                        </span>
                                        <span class="badge bg-white text-dark border cert-pack-badge fw-semibold">
                                            {{ $savedPackSize !== '' ? '📦 ' . $savedPackSize : '🌐 All Pack Sizes' }}
                                        </span>
                                    </div>
                                    <button type="button" class="btn btn-xs btn-outline-danger remove-certificate-report-btn px-2 py-1" title="Remove this report box">
                                        <i class="fas fa-trash-alt me-1"></i> Remove Box
                                    </button>
                                </div>

                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold text-dark mb-1">Pack Size Selection</label>
                                        <select name="certificate_reports[{{ $cIndex }}][pack_size]" class="form-select form-select-sm cert-pack-size-select" data-selected-pack="{{ $savedPackSize }}">
                                            <option value="">All Pack Sizes (Show on all)</option>
                                            @foreach($availablePackageLabels as $pkgLabel)
                                                <option value="{{ $pkgLabel }}" @selected(strcasecmp($savedPackSize, $pkgLabel) === 0)>{{ $pkgLabel }}</option>
                                            @endforeach
                                            @if($savedPackSize !== '' && !$availablePackageLabels->contains(fn ($l) => strcasecmp($l, $savedPackSize) === 0))
                                                <option value="{{ $savedPackSize }}" selected>{{ $savedPackSize }}</option>
                                            @endif
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold text-dark mb-1">Report Title <span class="text-danger">*</span></label>
                                        <input type="text" name="certificate_reports[{{ $cIndex }}][title]" class="form-control form-control-sm" placeholder="e.g. In-Vivo & In-Vitro" value="{{ $cReport['title'] ?? '' }}" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold text-dark mb-1">Short Badge / Subtitle</label>
                                        <input type="text" name="certificate_reports[{{ $cIndex }}][short_desc]" class="form-control form-control-sm" placeholder="e.g. NABL Lab Tested" value="{{ $cReport['short_desc'] ?? 'Certified' }}">
                                    </div>
                                    <div class="col-12 mt-2">
                                        <label class="form-label small fw-semibold text-dark mb-1">Certificate Report Image (Opens in Popup)</label>
                                        @if(!empty($cReport['image']))
                                            <div class="d-flex align-items-center gap-3 p-2 border rounded bg-white mb-2">
                                                <img src="{{ route('media.file', ['path' => $cReport['image']]) }}" alt="Report Preview" class="rounded border" style="width: 50px; height: 50px; object-fit: cover;">
                                                <div class="flex-grow-1">
                                                    <a href="{{ route('media.file', ['path' => $cReport['image']]) }}" target="_blank" class="small fw-semibold text-primary">View Current Certificate</a>
                                                    <input type="hidden" name="certificate_reports[{{ $cIndex }}][image]" value="{{ $cReport['image'] }}">
                                                </div>
                                                <label class="form-check-label small text-danger">
                                                    <input type="checkbox" name="certificate_reports[{{ $cIndex }}][remove]" value="1" class="form-check-input me-1">
                                                    Remove Image
                                                </label>
                                            </div>
                                        @endif
                                        <input type="file" name="certificate_reports_file[{{ $cIndex }}]" class="form-control form-control-sm" accept="image/*">
                                        <small class="text-muted">Upload certificate or lab test image (JPEG, PNG, WebP). Max 12MB.</small>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div id="noCertificateReportsNotice" class="text-muted small py-3 text-center bg-light rounded border">
                                No certificate reports added yet. Click <strong>"Add Report Box"</strong> above to add a report per pack size.
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- 7. NUTRITIONAL FACTS & VERIFICATION --}}
            <div id="sec-nutrition" class="card border-0 shadow-sm product-section-card">
                @php
                    $currentNutri = old('nutritional_info', $product->nutritional_info ?? null);
                    $source = is_array($currentNutri) ? ($currentNutri['source'] ?? 'unverified') : 'unverified';
                    $proofImage = is_array($currentNutri) ? ($currentNutri['packaging_proof'] ?? null) : null;
                @endphp
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="section-step-badge">7</span>
                        <div>
                            <h5 class="mb-0 fw-bold text-dark">Nutritional Facts &amp; Verification</h5>
                            <small class="text-muted">Powers Family Pack nutrition engine and product detail Nutrition tab.</small>
                        </div>
                    </div>
                    <span class="badge {{ $source === 'packaging_verified' ? 'bg-success' : ($source === 'label_unreviewed' ? 'bg-info text-dark' : ($source === 'ifct_reference_estimate' ? 'bg-primary' : 'bg-warning text-dark')) }}">
                        {{ $source === 'packaging_verified' ? 'Verified against packaging' : ($source === 'label_unreviewed' ? 'From label (not reviewed)' : ($source === 'ifct_reference_estimate' ? 'Reference estimate' : 'Incomplete / missing')) }}
                    </span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Status of these values</label>
                            <select name="nutrition_source" class="form-select form-select-sm mb-2">
                                <option value="label_unreviewed" @selected(in_array(old('nutrition_source', $source), ['label_unreviewed', 'needs_review', 'unverified'], true))>Automatic: entered or read from the label (not reviewed)</option>
                                <option value="packaging_verified" @selected(old('nutrition_source', $source) === 'packaging_verified')>I have checked these values against the pack</option>
                                <option value="ifct_reference_estimate" @selected(old('nutrition_source', $source) === 'ifct_reference_estimate')>These are reference-table estimates, not label values</option>
                            </select>

                            @php $currentGroup = is_array($currentNutri) && ! empty($currentNutri['manual_group']) ? ($currentNutri['food_group'] ?? '') : ''; @endphp
                            <label class="form-label small fw-semibold">Food group for Family Pack</label>
                            <select name="food_group" class="form-select form-select-sm">
                                <option value="">Automatic (from product name)</option>
                                @foreach (\App\Services\ProductNutritionService::FOOD_GROUPS as $gKey => $gLabel)
                                    <option value="{{ $gKey }}" @selected(old('food_group', $currentGroup) === $gKey)>{{ $gLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Packaging Image (OCR / Proof)</label>
                            <input type="file" name="nutrition_image" class="form-control form-control-sm" accept="image/*">
                            @if($proofImage)
                                <small class="text-success d-block mt-1"><i class="fas fa-check-circle"></i> Packaging proof attached (<a href="{{ asset('storage/' . ltrim($proofImage, '/')) }}" target="_blank">View</a>)</small>
                            @endif
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Nutritional Values (Text, Table, or JSON)</label>
                            @php
                                $nutriText = '';
                                if (is_array($currentNutri)) {
                                    if (isset($currentNutri['per_100g']) && is_array($currentNutri['per_100g'])) {
                                        $p = $currentNutri['per_100g'];
                                        $nutriText = "Energy: " . ($p['energy_kcal'] ?? 0) . " kcal\n"
                                                   . "Protein: " . ($p['protein_g'] ?? 0) . "g\n"
                                                   . "Carbohydrates: " . ($p['carbs_g'] ?? 0) . "g\n"
                                                   . "Total Fat: " . ($p['fat_g'] ?? 0) . "g\n"
                                                   . "Dietary Fibre: " . ($p['fiber_g'] ?? 0) . "g\n"
                                                   . "Sodium: " . ($p['sodium_mg'] ?? 0) . "mg\n"
                                                   . "Serving Size: " . ($currentNutri['serving_size'] ?? '100g');
                                    } else {
                                        $nutriText = json_encode($currentNutri, JSON_PRETTY_PRINT);
                                    }
                                } elseif (is_string($currentNutri)) {
                                    $nutriText = $currentNutri;
                                }
                            @endphp
                            <textarea name="nutritional_info" class="form-control form-control-sm @error('nutritional_info') is-invalid @enderror" rows="6" placeholder="Example:&#10;Energy: 345 kcal&#10;Protein: 22g&#10;Carbohydrates: 63g&#10;Total Fat: 1.0g&#10;Dietary Fibre: 15g&#10;Sodium: 17mg&#10;Serving Size: 100g">{{ old('nutritional_info', $nutriText) }}</textarea>
                            @error('nutritional_info')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- RIGHT COLUMN: Visibility & Product Images --}}
        <div id="sec-media" class="col-lg-4 d-flex flex-column gap-4">
            <div class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom">
                    <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-eye text-success me-2"></i>Visibility</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                        <select name="status" class="form-select" required>
                            <option value="active" @selected(old('status', $product->status ?? 'active') === 'active')>Active (Visible on store)</option>
                            <option value="inactive" @selected(old('status', $product->status ?? '') === 'inactive')>Inactive (Hidden)</option>
                        </select>
                    </div>

                    <div class="form-check form-switch">
                        <input type="checkbox" name="featured" value="1" class="form-check-input" id="featured" @checked(old('featured', $product->featured ?? false))>
                        <label class="form-check-label fw-semibold" for="featured">Show in Best Sellers</label>
                        <div class="form-text">Feature this product in the homepage Best Sellers section.</div>
                    </div>
                    <div class="form-check form-switch mt-3 pt-2 border-top">
                        <input type="checkbox" name="is_sold_out" value="1" class="form-check-input" id="is_sold_out" @checked(old('is_sold_out', $product->is_sold_out ?? false))>
                        <label class="form-check-label fw-semibold text-danger" for="is_sold_out">Mark as Sold Out</label>
                        <div class="form-text">Keeps physical stock unchanged, but shows Sold Out on the storefront so customers cannot buy it.</div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm product-section-card">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-camera text-success me-2"></i>Product Images</h5>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Card &amp; Gallery</span>
                </div>
                <div class="card-body">
                    {{-- 1. MAIN CARD PHOTO --}}
                    <div class="p-3 mb-4 rounded-3 border border-success-subtle bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold mb-0 text-success small d-flex align-items-center gap-1">
                                <i class="fas fa-star text-warning"></i> Main Card Photo
                            </label>
                            <span class="badge bg-success text-white">Catalog Card</span>
                        </div>
                        <p class="text-muted small mb-2">
                            Shown on category grids, search, and cart. Or click <strong>Set Main</strong> on a gallery photo.
                        </p>

                        <div class="d-flex flex-column flex-sm-row align-items-start gap-3">
                            <div class="main-photo-preview-wrapper border rounded-3 p-2 bg-white text-center shadow-sm" style="width: 110px; min-height: 110px; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                <img id="mainProductPhotoPreview"
                                     src="{{ $currentMainUrl ?: 'data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'80\' height=\'80\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%23a0aec0\' stroke-width=\'1.5\'><rect x=\'3\' y=\'3\' width=\'18\' height=\'18\' rx=\'2\'/><circle cx=\'8.5\' cy=\'8.5\' r=\'1.5\'/><path d=\'M21 15l-5-5L5 21\'/></svg>' }}"
                                     alt="Main product photo"
                                     class="rounded img-fluid"
                                     style="max-height: 90px; object-fit: contain; {{ $currentMainUrl ? '' : 'opacity: 0.5;' }}"
                                     data-original-src="{{ $currentMainUrl ?: '' }}"
                                     onerror="this.onerror=null;this.style.opacity='0.5';this.src='data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'80\' height=\'80\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%23a0aec0\' stroke-width=\'1.5\'><rect x=\'3\' y=\'3\' width=\'18\' height=\'18\' rx=\'2\'/><circle cx=\'8.5\' cy=\'8.5\' r=\'1.5\'/><path d=\'M21 15l-5-5L5 21\'/></svg>';">
                                <span id="mainPhotoTag" class="badge bg-success-subtle text-success border border-success-subtle mt-1 small" style="{{ $currentMainUrl ? '' : 'display:none;' }}">
                                    Current Main
                                </span>
                            </div>

                            <div class="flex-grow-1">
                                <div class="mb-2 d-flex flex-wrap gap-2 align-items-center">
                                    <label class="btn btn-sm btn-outline-success mb-0">
                                        <i class="fas fa-upload me-1"></i> Upload
                                        <input type="file" name="image" id="mainImageInput" class="d-none" accept="image/*">
                                    </label>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="resetMainPhotoBtn" title="Reset main photo">
                                        <i class="fas fa-undo me-1"></i> Reset
                                    </button>
                                </div>
                                <small class="text-muted d-block">Square 1:1 ratio recommended (800×800).</small>
                                <input type="hidden" name="set_main_gallery_id" id="setMainGalleryId" value="">
                                <input type="hidden" name="remove_main_image" id="removeMainImage" value="0">
                                <div id="mainPhotoStatusNotice" class="small text-success mt-2 fw-semibold" style="display:none;"></div>
                                @error('image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>

                    {{-- 2. PRODUCT DETAIL GALLERY --}}
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold mb-0 small">
                                <i class="fas fa-images me-1 text-primary"></i> Detail Gallery Photos <span class="text-danger">*</span>
                            </label>
                            <span class="badge bg-secondary" id="galleryCountBadge">1 - 7 photos</span>
                        </div>
                        <small class="text-muted d-block mb-2">
                            Drag and drop cards to set thumbnail order on the product page.
                        </small>

                        <div id="reorderStatusToast" class="badge bg-success d-none py-1 px-2 mb-2"><i class="fas fa-check me-1"></i> Order Saved!</div>

                        @if (isset($product) && $product->images->count())
                            <div class="mb-3">
                                <div id="existingGalleryGrid" class="d-flex flex-wrap gap-2 p-2 bg-light rounded-3 border min-gallery-zone"
                                     data-product-id="{{ $product->id }}"
                                     data-reorder-url="{{ route('admin.products.gallery.reorder', $product) }}"
                                     data-set-main-url="{{ route('admin.products.gallery.setMain', $product) }}"
                                     data-delete-url-base="{{ url('/admin/products/' . $product->id . '/gallery') }}">
                                    @foreach ($product->images as $index => $img)
                                        @php
                                            $isThisMain = ($product->image === $img->image);
                                        @endphp
                                        <div class="gallery-item-card border rounded-3 p-2 bg-white shadow-sm position-relative"
                                             draggable="true"
                                             data-image-id="{{ $img->id }}"
                                             data-image-url="{{ $img->image_url }}">

                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="gallery-drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical text-muted"></i></span>
                                                <span class="badge bg-dark rounded-pill gallery-order-badge">#{{ $index + 1 }}</span>
                                            </div>

                                            <div class="gallery-img-container rounded overflow-hidden border mb-2 text-center bg-light" style="width: 100%; height: 80px;">
                                                <img src="{{ $img->image_url }}" alt="{{ $product->name }} photo" class="w-100 h-100 rounded" style="object-fit: cover;">
                                            </div>

                                            <div class="main-action-area mb-2 text-center">
                                                <span class="badge bg-success w-100 py-1 is-main-indicator {{ $isThisMain ? '' : 'd-none' }}">
                                                    <i class="fas fa-star me-1"></i> Main
                                                </span>
                                                <button type="button" class="btn btn-xs btn-outline-success w-100 py-1 btn-make-main {{ $isThisMain ? 'd-none' : '' }}" title="Set as product card image">
                                                    <i class="far fa-star me-1"></i> Set Main
                                                </button>
                                            </div>

                                            <div class="d-flex justify-content-between align-items-center gap-1 border-top pt-1">
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-xs btn-light border btn-move-left" title="Move left">‹</button>
                                                    <button type="button" class="btn btn-xs btn-light border btn-move-right" title="Move right">›</button>
                                                </div>
                                                <button type="button" class="btn btn-xs btn-outline-danger btn-delete-existing" title="Remove photo">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>

                                            <input type="hidden" name="gallery_order[]" value="{{ $img->id }}" class="gallery-order-input">
                                            <input type="checkbox" name="remove_gallery[]" value="{{ $img->id }}" class="d-none remove-gallery-checkbox">
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="card border border-dashed rounded-3 p-3 bg-white">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <label class="form-label fw-semibold mb-0 small text-dark">
                                    <i class="fas fa-plus-circle text-success me-1"></i> Add Detail Photos
                                </label>
                                <div id="galleryLimitMessage" class="small text-muted"></div>
                            </div>
                            <input
                                type="file"
                                name="gallery[]"
                                id="galleryImages"
                                class="form-control form-control-sm @error('gallery') is-invalid @enderror"
                                accept="image/*"
                                multiple
                                data-existing-gallery-count="{{ isset($product) ? $product->images->count() : 0 }}"
                                data-max-gallery="7"
                            >
                            @error('gallery')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @error('gallery.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

                            <div id="newGalleryPreviewSection" class="mt-3 d-none">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="small fw-semibold text-secondary">New Photos (Drag to rearrange):</span>
                                </div>
                                <div id="galleryPreview" class="d-flex flex-wrap gap-2"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.product-section-nav {
    position: sticky;
    top: 0.5rem;
    z-index: 20;
    backdrop-filter: blur(8px);
    background: rgba(255, 255, 255, 0.96);
}
.product-section-card {
    scroll-margin-top: 4.5rem;
    border-radius: 0.75rem;
    overflow: hidden;
}
.section-step-badge {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #2d5a27;
    color: #fff;
    font-weight: 700;
    font-size: 0.85rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.feature-admin-preview-card {
    background: #f7faee;
    border: 1.5px dashed #c0d894;
}
.feature-admin-icon {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #fff;
    border: 1px solid #dbe6c4;
    color: #2d5a27;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.8rem;
}
#accordionEditorTabs .nav-link {
    color: #495057;
    border-radius: 0.45rem;
}
#accordionEditorTabs .nav-link.active {
    background: #2d5a27;
    color: #ffffff;
}
.gallery-item-card {
    width: 112px;
    cursor: grab;
    transition: transform 0.15s ease, box-shadow 0.15s ease, opacity 0.15s ease;
    user-select: none;
}
.gallery-item-card:hover {
    box-shadow: 0 4px 10px rgba(0,0,0,0.12) !important;
    border-color: #2d5a27 !important;
}
.gallery-item-card.is-dragging {
    opacity: 0.45;
    transform: scale(0.95);
    background: #ecfdf5 !important;
    border-color: #059669 !important;
}
.gallery-item-card.drop-target {
    border-color: #2d5a27 !important;
    box-shadow: 0 0 0 3px rgba(45, 90, 39, 0.3) !important;
    transform: translateY(-2px);
}
.gallery-drag-handle {
    cursor: grab;
    font-size: 0.72rem;
    font-weight: 600;
}
.new-gallery-card {
    width: 105px;
    cursor: grab;
    transition: transform 0.15s ease, opacity 0.15s ease;
}
.new-gallery-card.is-dragging {
    opacity: 0.45;
    transform: scale(0.95);
}
.new-gallery-card.drop-target {
    border-color: #2d5a27 !important;
    box-shadow: 0 0 0 3px rgba(45, 90, 39, 0.3) !important;
}
.btn-xs {
    padding: 0.15rem 0.4rem;
    font-size: 0.72rem;
    line-height: 1.2;
    border-radius: 0.25rem;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const galleryInput = document.getElementById('galleryImages');
    const galleryPreview = document.getElementById('galleryPreview');
    const newGalleryPreviewSection = document.getElementById('newGalleryPreviewSection');
    const galleryLimitMessage = document.getElementById('galleryLimitMessage');
    const galleryCountBadge = document.getElementById('galleryCountBadge');
    const existingGalleryGrid = document.getElementById('existingGalleryGrid');
    const mainImageInput = document.getElementById('mainImageInput');
    const mainProductPhotoPreview = document.getElementById('mainProductPhotoPreview');
    const mainPhotoTag = document.getElementById('mainPhotoTag');
    const resetMainPhotoBtn = document.getElementById('resetMainPhotoBtn');
    const setMainGalleryId = document.getElementById('setMainGalleryId');
    const removeMainImage = document.getElementById('removeMainImage');
    const mainPhotoStatusNotice = document.getElementById('mainPhotoStatusNotice');
    const reorderStatusToast = document.getElementById('reorderStatusToast');
    const packageRows = document.getElementById('packageRows');
    const addPackageRow = document.getElementById('addPackageRow');

    const maxGalleryPhotos = Number(galleryInput?.dataset.maxGallery || 7);
    const selectedGalleryFiles = [];

    function getCsrfToken() {
        return document.querySelector('input[name="_token"]')?.value || '';
    }

    // --- 1. Main Photo Handling ---
    const originalMainSrc = mainProductPhotoPreview?.dataset.originalSrc || '';

    mainImageInput?.addEventListener('change', function () {
        const file = this.files?.[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = function (e) {
            if (mainProductPhotoPreview) {
                mainProductPhotoPreview.src = e.target.result;
                mainProductPhotoPreview.style.opacity = '1';
            }
            if (mainPhotoTag) {
                mainPhotoTag.style.display = 'inline-block';
                mainPhotoTag.textContent = 'New File Selected';
                mainPhotoTag.className = 'badge bg-warning text-dark border mt-1 small';
            }
            if (setMainGalleryId) setMainGalleryId.value = '';
            if (removeMainImage) removeMainImage.value = '0';
            if (mainPhotoStatusNotice) {
                mainPhotoStatusNotice.textContent = '✓ New image selected for product card';
                mainPhotoStatusNotice.style.display = 'block';
            }
            document.querySelectorAll('.gallery-item-card .is-main-indicator').forEach(el => el.classList.add('d-none'));
            document.querySelectorAll('.gallery-item-card .btn-make-main').forEach(el => el.classList.remove('d-none'));
        };
        reader.readAsDataURL(file);
    });

    resetMainPhotoBtn?.addEventListener('click', function () {
        if (mainImageInput) mainImageInput.value = '';
        if (setMainGalleryId) setMainGalleryId.value = '';
        if (removeMainImage) removeMainImage.value = '0';
        if (mainProductPhotoPreview) {
            mainProductPhotoPreview.src = originalMainSrc || 'data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'80\' height=\'80\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%23a0aec0\' stroke-width=\'1.5\'><rect x=\'3\' y=\'3\' width=\'18\' height=\'18\' rx=\'2\'/><circle cx=\'8.5\' cy=\'8.5\' r=\'1.5\'/><path d=\'M21 15l-5-5L5 21\'/></svg>';
            mainProductPhotoPreview.style.opacity = originalMainSrc ? '1' : '0.5';
        }
        if (mainPhotoTag) {
            mainPhotoTag.style.display = originalMainSrc ? 'inline-block' : 'none';
            mainPhotoTag.textContent = 'Current Main';
            mainPhotoTag.className = 'badge bg-success-subtle text-success border border-success-subtle mt-1 small';
        }
        if (mainPhotoStatusNotice) {
            mainPhotoStatusNotice.style.display = 'none';
            mainPhotoStatusNotice.textContent = '';
        }
    });

    // --- 2. Existing Gallery Drag & Drop Reordering ---
    function updateExistingOrderBadges() {
        if (!existingGalleryGrid) return;
        const cards = existingGalleryGrid.querySelectorAll('.gallery-item-card:not(.to-remove)');
        cards.forEach((card, index) => {
            const badge = card.querySelector('.gallery-order-badge');
            if (badge) badge.textContent = `#${index + 1}`;
        });
        updateGalleryLimitMessage(selectedGalleryFiles.length);
    }

    let saveOrderTimeout = null;
    function syncExistingOrderToServer() {
        if (!existingGalleryGrid) return;
        const url = existingGalleryGrid.dataset.reorderUrl;
        if (!url) return;

        const order = Array.from(existingGalleryGrid.querySelectorAll('.gallery-item-card:not(.to-remove)'))
            .map(c => Number(c.dataset.imageId))
            .filter(Boolean);

        clearTimeout(saveOrderTimeout);
        saveOrderTimeout = setTimeout(() => {
            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ order })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success && reorderStatusToast) {
                    reorderStatusToast.classList.remove('d-none');
                    setTimeout(() => reorderStatusToast.classList.add('d-none'), 2500);
                }
            })
            .catch(err => console.error('Order save error:', err));
        }, 300);
    }

    if (existingGalleryGrid) {
        let draggedCard = null;

        existingGalleryGrid.addEventListener('dragstart', function (e) {
            const card = e.target.closest('.gallery-item-card');
            if (!card) return;
            draggedCard = card;
            card.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.dataset.imageId);
        });

        existingGalleryGrid.addEventListener('dragend', function () {
            if (draggedCard) draggedCard.classList.remove('is-dragging');
            existingGalleryGrid.querySelectorAll('.drop-target').forEach(el => el.classList.remove('drop-target'));
            draggedCard = null;
            updateExistingOrderBadges();
            syncExistingOrderToServer();
        });

        existingGalleryGrid.addEventListener('dragover', function (e) {
            e.preventDefault();
            if (!draggedCard) return;

            const targetCard = e.target.closest('.gallery-item-card');
            if (!targetCard || targetCard === draggedCard) return;

            existingGalleryGrid.querySelectorAll('.drop-target').forEach(el => el.classList.remove('drop-target'));
            targetCard.classList.add('drop-target');

            const rect = targetCard.getBoundingClientRect();
            const isAfter = (e.clientX - rect.left) > (rect.width / 2);
            if (isAfter) {
                targetCard.after(draggedCard);
            } else {
                targetCard.before(draggedCard);
            }
        });

        existingGalleryGrid.addEventListener('dragleave', function (e) {
            const targetCard = e.target.closest('.gallery-item-card');
            if (targetCard) targetCard.classList.remove('drop-target');
        });

        existingGalleryGrid.addEventListener('click', function (e) {
            const makeMainBtn = e.target.closest('.btn-make-main');
            if (makeMainBtn) {
                const card = makeMainBtn.closest('.gallery-item-card');
                const imageId = card.dataset.imageId;
                const imageUrl = card.dataset.imageUrl;

                if (setMainGalleryId) setMainGalleryId.value = imageId;
                if (removeMainImage) removeMainImage.value = '0';
                if (mainImageInput) mainImageInput.value = '';

                if (mainProductPhotoPreview) {
                    mainProductPhotoPreview.src = imageUrl;
                    mainProductPhotoPreview.style.opacity = '1';
                }
                if (mainPhotoTag) {
                    mainPhotoTag.style.display = 'inline-block';
                    mainPhotoTag.textContent = 'Selected as Main';
                    mainPhotoTag.className = 'badge bg-success text-white border mt-1 small';
                }
                if (mainPhotoStatusNotice) {
                    mainPhotoStatusNotice.textContent = '✓ Gallery photo set as Main Card Photo!';
                    mainPhotoStatusNotice.style.display = 'block';
                }

                existingGalleryGrid.querySelectorAll('.is-main-indicator').forEach(el => el.classList.add('d-none'));
                existingGalleryGrid.querySelectorAll('.btn-make-main').forEach(el => el.classList.remove('d-none'));
                card.querySelector('.is-main-indicator')?.classList.remove('d-none');
                makeMainBtn.classList.add('d-none');

                const setMainUrl = existingGalleryGrid.dataset.setMainUrl;
                if (setMainUrl) {
                    fetch(setMainUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ image_id: imageId })
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success && reorderStatusToast) {
                            reorderStatusToast.textContent = 'Main Photo Set! ✓';
                            reorderStatusToast.classList.remove('d-none');
                            setTimeout(() => {
                                reorderStatusToast.classList.add('d-none');
                                reorderStatusToast.innerHTML = '<i class="fas fa-check me-1"></i> Order Saved!';
                            }, 2500);
                        }
                    })
                    .catch(err => console.error(err));
                }
                return;
            }

            const moveLeftBtn = e.target.closest('.btn-move-left');
            if (moveLeftBtn) {
                const card = moveLeftBtn.closest('.gallery-item-card');
                const prev = card.previousElementSibling;
                if (prev && prev.classList.contains('gallery-item-card')) {
                    prev.before(card);
                    updateExistingOrderBadges();
                    syncExistingOrderToServer();
                }
                return;
            }

            const moveRightBtn = e.target.closest('.btn-move-right');
            if (moveRightBtn) {
                const card = moveRightBtn.closest('.gallery-item-card');
                const next = card.nextElementSibling;
                if (next && next.classList.contains('gallery-item-card')) {
                    next.after(card);
                    updateExistingOrderBadges();
                    syncExistingOrderToServer();
                }
                return;
            }

            const deleteBtn = e.target.closest('.btn-delete-existing');
            if (deleteBtn) {
                const card = deleteBtn.closest('.gallery-item-card');
                if (!confirm('Are you sure you want to remove this photo?')) return;

                const imageId = card.dataset.imageId;
                const checkbox = card.querySelector('.remove-gallery-checkbox');
                if (checkbox) checkbox.checked = true;

                card.classList.add('to-remove');
                card.style.display = 'none';
                updateExistingOrderBadges();

                const deleteUrlBase = existingGalleryGrid.dataset.deleteUrlBase;
                if (deleteUrlBase) {
                    fetch(`${deleteUrlBase}/${imageId}`, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'Accept': 'application/json'
                        }
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            card.remove();
                            updateExistingOrderBadges();
                        }
                    })
                    .catch(err => console.error(err));
                }
                return;
            }
        });
    }

    // --- 3. Newly Picked Photos ---
    function currentExistingGalleryCount() {
        if (!existingGalleryGrid) return 0;
        return existingGalleryGrid.querySelectorAll('.gallery-item-card:not(.to-remove)').length;
    }

    function updateGalleryLimitMessage(selectedFilesCount = 0) {
        if (!galleryLimitMessage) return;

        const currentCount = currentExistingGalleryCount();
        const totalCount = currentCount + selectedFilesCount;
        const remainingCount = Math.max(maxGalleryPhotos - currentCount, 0);

        galleryLimitMessage.textContent = `${totalCount}/${maxGalleryPhotos} active (${remainingCount} left)`;
        galleryLimitMessage.className = `small ${totalCount > maxGalleryPhotos || totalCount < 1 ? 'text-danger fw-bold' : 'text-muted'}`;

        if (galleryCountBadge) {
            galleryCountBadge.textContent = `${totalCount}/${maxGalleryPhotos} photos`;
            galleryCountBadge.className = `badge ${totalCount > 0 && totalCount <= maxGalleryPhotos ? 'bg-success' : 'bg-danger'}`;
        }
    }

    function syncGalleryInputFiles() {
        if (!galleryInput || typeof DataTransfer === 'undefined') return;
        const transfer = new DataTransfer();
        selectedGalleryFiles.forEach((file) => transfer.items.add(file));
        galleryInput.files = transfer.files;
    }

    function renderGalleryPreview() {
        if (!galleryPreview || !newGalleryPreviewSection) return;
        galleryPreview.innerHTML = '';

        if (selectedGalleryFiles.length === 0) {
            newGalleryPreviewSection.classList.add('d-none');
            return;
        }

        newGalleryPreviewSection.classList.remove('d-none');

        selectedGalleryFiles.forEach((file, index) => {
            const card = document.createElement('div');
            card.className = 'new-gallery-card border rounded-3 p-2 bg-white position-relative shadow-sm';
            card.draggable = true;
            card.dataset.index = String(index);

            const topRow = document.createElement('div');
            topRow.className = 'd-flex justify-content-between align-items-center mb-1';
            topRow.innerHTML = `<span class="gallery-drag-handle text-muted"><i class="fas fa-grip-vertical"></i></span><span class="badge bg-secondary rounded-pill small">#${index + 1}</span>`;

            const imgContainer = document.createElement('div');
            imgContainer.className = 'rounded overflow-hidden border mb-1 bg-light';
            imgContainer.style.width = '100%';
            imgContainer.style.height = '70px';

            const img = document.createElement('img');
            img.alt = file.name;
            img.className = 'w-100 h-100 rounded';
            img.style.objectFit = 'cover';
            img.src = URL.createObjectURL(file);
            img.onload = () => URL.revokeObjectURL(img.src);
            imgContainer.appendChild(img);

            const name = document.createElement('div');
            name.className = 'small text-muted text-truncate mb-1';
            name.title = file.name;
            name.textContent = file.name;

            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'btn btn-xs btn-outline-danger w-100 remove-selected-gallery';
            removeButton.dataset.index = String(index);
            removeButton.innerHTML = '<i class="fas fa-trash-alt me-1"></i> Remove';

            card.appendChild(topRow);
            card.appendChild(imgContainer);
            card.appendChild(name);
            card.appendChild(removeButton);
            galleryPreview.appendChild(card);
        });
    }

    if (galleryPreview) {
        let draggedNewCard = null;

        galleryPreview.addEventListener('dragstart', function (e) {
            const card = e.target.closest('.new-gallery-card');
            if (!card) return;
            draggedNewCard = card;
            card.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.dataset.index);
        });

        galleryPreview.addEventListener('dragend', function () {
            if (draggedNewCard) draggedNewCard.classList.remove('is-dragging');
            galleryPreview.querySelectorAll('.drop-target').forEach(el => el.classList.remove('drop-target'));
            draggedNewCard = null;
        });

        galleryPreview.addEventListener('dragover', function (e) {
            e.preventDefault();
            if (!draggedNewCard) return;

            const targetCard = e.target.closest('.new-gallery-card');
            if (!targetCard || targetCard === draggedNewCard) return;

            const fromIdx = Number(draggedNewCard.dataset.index);
            const toIdx = Number(targetCard.dataset.index);

            const movedItem = selectedGalleryFiles.splice(fromIdx, 1)[0];
            selectedGalleryFiles.splice(toIdx, 0, movedItem);

            syncGalleryInputFiles();
            renderGalleryPreview();
        });

        galleryPreview.addEventListener('click', function (e) {
            const button = e.target.closest('.remove-selected-gallery');
            if (!button) return;

            selectedGalleryFiles.splice(Number(button.dataset.index), 1);
            syncGalleryInputFiles();
            renderGalleryPreview();
            updateGalleryLimitMessage(selectedGalleryFiles.length);
        });
    }

    galleryInput?.addEventListener('change', function () {
        const files = Array.from(this.files || []);
        const remainingCount = Math.max(maxGalleryPhotos - currentExistingGalleryCount(), 0);
        const currentKeys = new Set(selectedGalleryFiles.map(f => `${f.name}-${f.size}`));
        const newFiles = files.filter(f => !currentKeys.has(`${f.name}-${f.size}`));
        const nextFiles = [...selectedGalleryFiles, ...newFiles];

        if (nextFiles.length > remainingCount) {
            alert(`You can keep a maximum of ${maxGalleryPhotos} product detail photos. You can upload only ${remainingCount} more photo${remainingCount === 1 ? '' : 's'} right now.`);
            syncGalleryInputFiles();
            return;
        }

        selectedGalleryFiles.splice(0, selectedGalleryFiles.length, ...nextFiles);
        syncGalleryInputFiles();
        renderGalleryPreview();
        updateGalleryLimitMessage(selectedGalleryFiles.length);
    });

    // --- 4. Package Rows Management ---
    function detectUnitFromText(text) {
        text = String(text || '').toLowerCase().trim();
        if (text.includes('family')) return 'family pack';
        if (/\b(?:kg|kgs|kilo|kilogram)\b/.test(text)) return 'kg';
        if (/\b(?:ml)\b/.test(text)) return 'ml';
        if (/\b(?:litre|liter|ltr|\bl\b)/.test(text)) return 'Litre';
        if (/\b(?:g|gm|gms|gram|grams)\b/.test(text)) return 'g';
        if (/\b(?:pcs|piece|pieces)\b/.test(text)) return 'pcs';
        if (/\b(?:pack|combo|box)\b/.test(text)) return 'pack';
        return 'g';
    }

    function packageRowTemplate(index, defaultSize = '', defaultUnit = '') {
        const pSize = defaultSize || '';
        const pUnit = defaultUnit || (defaultSize ? detectUnitFromText(defaultSize) : 'g');
        return `
            <div class="package-row border rounded-3 bg-light-subtle p-3 position-relative">
                <input type="hidden" name="packages[${index}][id]" value="">
                <div class="d-flex justify-content-between align-items-center pb-2 mb-3 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-semibold">
                            Package #<span class="package-number">${index + 1}</span>
                        </span>
                        <span class="badge bg-white text-dark border px-2 py-1 package-preview-label fw-bold">
                            ${pSize || 'New Package'}
                        </span>
                    </div>
                    <button type="button" class="btn btn-xs btn-outline-danger remove-package-row px-2 py-1" title="Remove this package option">
                        <i class="fas fa-trash-alt me-1"></i> Remove
                    </button>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted mb-1">Preset Size</label>
                        <select class="form-select form-select-sm package-preset-select">
                            <option value="">-- Choose Preset --</option>
                            <optgroup label="Solids (g / kg)">
                                <option value="100g pack" ${pSize === '100g pack' ? 'selected' : ''}>100g pack</option>
                                <option value="250g pack" ${pSize === '250g pack' ? 'selected' : ''}>250g pack</option>
                                <option value="500g pack" ${pSize === '500g pack' ? 'selected' : ''}>500g pack</option>
                                <option value="1kg pack" ${pSize === '1kg pack' ? 'selected' : ''}>1kg pack</option>
                                <option value="2kg pack" ${pSize === '2kg pack' ? 'selected' : ''}>2kg pack</option>
                                <option value="5kg pack" ${pSize === '5kg pack' ? 'selected' : ''}>5kg pack</option>
                                <option value="5kg family pack" ${pSize === '5kg family pack' ? 'selected' : ''}>5kg family pack ⭐</option>
                                <option value="10kg pack" ${pSize === '10kg pack' ? 'selected' : ''}>10kg pack</option>
                                <option value="25kg sack" ${pSize === '25kg sack' ? 'selected' : ''}>25kg sack</option>
                            </optgroup>
                            <optgroup label="Liquids (ml / Litre)">
                                <option value="100ml bottle" ${pSize === '100ml bottle' ? 'selected' : ''}>100ml bottle</option>
                                <option value="250ml bottle" ${pSize === '250ml bottle' ? 'selected' : ''}>250ml bottle</option>
                                <option value="500ml bottle" ${pSize === '500ml bottle' ? 'selected' : ''}>500ml bottle</option>
                                <option value="1 Litre bottle" ${pSize === '1 Litre bottle' ? 'selected' : ''}>1 Litre bottle</option>
                                <option value="2 Litre" ${pSize === '2 Litre' ? 'selected' : ''}>2 Litre</option>
                                <option value="5 Litre can" ${pSize === '5 Litre can' ? 'selected' : ''}>5 Litre can</option>
                                <option value="15 Litre tin" ${pSize === '15 Litre tin' ? 'selected' : ''}>15 Litre tin</option>
                            </optgroup>
                            <optgroup label="Counts &amp; Combos">
                                <option value="1 Pack" ${pSize === '1 Pack' ? 'selected' : ''}>1 Pack</option>
                                <option value="2 Pack Combo" ${pSize === '2 Pack Combo' ? 'selected' : ''}>2 Pack Combo</option>
                            </optgroup>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-1">Display Label <span class="text-danger">*</span></label>
                        <input type="text" name="packages[${index}][label]" class="form-control form-control-sm package-label-input" value="${pSize}" placeholder="e.g. 500g / 1kg" required>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">Unit</label>
                        <select class="form-select form-select-sm package-unit-select">
                            <option value="g" ${pUnit === 'g' ? 'selected' : ''}>Grams (g)</option>
                            <option value="kg" ${pUnit === 'kg' ? 'selected' : ''}>Kilograms (kg)</option>
                            <option value="ml" ${pUnit === 'ml' ? 'selected' : ''}>Millilitres (ml)</option>
                            <option value="Litre" ${pUnit === 'Litre' ? 'selected' : ''}>Litres</option>
                            <option value="family pack" ${pUnit === 'family pack' ? 'selected' : ''}>Family Pack</option>
                            <option value="pack" ${pUnit === 'pack' ? 'selected' : ''}>Pack</option>
                            <option value="pcs">Pieces</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-1">Package SKU</label>
                        <input type="text" name="packages[${index}][sku]" class="form-control form-control-sm" placeholder="Auto if empty">
                    </div>
                </div>

                <div class="row g-2 p-2 rounded-2 bg-white border align-items-end">
                    <div class="col-12 col-md-5">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label class="form-label small fw-semibold mb-0">Regular Price <span class="text-danger">*</span></label>
                            <span class="sale-price-auto-badge badge bg-success-subtle text-success border border-success-subtle px-2 py-0" style="font-size: 0.7rem; display: none;"></span>
                        </div>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text fw-bold">₹</span>
                            <input type="number" step="0.01" name="packages[${index}][price]" class="form-control package-price-input" placeholder="750" required>
                        </div>
                    </div>

                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-semibold mb-1">Stock Qty <span class="text-danger">*</span></label>
                        <input type="number" name="packages[${index}][stock_qty]" class="form-control form-control-sm" value="0" min="0" required>
                    </div>

                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold mb-1">Status</label>
                        <select name="packages[${index}][status]" class="form-select form-select-sm">
                            <option value="active" selected>Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
        `;
    }

    function reindexPackageRows() {
        if (!packageRows) return;
        packageRows.querySelectorAll('.package-row').forEach((row, index) => {
            const numSpan = row.querySelector('.package-number');
            if (numSpan) numSpan.textContent = index + 1;
            row.querySelectorAll('input, select').forEach((field) => {
                if (field.name) {
                    field.name = field.name.replace(/packages\[\d+\]/, `packages[${index}]`);
                }
            });
        });
    }

    addPackageRow?.addEventListener('click', function () {
        if (!packageRows) return;
        packageRows.insertAdjacentHTML('beforeend', packageRowTemplate(packageRows.querySelectorAll('.package-row').length));
        setTimeout(recalculateSalePrices, 60);
        syncCertificatePackSizeOptions();
    });

    packageRows?.addEventListener('change', function (event) {
        const presetSelect = event.target.closest('.package-preset-select');
        if (presetSelect) {
            const row = presetSelect.closest('.package-row');
            const labelInput = row?.querySelector('.package-label-input');
            const unitSelect = row?.querySelector('.package-unit-select');
            const previewLabel = row?.querySelector('.package-preview-label');
            const val = presetSelect.value;
            if (val && labelInput) {
                labelInput.value = val;
                if (previewLabel) previewLabel.textContent = val;
                if (unitSelect) {
                    unitSelect.value = detectUnitFromText(val);
                }
                syncCertificatePackSizeOptions();
            }
            return;
        }

        const unitSelect = event.target.closest('.package-unit-select');
        if (unitSelect) {
            const row = unitSelect.closest('.package-row');
            const labelInput = row?.querySelector('.package-label-input');
            const previewLabel = row?.querySelector('.package-preview-label');
            if (labelInput) {
                const currentVal = labelInput.value.trim();
                const selectedUnit = unitSelect.value;
                const match = currentVal.match(/^(\d+(?:\.\d+)?)\s*(?:g|gm|gms|kg|kgs|ml|l|ltr|litre|liter|pack|pcs)?\s*(.*)$/i);
                if (match) {
                    const num = match[1];
                    const extra = match[2].trim();
                    let suffix = selectedUnit;
                    if (selectedUnit === 'family pack') {
                        suffix = num + 'kg family pack';
                    } else if (selectedUnit === 'Litre') {
                        suffix = num + ' Litre' + (extra ? ' ' + extra : ' bottle');
                    } else if (selectedUnit === 'ml') {
                        suffix = num + 'ml' + (extra ? ' ' + extra : ' bottle');
                    } else if (selectedUnit === 'kg') {
                        suffix = num + 'kg' + (extra ? ' ' + extra : ' pack');
                    } else if (selectedUnit === 'g') {
                        suffix = num + 'g' + (extra ? ' ' + extra : ' pack');
                    } else {
                        suffix = num + ' ' + selectedUnit;
                    }
                    labelInput.value = suffix;
                    if (previewLabel) previewLabel.textContent = suffix;
                    syncCertificatePackSizeOptions();
                }
            }
            return;
        }
    });

    packageRows?.addEventListener('input', function (event) {
        const labelInput = event.target.closest('.package-label-input');
        if (labelInput) {
            const row = labelInput.closest('.package-row');
            const unitSelect = row?.querySelector('.package-unit-select');
            const previewLabel = row?.querySelector('.package-preview-label');
            if (previewLabel) previewLabel.textContent = labelInput.value.trim() || 'New Package';
            if (unitSelect && labelInput.value.trim().length >= 2) {
                const detected = detectUnitFromText(labelInput.value);
                if (detected) unitSelect.value = detected;
            }
            syncCertificatePackSizeOptions();
        }
    });

    document.querySelectorAll('.quick-add-size').forEach((btn) => {
        btn.addEventListener('click', function () {
            const size = this.dataset.size || '';
            const unit = this.dataset.unit || detectUnitFromText(size);
            if (!packageRows) return;

            const rows = packageRows.querySelectorAll('.package-row');
            if (rows.length === 1) {
                const firstLabel = rows[0].querySelector('.package-label-input');
                if (firstLabel && !firstLabel.value.trim()) {
                    firstLabel.value = size;
                    const uSel = rows[0].querySelector('.package-unit-select');
                    if (uSel) uSel.value = unit;
                    const pSel = rows[0].querySelector('.package-preset-select');
                    if (pSel) pSel.value = size;
                    const prevBadge = rows[0].querySelector('.package-preview-label');
                    if (prevBadge) prevBadge.textContent = size;
                    syncCertificatePackSizeOptions();
                    return;
                }
            }

            const newIndex = rows.length;
            packageRows.insertAdjacentHTML('beforeend', packageRowTemplate(newIndex, size, unit));
            setTimeout(recalculateSalePrices, 60);
            syncCertificatePackSizeOptions();
        });
    });

    packageRows?.addEventListener('click', function (event) {
        const button = event.target.closest('.remove-package-row');
        if (!button) return;

        const rows = packageRows.querySelectorAll('.package-row');
        if (rows.length <= 1) {
            alert('At least one package size is required.');
            return;
        }

        const row = button.closest('.package-row');
        const variationId = row?.querySelector('input[name$="[id]"]')?.value;
        const form = packageRows.closest('form');

        if (variationId && form && !form.querySelector(`input[name="removed_packages[]"][value="${variationId}"]`)) {
            const removedInput = document.createElement('input');
            removedInput.type = 'hidden';
            removedInput.name = 'removed_packages[]';
            removedInput.value = variationId;
            form.appendChild(removedInput);
        }

        row?.remove();
        reindexPackageRows();
        syncCertificatePackSizeOptions();
    });

    // --- 5. Certificate Reports Management (with Pack Size Sync) ---
    const certificateReportsList = document.getElementById('certificateReportsList');
    const btnAddCertificateReport = document.getElementById('btnAddCertificateReport');
    const noCertificateReportsNotice = document.getElementById('noCertificateReportsNotice');

    function getActivePackageLabels() {
        const labels = [];
        document.querySelectorAll('#packageRows .package-label-input').forEach((input) => {
            const val = input.value.trim();
            if (val && !labels.some((existing) => existing.toLowerCase() === val.toLowerCase())) {
                labels.push(val);
            }
        });
        return labels;
    }

    function updateCertPackBadge(row, value) {
        const badge = row?.querySelector('.cert-pack-badge');
        if (!badge) return;
        badge.textContent = value ? `📦 ${value}` : '🌐 All Pack Sizes';
    }

    function syncCertificatePackSizeOptions() {
        if (!certificateReportsList) return;
        const labels = getActivePackageLabels();

        certificateReportsList.querySelectorAll('.certificate-report-row').forEach((row) => {
            const select = row.querySelector('.cert-pack-size-select');
            if (!select) return;

            const currentVal = (select.value || select.dataset.selectedPack || '').trim();
            select.innerHTML = '';

            const defaultOpt = document.createElement('option');
            defaultOpt.value = '';
            defaultOpt.textContent = 'All Pack Sizes (Show on all)';
            select.appendChild(defaultOpt);

            let matchedVal = '';
            labels.forEach((label) => {
                const opt = document.createElement('option');
                opt.value = label;
                opt.textContent = label;
                if (currentVal && label.toLowerCase() === currentVal.toLowerCase()) {
                    matchedVal = label;
                }
                select.appendChild(opt);
            });

            if (currentVal && !matchedVal) {
                const savedOpt = document.createElement('option');
                savedOpt.value = currentVal;
                savedOpt.textContent = currentVal;
                select.appendChild(savedOpt);
                matchedVal = currentVal;
            }

            select.value = matchedVal;
            select.dataset.selectedPack = matchedVal;
            updateCertPackBadge(row, matchedVal);
        });
    }

    function certificateReportTemplate(index) {
        return `
            <div class="certificate-report-row border rounded-3 bg-light-subtle p-3 position-relative">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-3 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold">
                            <i class="fas fa-file-medical-alt me-1"></i> Report Box #<span class="report-box-num">${index + 1}</span>
                        </span>
                        <span class="badge bg-white text-dark border cert-pack-badge fw-semibold">
                            🌐 All Pack Sizes
                        </span>
                    </div>
                    <button type="button" class="btn btn-xs btn-outline-danger remove-certificate-report-btn px-2 py-1" title="Remove this report box">
                        <i class="fas fa-trash-alt me-1"></i> Remove Box
                    </button>
                </div>
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-dark mb-1">Pack Size Selection</label>
                        <select name="certificate_reports[${index}][pack_size]" class="form-select form-select-sm cert-pack-size-select" data-selected-pack="">
                            <option value="">All Pack Sizes (Show on all)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-dark mb-1">Report Title <span class="text-danger">*</span></label>
                        <input type="text" name="certificate_reports[${index}][title]" class="form-control form-control-sm" placeholder="e.g. In-Vivo & In-Vitro" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-dark mb-1">Short Badge / Subtitle</label>
                        <input type="text" name="certificate_reports[${index}][short_desc]" class="form-control form-control-sm" placeholder="e.g. NABL Lab Tested" value="Certified">
                    </div>
                    <div class="col-12 mt-2">
                        <label class="form-label small fw-semibold text-dark mb-1">Certificate Report Image (Opens in Popup)</label>
                        <input type="file" name="certificate_reports_file[${index}]" class="form-control form-control-sm" accept="image/*">
                        <small class="text-muted">Upload certificate or lab test image (JPEG, PNG, WebP). Max 12MB.</small>
                    </div>
                </div>
            </div>
        `;
    }

    function reindexCertificateReports() {
        if (!certificateReportsList) return;
        const rows = certificateReportsList.querySelectorAll('.certificate-report-row');
        if (noCertificateReportsNotice) {
            noCertificateReportsNotice.style.display = rows.length === 0 ? 'block' : 'none';
        }
        rows.forEach((row, index) => {
            const numSpan = row.querySelector('.report-box-num');
            if (numSpan) numSpan.textContent = index + 1;
            row.querySelectorAll('input, select, textarea').forEach((field) => {
                if (field.name) {
                    field.name = field.name.replace(/certificate_reports(?:_file)?\[\d+\]/, function (match) {
                        return match.startsWith('certificate_reports_file')
                            ? `certificate_reports_file[${index}]`
                            : `certificate_reports[${index}]`;
                    });
                }
            });
        });
    }

    btnAddCertificateReport?.addEventListener('click', function () {
        if (!certificateReportsList) return;
        if (noCertificateReportsNotice) noCertificateReportsNotice.style.display = 'none';
        const currentCount = certificateReportsList.querySelectorAll('.certificate-report-row').length;
        certificateReportsList.insertAdjacentHTML('beforeend', certificateReportTemplate(currentCount));
        reindexCertificateReports();
        syncCertificatePackSizeOptions();
    });

    certificateReportsList?.addEventListener('change', function (event) {
        const select = event.target.closest('.cert-pack-size-select');
        if (!select) return;
        select.dataset.selectedPack = select.value;
        updateCertPackBadge(select.closest('.certificate-report-row'), select.value);
    });

    certificateReportsList?.addEventListener('click', function (event) {
        const button = event.target.closest('.remove-certificate-report-btn');
        if (!button) return;
        const row = button.closest('.certificate-report-row');
        row?.remove();
        reindexCertificateReports();
    });

    // --- 6. Packaging Type Sync ---
    const pkgInput = document.getElementById('packaging_type_input');
    const pkgSelect = document.getElementById('packaging_preset_select');
    const pkgPills = document.querySelectorAll('.packaging-pill');

    function highlightActivePill(val) {
        pkgPills.forEach(pill => {
            if (pill.dataset.val.toLowerCase() === (val || '').trim().toLowerCase()) {
                pill.classList.remove('bg-light', 'text-dark');
                pill.classList.add('bg-success', 'text-white');
            } else {
                pill.classList.remove('bg-success', 'text-white');
                if (!pill.classList.contains('bg-light')) pill.classList.add('bg-light', 'text-dark');
            }
        });
    }

    if (pkgInput && pkgSelect) {
        if (pkgInput.value) {
            let matched = false;
            for (let i = 0; i < pkgSelect.options.length; i++) {
                const opt = pkgSelect.options[i];
                if (opt.value && opt.value !== '__custom__' && opt.value.toLowerCase() === pkgInput.value.trim().toLowerCase()) {
                    pkgSelect.value = opt.value;
                    matched = true;
                    break;
                }
            }
            if (!matched && pkgInput.value.trim() !== '') {
                pkgSelect.value = '__custom__';
            }
            highlightActivePill(pkgInput.value);
        }

        pkgSelect.addEventListener('change', function () {
            if (this.value && this.value !== '__custom__') {
                pkgInput.value = this.value;
                highlightActivePill(this.value);
            } else if (this.value === '__custom__') {
                pkgInput.focus();
                highlightActivePill('');
            }
        });

        pkgPills.forEach(pill => {
            pill.addEventListener('click', function () {
                const val = this.dataset.val;
                if (val) {
                    pkgInput.value = val;
                    pkgSelect.value = val;
                    highlightActivePill(val);
                }
            });
        });

        pkgInput.addEventListener('input', function () {
            highlightActivePill(this.value);
        });
    }

    // --- 7. Promotional Offer Interactive Controls ---
    const offerSwitch = document.getElementById('enableProductOfferSwitch');
    const offerIsActive = document.getElementById('productOfferIsActive');
    const offerContainer = document.getElementById('productOfferFieldsContainer');
    const offerTypeSelect = document.getElementById('productOfferTypeSelect');
    const offerDiscountBox = document.getElementById('productOfferDiscountBox');
    const offerBogoBox = document.getElementById('productOfferBogoBox');
    const offerValuePrefix = document.getElementById('productOfferValuePrefix');
    const offerDiscountVal = document.getElementById('productOfferDiscountVal');
    const offerBuyQty = document.getElementById('productOfferBuyQty');
    const offerGetQty = document.getElementById('productOfferGetQty');
    const offerBadgeInput = document.getElementById('productOfferBadgeInput');

    function recalculateSalePrices() {
        const isOfferEnabled = Boolean(offerSwitch && offerSwitch.checked && (!offerIsActive || offerIsActive.checked));
        const type = offerTypeSelect ? offerTypeSelect.value : 'percentage';
        const discVal = parseFloat(offerDiscountVal?.value || 0);

        const rows = document.querySelectorAll('.package-row');
        rows.forEach(row => {
            const priceInput = row.querySelector('.package-price-input');
            const autoBadge = row.querySelector('.sale-price-auto-badge');

            if (!priceInput || !autoBadge) return;

            const regPrice = parseFloat(priceInput.value);

            if (isOfferEnabled && !isNaN(regPrice) && regPrice > 0 && discVal > 0 && (type === 'percentage' || type === 'flat')) {
                let computedSale = regPrice;
                let discountNote = '';
                if (type === 'percentage') {
                    const pct = Math.min(100, Math.max(0, discVal));
                    computedSale = Math.max(0, regPrice * (1 - (pct / 100)));
                    discountNote = `${pct}% OFF`;
                } else if (type === 'flat') {
                    computedSale = Math.max(0, regPrice - discVal);
                    discountNote = `₹${discVal} OFF`;
                }

                if (computedSale < regPrice) {
                    const formattedSale = (Math.round(computedSale * 100) / 100).toFixed(2).replace(/\.00$/, '');
                    autoBadge.textContent = `Sale: ₹${formattedSale} (${discountNote})`;
                    autoBadge.style.display = 'inline-block';
                } else {
                    autoBadge.style.display = 'none';
                }
            } else if (isOfferEnabled && type === 'bogo') {
                autoBadge.textContent = 'BOGO Offer Active';
                autoBadge.style.display = 'inline-block';
            } else {
                autoBadge.style.display = 'none';
            }
        });
    }

    if (offerSwitch && offerContainer) {
        offerSwitch.addEventListener('change', function () {
            offerContainer.style.display = this.checked ? 'block' : 'none';
            recalculateSalePrices();
        });
    }

    offerIsActive?.addEventListener('change', recalculateSalePrices);

    function syncOfferTypeUI() {
        if (!offerTypeSelect) return;
        const type = offerTypeSelect.value;
        if (type === 'bogo') {
            if (offerDiscountBox) offerDiscountBox.style.display = 'none';
            if (offerBogoBox) offerBogoBox.style.display = 'block';
        } else {
            if (offerDiscountBox) offerDiscountBox.style.display = 'block';
            if (offerBogoBox) offerBogoBox.style.display = 'none';
            if (offerValuePrefix) {
                offerValuePrefix.textContent = type === 'flat' ? '₹' : '%';
            }
        }
    }

    if (offerTypeSelect) {
        offerTypeSelect.addEventListener('change', function () {
            syncOfferTypeUI();
            if (offerBadgeInput && !offerBadgeInput.value.trim()) {
                const type = offerTypeSelect.value;
                if (type === 'percentage') {
                    offerBadgeInput.value = (offerDiscountVal?.value || 20) + '% OFF';
                } else if (type === 'flat') {
                    offerBadgeInput.value = '₹' + (offerDiscountVal?.value || 50) + ' OFF';
                } else if (type === 'bogo') {
                    offerBadgeInput.value = 'BUY ' + (offerBuyQty?.value || 1) + ' GET ' + (offerGetQty?.value || 1) + ' FREE';
                }
            }
            recalculateSalePrices();
        });
    }

    offerDiscountVal?.addEventListener('input', recalculateSalePrices);

    packageRows?.addEventListener('input', function (event) {
        if (event.target.closest('.package-price-input')) {
            recalculateSalePrices();
        }
    });

    // Initial sync on load
    syncCertificatePackSizeOptions();
    recalculateSalePrices();
    updateGalleryLimitMessage(selectedGalleryFiles.length);
});
</script>
