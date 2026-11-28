@php
    $adminSeenKey = fn (string $section) => 'admin_menu_seen_' . $section . '_' . (auth()->id() ?? 'guest');
    $safeSeenAt = function (string $section) use ($adminSeenKey) {
        $key = $adminSeenKey($section);
        $value = \Illuminate\Support\Facades\Cache::get($key);

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_string($value) && strtotime($value) !== false) {
            return $value;
        }

        if ($value !== null) {
            \Illuminate\Support\Facades\Cache::forget($key);
        }

        return null;
    };
    $lastSeenOrdersAt = $safeSeenAt('orders');
    $lastSeenInquiriesAt = $safeSeenAt('inquiries');
    $lastSeenReviewsAt = $safeSeenAt('reviews');
    // 15% Warehouse Low Stock Alert calculation
    $warehouseLowBatches = \Illuminate\Support\Facades\Schema::hasTable('product_batches')
        ? \App\Models\ProductBatch::with('product')
            ->where('status', 'active')
            ->where('current_qty', '>', 0)
            ->whereRaw('current_qty <= (initial_qty * 0.15)')
            ->get()
        : collect();

    $warehouseLowProducts = \App\Models\Product::with(['variations', 'batches'])
        ->where('status', 'active')
        ->get()
        ->filter(fn ($p) => (int) $p->available_stock <= max((int) ($p->low_stock_qty ?? 0), 10))
        ->values();

    $warehouseLowStockCount = $warehouseLowBatches->count() + $warehouseLowProducts->count();
    $warehouseLowStockList = collect($warehouseLowBatches->map(fn($b) => ($b->product?->name ?? 'Product') . ' (Batch ' . $b->batch_number . ': ' . $b->current_qty . '/' . $b->initial_qty . ' left)'))
        ->concat($warehouseLowProducts->map(fn($p) => $p->name . ' (' . $p->available_stock . ' left)'))
        ->toBase()
        ->unique()
        ->values();

    $lowStockCount = $warehouseLowStockCount;
    $pendingOrdersCount = \App\Models\Order::where('status', 'pending')->count();
    $pendingInquiriesCount = \App\Models\Inquiry::where('status', 'pending')->count();
    $pendingProductReviewsCount = \Illuminate\Support\Facades\Schema::hasTable('product_reviews') ? \App\Models\ProductReview::where('status', 'pending')->count() : 0;
    $pendingTestimonialsCount = \Illuminate\Support\Facades\Schema::hasTable('testimonials') ? \App\Models\Testimonial::where('status', 'pending')->count() : 0;
    $pendingReviewsCount = $pendingProductReviewsCount + $pendingTestimonialsCount;
    $newOrdersMenuCount = \App\Models\Order::where('status', 'pending')
        ->when($lastSeenOrdersAt, fn ($query) => $query->where('created_at', '>', $lastSeenOrdersAt))
        ->count();
    $newInquiriesMenuCount = \App\Models\Inquiry::where('status', 'pending')
        ->when($lastSeenInquiriesAt, fn ($query) => $query->where('created_at', '>', $lastSeenInquiriesAt))
        ->count();
    $newProductReviewsCount = \Illuminate\Support\Facades\Schema::hasTable('product_reviews')
        ? \App\Models\ProductReview::where('status', 'pending')
            ->when($lastSeenReviewsAt, fn ($query) => $query->where('created_at', '>', $lastSeenReviewsAt))
            ->count()
        : 0;
    $newTestimonialsMenuCount = \Illuminate\Support\Facades\Schema::hasTable('testimonials')
        ? \App\Models\Testimonial::where('status', 'pending')
            ->when($lastSeenReviewsAt, fn ($query) => $query->where('created_at', '>', $lastSeenReviewsAt))
            ->count()
        : 0;
    $newReviewsMenuCount = $newProductReviewsCount + $newTestimonialsMenuCount;
    // Fallback: If there are ANY pending testimonials, ensure the admin sees the notification!
    if ($pendingTestimonialsCount > 0 && $newReviewsMenuCount === 0) {
        $newReviewsMenuCount = $pendingTestimonialsCount;
    }
    $lastSeenConsultationsAt = $safeSeenAt('consultations');
    $pendingConsultationsCount = \Illuminate\Support\Facades\Schema::hasTable('consultation_requests')
        ? \App\Models\ConsultationRequest::where('admin_approved', false)->count()
        : 0;
    $newConsultationsMenuCount = \Illuminate\Support\Facades\Schema::hasTable('consultation_requests')
        ? \App\Models\ConsultationRequest::where('admin_approved', false)
            ->when($lastSeenConsultationsAt, fn ($query) => $query->where('created_at', '>', $lastSeenConsultationsAt))
            ->count()
        : 0;
    if ($pendingConsultationsCount > 0 && $newConsultationsMenuCount === 0) {
        $newConsultationsMenuCount = $pendingConsultationsCount;
    }
    $totalNotifications = $lowStockCount + $pendingOrdersCount + $pendingInquiriesCount + $pendingReviewsCount + $pendingConsultationsCount;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin Panel') - Prakruti Corporation</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --sidebar-bg: linear-gradient(135deg, #2d5a27 0%, #193a15 100%);
            --theme-btn-bg: linear-gradient(135deg, #2d5a27 0%, #193a15 100%);
        }
        @keyframes flashBorderPulse {
            0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.45); }
            70% { box-shadow: 0 0 0 10px rgba(220, 53, 69, 0); }
            100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
        }
        @keyframes pulseBellIcon {
            0%, 100% { transform: scale(1) rotate(0deg); }
            20% { transform: scale(1.1) rotate(12deg); }
            40% { transform: scale(1.1) rotate(-12deg); }
            60% { transform: scale(1.1) rotate(6deg); }
            80% { transform: scale(1) rotate(-6deg); }
        }
        .flash-low-stock-banner {
            animation: flashBorderPulse 2.2s infinite;
            border-left: 6px solid #dc3545 !important;
            background: linear-gradient(90deg, #fff5f5 0%, #fffbf0 100%) !important;
        }
        .flash-pulse-icon {
            display: inline-block;
            animation: pulseBellIcon 2.2s infinite ease-in-out;
        }
        body { background: #faf8f3; font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif; overflow-x: hidden; }
        .sidebar { 
            background: var(--sidebar-bg); 
            min-height: 100vh; 
            padding: 16px 12px 30px 12px; 
            transition: background 0.3s ease; 
            box-shadow: 2px 0 10px rgba(0,0,0,0.05); 
        }
        .sidebar::-webkit-scrollbar { width: 5px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.2); border-radius: 4px; }
        .sidebar h5 { 
            color: white; 
            margin-bottom: 18px; 
            font-weight: 700; 
            letter-spacing: 0.5px;
            padding: 4px 6px;
        }
        .sidebar-heading {
            color: rgba(255, 255, 255, 0.45);
            font-size: 0.67rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.9px;
            padding: 14px 8px 4px 8px;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
            user-select: none;
        }
        .sidebar-heading:first-of-type { margin-top: 0; padding-top: 4px; }
        .sidebar-heading::after {
            content: '';
            flex: 1;
            height: 1px;
            background: rgba(255, 255, 255, 0.12);
        }
        .sidebar a { 
            color: rgba(255,255,255,0.85); 
            text-decoration: none; 
            display: flex; 
            align-items: center; 
            justify-content: flex-start; 
            gap: 10px; 
            padding: 8px 12px; 
            border-radius: 6px; 
            transition: all 0.2s ease; 
            margin-bottom: 2px;
            font-size: 0.86rem;
        }
        .sidebar a:hover { 
            background: rgba(255,255,255,0.14); 
            color: #ffffff; 
            transform: translateX(3px); 
        }
        .sidebar a.active { 
            background: rgba(255,255,255,0.22); 
            color: #ffffff; 
            font-weight: 700; 
            box-shadow: 0 2px 6px rgba(0,0,0,0.12);
        }
        .sidebar a i {
            width: 18px;
            text-align: center;
            font-size: 0.92rem;
            opacity: 0.9;
        }
        .sidebar a:hover i, .sidebar a.active i { opacity: 1; }
        .sidebar-link-label { display: inline-flex; align-items: center; gap: 8px; min-width: 0; }
        .menu-new-badge { margin-left: auto; min-width: 22px; height: 22px; padding: 0 7px; border-radius: 999px; background: #dc2626; color: #fff; font-size: 0.72rem; font-weight: 900; line-height: 22px; text-align: center; box-shadow: 0 0 0 2px rgba(255,255,255,0.22); }
        .navbar { border-bottom: 1px solid #e3ddcf; }
        .text-gradient { background: linear-gradient(135deg, #2d5a27 0%, #528b4b 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .card { border: 1px solid #e3ddcf; box-shadow: 0 4px 6px rgba(45,90,39,0.03), 0 1px 3px rgba(45,90,39,0.05); border-radius: 10px; transition: transform 0.2s ease; }
        .card-header { background: #faf8f3; border-bottom: 1px solid #e3ddcf; border-top-left-radius: 10px !important; border-top-right-radius: 10px !important; }
        .table { background: white; border-radius: 8px; overflow: hidden; }
        .badge { padding: 6px 12px; font-weight: 600; border-radius: 6px; }
        .admin-shell { min-height: 100vh; padding: 0; }
        .admin-layout-row { min-height: 100vh; margin: 0; }
        .admin-sidebar { position: sticky; top: 0; height: 100vh; overflow-y: auto; z-index: 1040; }
        .admin-main-column { min-width: 0; padding-left: 0; padding-right: 0; }
        .main-content { padding: clamp(16px, 2.2vw, 30px); }
        .mobile-menu-toggle, .sidebar-backdrop { display: none; }
        .admin-brand-logo { width: 48px; height: 60px; flex: 0 0 48px; padding: 4px; border-radius: 13px; object-fit: contain; vertical-align: middle; background: #fff7d9; box-shadow: 0 8px 18px rgba(0,0,0,.16); image-rendering: auto; }
        .admin-navbar-logo { width: 38px; height: 48px; flex: 0 0 38px; padding: 3px; border-radius: 11px; object-fit: contain; vertical-align: middle; background: #fff7d9; box-shadow: 0 5px 12px rgba(45,90,39,.16); image-rendering: auto; }
        .btn-primary { background-color: #2d5a27 !important; border-color: #2d5a27 !important; }
        .btn-primary:hover { background-color: #193a15 !important; border-color: #193a15 !important; }
        .btn-outline-primary { color: #2d5a27 !important; border-color: #2d5a27 !important; }
        .btn-outline-primary:hover { background-color: #2d5a27 !important; color: white !important; }
        .bg-primary { background-color: #2d5a27 !important; }
        .text-primary { color: #2d5a27 !important; }
        @media (min-width: 1200px) {
            .admin-layout-row { display: grid; grid-template-columns: clamp(250px, 16.6667vw, 320px) minmax(0, 1fr); }
            .admin-layout-row > .admin-sidebar,
            .admin-layout-row > .admin-main-column { width: auto; max-width: none; flex: none; }
            .admin-main-column > .navbar { margin-left: clamp(0px, .45vw, 8px); margin-right: clamp(0px, .45vw, 8px); }
        }
        @media (max-width: 1199.98px) {
            .admin-layout-row { display: block; }
            .admin-sidebar { position: fixed; inset: 0 auto 0 0; width: min(86vw, 280px); max-width: 280px; height: 100dvh; min-height: 100dvh; padding: 16px; transform: translateX(-105%); transition: transform .25s ease; }
            .admin-sidebar.is-open { transform: translateX(0); }
            .admin-main-column { width: 100%; max-width: 100%; }
            .mobile-menu-toggle { display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; flex: 0 0 38px; }
            .sidebar-backdrop { position: fixed; inset: 0; z-index: 1030; background: rgba(17, 24, 39, .45); }
            .sidebar-backdrop.is-open { display: block; }
            .navbar { margin-left: 12px; margin-right: 12px; }
        }
        @media (max-width: 575.98px) {
            .main-content { padding: 14px 12px 24px; }
            .navbar { padding: 8px 10px !important; }
            .navbar-brand { font-size: 1rem; }
            .navbar .container-fluid { gap: 8px; padding-left: 0; padding-right: 0; }
            .navbar .d-flex.align-items-center.ms-auto { gap: 8px !important; }
            .breadcrumb { max-width: 100%; overflow-x: auto; white-space: nowrap; }
            footer { gap: 10px; }
        }
        @media print {
            .admin-sidebar, .sidebar, .navbar, .breadcrumb, .alert, .btn, .no-print, .mobile-menu-toggle, .sidebar-backdrop, footer {
                display: none !important;
            }
            body {
                background: #ffffff !important;
                color: #0f172a !important;
            }
            .admin-shell, .admin-layout-row, .admin-main-column, .main-content {
                display: block !important;
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
        }
    </style>
    @stack('styles')
</head>
<body>
    <div class="container-fluid admin-shell">
        <div class="row admin-layout-row">
            <div class="col-md-2 sidebar admin-sidebar" id="adminSidebar">
                <h5 class="d-flex align-items-center gap-2 mb-3">
                    <img src="{{ asset('assets/prakruti-logo.png') }}" alt="Prakruti Organic logo" class="admin-brand-logo"> 
                    <span>Prakruti Admin</span>
                </h5>

                <!-- Main / Overview -->
                <div class="sidebar-heading">Overview</div>
                <a href="{{ route('admin.dashboard') }}" class="@if(request()->routeIs('admin.dashboard')) active @endif">
                    <i class="fas fa-chart-line"></i> Dashboard
                </a>

                <!-- E-Commerce & Store Operations -->
                <div class="sidebar-heading">E-Commerce</div>
                <a href="{{ route('admin.orders.index') }}" class="@if(request()->routeIs('admin.orders.*')) active @endif">
                    <span class="sidebar-link-label"><i class="fas fa-shopping-cart"></i> Orders</span>
                    @if($newOrdersMenuCount > 0)<span class="menu-new-badge" title="{{ $newOrdersMenuCount }} new order(s)">{{ $newOrdersMenuCount }}</span>@endif
                </a>
                <a href="{{ route('admin.products.index') }}" class="@if(request()->routeIs('admin.products.*')) active @endif">
                    <i class="fas fa-boxes"></i> Products
                </a>
                <a href="{{ route('admin.categories.index') }}" class="@if(request()->routeIs('admin.categories.*')) active @endif">
                    <i class="fas fa-sitemap"></i> Categories
                </a>
                <a href="{{ route('admin.customers.index') }}" class="@if(request()->routeIs('admin.customers.*')) active @endif">
                    <i class="fas fa-users"></i> Customers
                </a>
                <a href="{{ route('admin.inquiries.index') }}" class="@if(request()->routeIs('admin.inquiries.*')) active @endif">
                    <span class="sidebar-link-label"><i class="fas fa-comments"></i> Inquiries</span>
                    @if($newInquiriesMenuCount > 0)<span class="menu-new-badge" title="{{ $newInquiriesMenuCount }} new inquiry(s)">{{ $newInquiriesMenuCount }}</span>@endif
                </a>
                <a href="{{ route('admin.reviews.index') }}" class="@if(request()->routeIs('admin.reviews.*')) active @endif">
                    <span class="sidebar-link-label"><i class="fas fa-star"></i> Reviews</span>
                    @if($newReviewsMenuCount > 0)<span class="menu-new-badge" title="{{ $newReviewsMenuCount }} new review(s)">{{ $newReviewsMenuCount }}</span>@endif
                </a>
                <a href="{{ route('admin.consultations.index') }}" class="@if(request()->routeIs('admin.consultations.*')) active @endif">
                    <span class="sidebar-link-label"><i class="fas fa-stethoscope text-success"></i> Consultations</span>
                    @if($newConsultationsMenuCount > 0)<span class="menu-new-badge" title="{{ $newConsultationsMenuCount }} new consultation(s)">{{ $newConsultationsMenuCount }}</span>@endif
                </a>
                <a href="{{ route('admin.doctor-profiles.index') }}" class="@if(request()->routeIs('admin.doctor-profiles.*')) active @endif">
                    <i class="fas fa-user-md text-info"></i> Doctor Profiles
                </a>

                <!-- Inventory & Procurement -->
                <div class="sidebar-heading">Inventory &amp; Vendors</div>
                <a href="{{ route('admin.inward.index') }}" class="@if(request()->routeIs('admin.inward.*')) active @endif">
                    <i class="fas fa-boxes-packing text-success"></i> Inward Stock (GRN)
                </a>
                <a href="{{ route('admin.vendors.index') }}" class="@if(request()->routeIs('admin.vendors.*')) active @endif">
                    <i class="fas fa-truck-loading"></i> Vendors
                </a>
                <a href="{{ route('admin.inventory.batches') }}" class="@if(request()->routeIs('admin.inventory.batches')) active @endif">
                    <i class="fas fa-clock-rotate-left"></i> Inventory &amp; Expiry Date
                </a>
                <a href="{{ route('admin.purchase-returns.index') }}" class="@if(request()->routeIs('admin.purchase-returns.*')) active @endif">
                    <i class="fas fa-undo-alt text-warning"></i> Purchase Returns (RTV)
                </a>

                <!-- Finance & Accounting -->
                <div class="sidebar-heading">Accounting &amp; Taxes</div>
                <a href="{{ route('admin.accounting.index') }}" class="@if(request()->routeIs('admin.accounting.*')) active @endif">
                    <i class="fas fa-balance-scale text-info"></i> Accounting &amp; Ledger
                </a>
                <a href="{{ route('admin.reports.gstr1') }}" class="@if(request()->routeIs('admin.reports.*')) active @endif">
                    <i class="fas fa-file-invoice-dollar text-success"></i> GSTR Tax Returns
                </a>

                <!-- Content & Extra Media -->
                <div class="sidebar-heading">Content &amp; Gallery</div>
                <a href="{{ route('admin.banners.index') }}" class="@if(request()->routeIs('admin.banners.*')) active @endif">
                    <i class="fas fa-images"></i> Home Banners
                </a>
                <a href="{{ route('admin.farm-gallery.index') }}" class="@if(request()->routeIs('admin.farm-gallery.*')) active @endif">
                    <i class="fas fa-seedling"></i> Farm Gallery
                </a>
                <a href="{{ route('admin.farm-gallery-categories.index') }}" class="@if(request()->routeIs('admin.farm-gallery-categories.*')) active @endif">
                    <i class="fas fa-tags"></i> Farm Categories
                </a>
                <a href="{{ route('admin.food-awareness.index') }}" class="@if(request()->routeIs('admin.food-awareness.*')) active @endif">
                    <i class="fas fa-shield-virus text-warning"></i> Food Safety Watch
                </a>
                <a href="{{ route('admin.guidelines.index') }}" class="@if(request()->routeIs('admin.guidelines.*')) active @endif">
                    <i class="fas fa-file-pdf text-danger"></i> PDF Guidelines
                </a>
                <a href="{{ route('admin.instagram.index') }}" class="@if(request()->routeIs('admin.instagram.*')) active @endif">
                    <i class="fab fa-instagram text-danger"></i> Instagram Feed
                </a>

                <!-- System & Settings -->
                <div class="sidebar-heading">System</div>
                <a href="{{ route('admin.visitors.index') }}" class="@if(request()->routeIs('admin.visitors.*')) active @endif">
                    <i class="fas fa-user-clock"></i> Website Visitors
                </a>
                <a href="{{ route('admin.discounts.index') }}" class="@if(request()->routeIs('admin.discounts.*')) active @endif">
                    <i class="fas fa-tags"></i> Discounts &amp; Delivery
                </a>
                <a href="{{ route('admin.settings.index') }}" class="@if(request()->routeIs('admin.settings.*')) active @endif">
                    <i class="fas fa-cog"></i> Settings
                </a>
                <a href="{{ route('admin.help') }}" class="@if(request()->routeIs('admin.help')) active @endif">
                    <i class="fas fa-circle-question"></i> Help &amp; Guide
                </a>

                <hr style="border-color: rgba(255,255,255,0.2); margin: 16px 0 12px 0;">
                <a href="{{ route('admin.logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="text-danger-emphasis">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
                <form id="logout-form" action="{{ route('admin.logout') }}" method="POST" style="display: none;">
                    @csrf
                </form>
            </div>

            <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

            <div class="col-md-10 admin-main-column">
                <nav class="navbar navbar-expand-lg navbar-light mb-4 px-3 bg-white rounded shadow-sm">
                    <div class="container-fluid">
                        <button type="button" class="btn btn-outline-success mobile-menu-toggle" id="mobileMenuToggle" aria-controls="adminSidebar" aria-expanded="false" aria-label="Open admin navigation">
                            <i class="fas fa-bars"></i>
                        </button>
                        <span class="navbar-brand fw-bold text-gradient d-flex align-items-center gap-2"><img src="{{ asset('assets/prakruti-logo.png') }}" alt="Prakruti Organic logo" class="admin-navbar-logo"> Prakruti Admin</span>
                        
                        <div class="d-flex align-items-center ms-auto gap-3">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="quickAddDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="fas fa-plus"></i> Quick Add
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="quickAddDropdown">
                                    <li><a class="dropdown-item" href="{{ route('admin.inward.create') }}"><i class="fas fa-boxes-packing me-2 text-success"></i> Inward Stock (GRN)</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.purchase-returns.create') }}"><i class="fas fa-undo-alt me-2 text-danger"></i> Purchase Return (RTV)</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.vendors.create') }}"><i class="fas fa-truck-loading me-2 text-info"></i> Add Vendor</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.products.create') }}"><i class="fas fa-box me-2 text-primary"></i> Add Product</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.categories.index') }}"><i class="fas fa-sitemap me-2 text-success"></i> Manage Categories</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.settings.index') }}"><i class="fas fa-cog me-2 text-secondary"></i> System Settings</a></li>
                                </ul>
                            </div>

                            <a href="{{ route('admin.help') }}" class="btn btn-sm btn-outline-success" title="Open Admin Help">
                                <i class="fas fa-circle-question"></i><span class="d-none d-lg-inline ms-1">Help</span>
                            </a>

                            <div class="dropdown">
                                <button class="btn btn-link text-dark position-relative p-1" type="button" id="notificationDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="text-decoration: none;">
                                    <i class="far fa-bell fa-lg"></i>
                                    @if($totalNotifications > 0)
                                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem; padding: 4px 6px;">
                                            {{ $totalNotifications }}
                                        </span>
                                    @endif
                                </button>
                                <div class="dropdown-menu dropdown-menu-end shadow-lg p-0" aria-labelledby="notificationDropdown" style="width: 320px; border-radius: 8px; border: none;">
                                    <div class="p-3 border-bottom bg-light rounded-top d-flex justify-content-between align-items-center">
                                        <h6 class="mb-0 fw-bold">Store Notifications</h6>
                                        <span class="badge bg-primary rounded-pill">{{ $totalNotifications }} Alert(s)</span>
                                    </div>
                                    <div class="list-group list-group-flush" style="max-height: 280px; overflow-y: auto;">
                                        @if($warehouseLowStockCount > 0)
                                            <a href="{{ route('admin.inward.create') }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3" style="background: #fff5f5;">
                                                <div class="bg-danger bg-opacity-10 text-danger rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                                    <i class="fas fa-triangle-exclamation"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="small fw-bold text-danger">⚠️ Warehouse Low Stock (&le;15%)</div>
                                                    <div class="text-muted small">{{ $warehouseLowStockCount }} item(s) below 15% stock. Reorder reminder!</div>
                                                </div>
                                            </a>
                                        @endif
                                        @if($pendingOrdersCount > 0)
                                            <a href="{{ route('admin.orders.index', ['status' => 'pending']) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                                                <div class="bg-warning bg-opacity-10 text-warning rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                                    <i class="fas fa-shopping-basket"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="small fw-semibold text-dark">Pending Orders</div>
                                                    <div class="text-muted small">You have {{ $pendingOrdersCount }} pending order(s)</div>
                                                </div>
                                            </a>
                                        @endif
                                        @if($pendingInquiriesCount > 0)
                                            <a href="{{ route('admin.inquiries.index') }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                                                <div class="bg-info bg-opacity-10 text-info rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                                    <i class="fas fa-envelope"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="small fw-semibold text-dark">New Inquiries</div>
                                                    <div class="text-muted small">You have {{ $pendingInquiriesCount }} unread inquiry/message(s)</div>
                                                </div>
                                            </a>
                                        @endif
                                        @if($pendingConsultationsCount > 0)
                                            <a href="{{ route('admin.consultations.index') }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                                                <div class="bg-success bg-opacity-10 text-success rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                                    <i class="fas fa-stethoscope"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="small fw-semibold text-dark">Pending Consultations</div>
                                                    <div class="text-muted small">You have {{ $pendingConsultationsCount }} consultation(s) awaiting doctor assignment</div>
                                                </div>
                                            </a>
                                        @endif
                                        @if($totalNotifications == 0)
                                            <div class="text-center py-4 text-muted">
                                                <i class="far fa-check-circle fa-2x text-success mb-2"></i>
                                                <p class="mb-0 small">All caught up! No notifications</p>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="p-2 border-top bg-light text-center rounded-bottom">
                        <a href="{{ route('admin.notifications.index') }}" class="text-decoration-none small fw-semibold text-primary">View all notifications</a>
                                    </div>
                                </div>
                            </div>

                            <span class="text-muted d-none d-md-inline-block">|</span>

                            <div class="d-flex align-items-center gap-2">
                                <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold shadow-sm" style="width: 32px; height: 32px; background: linear-gradient(135deg, #2d5a27, #193a15) !important;">
                                    {{ strtoupper(substr(auth()->user()?->name ?? 'Admin', 0, 1)) }}
                                </div>
                                <span class="text-dark fw-semibold small d-none d-md-inline">{{ auth()->user()?->name ?? 'Admin' }}</span>
                            </div>
                        </div>
                    </div>
                </nav>

                <div class="main-content">
                    <!-- Dynamic Breadcrumbs -->
                    <nav aria-label="breadcrumb" class="mb-4">
                        <ol class="breadcrumb bg-white px-3 py-2 rounded shadow-sm d-inline-flex mb-0 align-items-center">
                            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}" class="text-decoration-none text-muted"><i class="fas fa-home"></i> Dashboard</a></li>
                            @php
                                $routeName = request()->route() ? request()->route()->getName() : '';
                                $segments = explode('.', str_replace('admin.', '', $routeName));
                            @endphp
                            @foreach($segments as $index => $segment)
                                @if($segment != 'dashboard' && $segment != '')
                                    <li class="breadcrumb-item text-capitalize {{ $index == count($segments) - 1 ? 'active text-primary fw-semibold' : 'text-muted' }}">
                                        @if($index < count($segments) - 1 && Route::has('admin.' . $segment . '.index'))
                                            <a href="{{ route('admin.' . $segment . '.index') }}" class="text-decoration-none text-muted">{{ $segment }}</a>
                                        @else
                                            {{ str_replace('-', ' ', $segment) }}
                                        @endif
                                    </li>
                                @endif
                            @endforeach
                        </ol>
                    </nav>

                    @if($warehouseLowStockCount > 0 && !request()->routeIs('admin.dashboard'))
                        <!-- Auto Flash Alert: Low Warehouse Stock (<=15%) Reminder for New Purchase -->
                        <div class="alert flash-low-stock-banner shadow-sm mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2 py-3 px-3 rounded-3" role="alert">
                            <div class="d-flex align-items-center gap-3">
                                <span class="flash-pulse-icon text-danger fs-3">
                                    <i class="fas fa-triangle-exclamation"></i>
                                </span>
                                <div>
                                    <div class="d-flex align-items-center gap-2">
                                        <strong class="text-danger fw-bold fs-6">AUTO FLASH ALERT: Warehouse Stock &le; 15%</strong>
                                        <span class="badge bg-danger rounded-pill">{{ $warehouseLowStockCount }} Item(s) Need Reorder</span>
                                    </div>
                                    <div class="small text-dark mt-1">
                                        Reminder: Warehouse stock is down to critical levels (&le;15% remaining). Initiate a new purchase entry / GRN to replenish inventory.
                                    </div>
                                    @if(!empty($warehouseLowStockList) && $warehouseLowStockList->count() > 0)
                                        <div class="small text-muted mt-1">
                                            <strong>Critical Items:</strong> {{ $warehouseLowStockList->take(4)->join(', ') }}{{ $warehouseLowStockList->count() > 4 ? ' and ' . ($warehouseLowStockList->count() - 4) . ' more...' : '' }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <a href="{{ route('admin.inward.create') }}" class="btn btn-sm btn-success fw-bold shadow-sm px-3">
                                    <i class="fas fa-boxes-packing me-1"></i> + New Purchase Entry (GRN)
                                </a>
                                <a href="{{ route('admin.inventory.batches') }}" class="btn btn-sm btn-outline-danger">
                                    <i class="fas fa-eye me-1"></i> Check Inventory
                                </a>
                            </div>
                        </div>
                    @endif

                    @include('admin.partials.alert')
                    @yield('content')

                    <!-- System Info Footer -->
                    <footer class="mt-5 pt-3 border-top text-muted d-flex flex-wrap justify-content-between align-items-center" style="font-size: 0.85rem;">
                        <div>
                            &copy; {{ date('Y') }} <strong>Prakruti Corporation Admin</strong>. All rights reserved.
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-20 d-flex align-items-center gap-1">
                                <span class="rounded-circle d-inline-block bg-success" style="width:6px;height:6px;"></span> Server Online
                            </span>
                            <span class="text-muted d-flex align-items-center gap-1">
                                <i class="far fa-clock"></i> <span id="serverClock">{{ date('h:i:s A | d-M-Y') }}</span>
                            </span>
                            <span class="badge bg-light text-dark">v1.2.0-Prakruti</span>
                        </div>
                    </footer>
                </div>
            </div>
        </div>
    </div>

    <!-- Theme Customizer Trigger Button -->
    <button class="btn btn-primary rounded-circle shadow-lg position-fixed d-flex align-items-center justify-content-center" id="themeCustomizerBtn" style="bottom: 20px; right: 20px; width: 50px; height: 50px; z-index: 1050; background: linear-gradient(135deg, #2d5a27 0%, #193a15 100%) !important; border: none;">
        <i class="fas fa-cog fa-spin fa-lg text-white"></i>
    </button>

    <!-- Theme Customizer Panel -->
    <div class="card shadow-lg position-fixed border-0 d-none" id="themeCustomizerPanel" style="bottom: 80px; right: 20px; width: 260px; z-index: 1050; border-radius: 12px;">
        <div class="card-header text-white d-flex justify-content-between align-items-center py-2" style="background: var(--sidebar-bg) !important; border-top-left-radius: 12px; border-top-right-radius: 12px;">
            <h6 class="mb-0 fw-bold"><i class="fas fa-palette me-2"></i>Sidebar Theme</h6>
            <button type="button" class="btn-close btn-close-white btn-sm" id="closeCustomizer"></button>
        </div>
        <div class="card-body p-3">
            <div class="d-grid gap-2">
                <button class="btn btn-outline-success text-start d-flex align-items-center gap-2 py-2" onclick="setSidebarTheme('prakruti')">
                    <span class="rounded-circle d-inline-block" style="width: 18px; height: 18px; background: linear-gradient(135deg, #2d5a27 0%, #193a15 100%);"></span>
                    Prakruti Forest
                </button>
                <button class="btn btn-outline-primary text-start d-flex align-items-center gap-2 py-2" onclick="setSidebarTheme('indigo')">
                    <span class="rounded-circle d-inline-block" style="width: 18px; height: 18px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);"></span>
                    Royal Indigo
                </button>
                <button class="btn btn-outline-secondary text-start d-flex align-items-center gap-2 py-2" onclick="setSidebarTheme('slate')">
                    <span class="rounded-circle d-inline-block" style="width: 18px; height: 18px; background: linear-gradient(135deg, #2d3748 0%, #1a202c 100%);"></span>
                    Midnight Slate
                </button>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Responsive admin navigation
        const mobileMenuToggle = document.getElementById('mobileMenuToggle');
        const adminSidebar = document.getElementById('adminSidebar');
        const sidebarBackdrop = document.getElementById('sidebarBackdrop');

        function setMobileSidebar(open) {
            if (!adminSidebar || !sidebarBackdrop || !mobileMenuToggle) return;
            adminSidebar.classList.toggle('is-open', open);
            sidebarBackdrop.classList.toggle('is-open', open);
            mobileMenuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            document.body.classList.toggle('overflow-hidden', open);
        }

        mobileMenuToggle?.addEventListener('click', () => {
            setMobileSidebar(!adminSidebar.classList.contains('is-open'));
        });
        sidebarBackdrop?.addEventListener('click', () => setMobileSidebar(false));
        adminSidebar?.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => setMobileSidebar(false));
        });

        // Theme Customizer Logic
        const themeBtn = document.getElementById('themeCustomizerBtn');
        const themePanel = document.getElementById('themeCustomizerPanel');
        const closeBtn = document.getElementById('closeCustomizer');

        if(themeBtn && themePanel) {
            themeBtn.addEventListener('click', () => {
                themePanel.classList.toggle('d-none');
            });
            closeBtn.addEventListener('click', () => {
                themePanel.classList.add('d-none');
            });
        }

        function setSidebarTheme(themeName) {
            const root = document.documentElement;
            let bgValue = 'linear-gradient(135deg, #2d5a27 0%, #193a15 100%)';
            let primaryBtnBg = 'linear-gradient(135deg, #2d5a27 0%, #193a15 100%)';
            
            if (themeName === 'indigo') {
                bgValue = 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)';
                primaryBtnBg = 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)';
            } else if (themeName === 'slate') {
                bgValue = 'linear-gradient(135deg, #2d3748 0%, #1a202c 100%)';
                primaryBtnBg = 'linear-gradient(135deg, #2d3748 0%, #1a202c 100%)';
            }
            
            root.style.setProperty('--sidebar-bg', bgValue);
            root.style.setProperty('--theme-btn-bg', primaryBtnBg);
            localStorage.setItem('admin-sidebar-theme', themeName);
        }

        // Apply saved theme and clock on load
        document.addEventListener('DOMContentLoaded', () => {
            const savedTheme = localStorage.getItem('admin-sidebar-theme') || 'prakruti';
            setSidebarTheme(savedTheme);
            
            // Live Server Clock
            const clockEl = document.getElementById('serverClock');
            if (clockEl) {
                setInterval(() => {
                    const now = new Date();
                    clockEl.innerText = now.toLocaleTimeString() + ' | ' + now.toLocaleDateString();
                }, 1000);
            }

            // Highlight server validation error fields on any admin page and scroll to the error banner
            @if (isset($errors) && $errors->any())
                (function () {
                    const fieldErrors = @json($errors->toArray());
                    const banner = document.getElementById('adminValidationErrorBanner');

                    const dotToBracketName = (dotKey) => {
                        const parts = String(dotKey).split('.');
                        return parts.reduce((acc, part, idx) => idx === 0 ? part : `${acc}[${part}]`, '');
                    };

                    const findFieldForKey = (dotKey) => {
                        const bracket = dotToBracketName(dotKey);
                        const base = String(dotKey).split('.')[0];
                        const candidates = [
                            `[name="${bracket}"]`,
                            `[name="${bracket}[]"]`,
                            `[name="${dotKey}"]`,
                            `[name="${base}[]"]`,
                        ];
                        for (const selector of candidates) {
                            const el = document.querySelector(selector);
                            if (el) return el;
                        }
                        return null;
                    };

                    Object.entries(fieldErrors).forEach(([key, messages]) => {
                        const field = findFieldForKey(key);
                        if (!field) return;

                        field.classList.add('is-invalid');

                        // Activate Bootstrap tab if the invalid field sits inside a hidden tab pane
                        const tabPane = field.closest('.tab-pane');
                        if (tabPane && tabPane.id) {
                            const tabTrigger = document.querySelector(`[data-bs-target="#${tabPane.id}"]`);
                            if (tabTrigger && window.bootstrap?.Tab) {
                                new window.bootstrap.Tab(tabTrigger).show();
                            }
                        }

                        // Inject inline feedback if none is visible next to this field
                        const container = field.closest('.input-group')?.parentElement || field.parentElement;
                        if (container && !container.querySelector('.invalid-feedback')) {
                            const fb = document.createElement('div');
                            fb.className = 'invalid-feedback d-block';
                            fb.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                            container.appendChild(fb);
                        }
                    });

                    if (banner) {
                        banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                })();
            @endif

            // Ensure HTML5 validation errors inside hidden tabs or scrolled areas are always visible
            document.addEventListener('invalid', function (event) {
                const field = event.target;
                if (!field) return;
                field.classList.add('is-invalid');

                const tabPane = field.closest('.tab-pane');
                if (tabPane && tabPane.id) {
                    const tabTrigger = document.querySelector(`[data-bs-target="#${tabPane.id}"]`);
                    if (tabTrigger && window.bootstrap?.Tab) {
                        new window.bootstrap.Tab(tabTrigger).show();
                    }
                }
            }, true);

            document.addEventListener('input', function (event) {
                const field = event.target;
                if (field && field.classList?.contains('is-invalid') && field.checkValidity()) {
                    field.classList.remove('is-invalid');
                }
            });
        });
    </script>
    @yield('scripts')
    @stack('scripts')
</body>
</html>
