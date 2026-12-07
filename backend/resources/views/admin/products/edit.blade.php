@extends('admin.layouts.app')
@section('title', 'Edit Product: ' . $product->name)
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}" class="text-decoration-none text-muted">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.products.index') }}" class="text-decoration-none text-muted">Products</a></li>
                <li class="breadcrumb-item active text-success fw-semibold">Edit Product</li>
            </ol>
        </nav>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h2 class="h3 fw-bold text-dark mb-0">
                <i class="fas fa-edit text-success me-1"></i> {{ $product->name }}
            </h2>
            <span class="badge {{ $product->status === 'active' ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary border' }}">
                {{ ucfirst($product->status) }}
            </span>
            @if($product->sku)
                <span class="badge bg-light text-dark border font-monospace">{{ $product->sku }}</span>
            @endif
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('admin.products.index', request()->query() ?: session('admin_products_filters', [])) }}" class="btn btn-outline-secondary px-3">
            <i class="fas fa-arrow-left me-1"></i> Back to Products
        </a>
        <button type="submit" form="productForm" class="btn btn-primary px-4 shadow-sm fw-semibold">
            <i class="fas fa-save me-1"></i> Update Product
        </button>
    </div>
</div>

<form id="productForm" action="{{ route('admin.products.update', array_merge(['product' => $product->id], request()->query())) }}" method="POST" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @foreach(request()->query() as $qKey => $qVal)
        @if(in_array($qKey, ['search', 'category_id', 'status', 'low_stock', 'page']))
            <input type="hidden" name="{{ $qKey }}" value="{{ $qVal }}">
        @endif
    @endforeach

    @include('admin.products._form')

    <div class="card border-0 shadow-sm mt-4 mb-5 bg-white">
        <div class="card-body p-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <span class="text-muted small">
                <i class="fas fa-info-circle text-primary me-1"></i>
                Review package sizes, prices, and stock quantities before saving changes.
            </span>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('admin.products.index', request()->query() ?: session('admin_products_filters', [])) }}" class="btn btn-outline-secondary px-3">Cancel</a>
                <button type="submit" class="btn btn-primary px-4 shadow-sm fw-semibold">
                    <i class="fas fa-save me-1"></i> Update Product
                </button>
            </div>
        </div>
    </div>
</form>
@endsection
