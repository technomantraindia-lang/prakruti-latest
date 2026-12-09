<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\ConsultationRequestController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DiscountController;
use App\Http\Controllers\Admin\DoctorProfileController;
use App\Http\Controllers\Admin\FarmGalleryCategoryController;
use App\Http\Controllers\Admin\FarmGalleryController;
use App\Http\Controllers\Admin\FoodAwarenessController;
use App\Http\Controllers\Admin\HelpController;
use App\Http\Controllers\Admin\InquiryController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\ShippingController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\Admin\WebsiteVisitorController;
use App\Http\Controllers\Admin\GoodsReceivedNoteController;
use App\Http\Controllers\Admin\ProductBatchController;
use App\Http\Controllers\Admin\PurchaseReturnController;
use App\Http\Controllers\Admin\AccountingController;
use App\Http\Controllers\Admin\GstrReportController;
use App\Models\ShippingMethod;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::bind('shipping', fn ($value) => ShippingMethod::findOrFail($value));
Route::bind('customer', fn ($value) => User::findOrFail($value));
Route::bind('user', fn ($value) => User::findOrFail($value));

Route::get('/', fn () => redirect()->route('admin.login'))->name('index');
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.post');
Route::get('/forgot-password', [LoginController::class, 'showForgotPasswordForm'])->name('password.request');
Route::post('/forgot-password', [LoginController::class, 'sendResetLink'])->name('password.email');

Route::middleware('admin')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.view')->name('dashboard');
    Route::get('/dashboard/export-products', [DashboardController::class, 'exportTopProducts'])->middleware('permission:dashboard.view')->name('dashboard.exportProducts');
    Route::get('/search', [\App\Http\Controllers\Admin\GlobalSearchController::class, 'search'])->name('search');
    Route::get('/help', [HelpController::class, 'index'])->name('help');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Products & Variations
    Route::get('/products-bulk/create', [ProductController::class, 'bulkCreate'])->middleware('permission:products.bulk_manage')->name('products.bulkCreate');
    Route::post('/products-bulk/store', [ProductController::class, 'bulkStore'])->middleware('permission:products.bulk_manage')->name('products.bulkStore');
    Route::get('/products-import', [ProductController::class, 'importForm'])->middleware('permission:products.import')->name('products.import');
    Route::get('/products-import/template', [ProductController::class, 'downloadImportTemplate'])->middleware('permission:products.import')->name('products.importTemplate');
    Route::post('/products-import', [ProductController::class, 'importStore'])->middleware('permission:products.import')->name('products.importStore');
    Route::patch('/products/{product}/toggle-status', [ProductController::class, 'toggleStatus'])->middleware('permission:products.edit')->name('products.toggleStatus');
    Route::patch('/products/{product}/toggle-featured', [ProductController::class, 'toggleFeatured'])->middleware('permission:products.edit')->name('products.toggleFeatured');
    
    Route::get('/products/{product}/variations', [\App\Http\Controllers\Admin\ProductVariationController::class, 'index'])->middleware('permission:products.view')->name('products.variations.index');
    Route::post('/products/{product}/variations', [\App\Http\Controllers\Admin\ProductVariationController::class, 'store'])->middleware('permission:products.edit')->name('products.variations.store');
    Route::put('/products/{product}/variations/{variation}', [\App\Http\Controllers\Admin\ProductVariationController::class, 'update'])->middleware('permission:products.edit')->name('products.variations.update');
    Route::delete('/products/{product}/variations/{variation}', [\App\Http\Controllers\Admin\ProductVariationController::class, 'destroy'])->middleware('permission:products.edit')->name('products.variations.destroy');

    Route::post('/products/{product}/gallery/reorder', [ProductController::class, 'reorderGallery'])->middleware('permission:products.edit')->name('products.gallery.reorder');
    Route::post('/products/{product}/gallery/set-main', [ProductController::class, 'setMainImage'])->middleware('permission:products.edit')->name('products.gallery.setMain');
    Route::delete('/products/{product}/gallery/{image}', [ProductController::class, 'deleteGalleryImage'])->middleware('permission:products.edit')->name('products.gallery.deleteImage');

    Route::resource('products', ProductController::class)->middleware('permission:products.view');

    // Vendors & Procurement Management
    Route::resource('vendors', VendorController::class);
    Route::post('/vendors/{vendor}/products', [VendorController::class, 'storeProductMapping'])->name('vendors.products.store');
    Route::delete('/vendors/{vendor}/products/{vendorProduct}', [VendorController::class, 'destroyProductMapping'])->name('vendors.products.destroy');

    // Inward Stock (Goods Received Notes - GRN)
    Route::get('/inward-stock', [GoodsReceivedNoteController::class, 'index'])->name('inward.index');
    Route::get('/inward-stock/export', [GoodsReceivedNoteController::class, 'export'])->name('inward.export');
    Route::get('/inward-stock/import-template', [GoodsReceivedNoteController::class, 'downloadImportTemplate'])->name('inward.importTemplate');
    Route::post('/inward-stock/import', [GoodsReceivedNoteController::class, 'importStore'])->name('inward.importStore');
    Route::get('/inward-stock/create', [GoodsReceivedNoteController::class, 'create'])->name('inward.create');
    Route::post('/inward-stock', [GoodsReceivedNoteController::class, 'store'])->name('inward.store');
    Route::get('/inward-stock/{grn}', [GoodsReceivedNoteController::class, 'show'])->name('inward.show');
    Route::get('/inward-stock/{grn}/edit', [GoodsReceivedNoteController::class, 'edit'])->name('inward.edit');
    Route::put('/inward-stock/{grn}', [GoodsReceivedNoteController::class, 'update'])->name('inward.update');
    Route::get('/inward-stock/{grn}/print', [GoodsReceivedNoteController::class, 'print'])->name('inward.print');
    Route::patch('/inward-stock/{grn}/payment-status', [GoodsReceivedNoteController::class, 'updatePaymentStatus'])->name('inward.payment-status');
    Route::get('/inward-stock/vendors/{vendor}/products', [GoodsReceivedNoteController::class, 'getVendorProducts'])->name('inward.vendor-products');

    // Batch Inventory & Expiry Tracking
    Route::get('/inventory/batches', [ProductBatchController::class, 'index'])->name('inventory.batches');

    // Purchase Returns (Return to Vendor - RTV) & Debit Notes
    Route::resource('purchase-returns', PurchaseReturnController::class)->only(['index', 'create', 'store', 'show']);

    // Categories
    Route::resource('categories', CategoryController::class)->except(['show'])->middleware('permission:categories.view');

    // Home Banners
    Route::post('/banners/order', [BannerController::class, 'updateOrder'])->name('banners.updateOrder');
    Route::post('/banners/offer-popups', [BannerController::class, 'saveOfferPopups'])->name('banners.saveOfferPopups');
    Route::resource('banners', BannerController::class)->except(['show']);

    // Farm Gallery
    Route::resource('farm-gallery-categories', FarmGalleryCategoryController::class)
        ->except(['show'])
        ->parameters(['farm-gallery-categories' => 'farmGalleryCategory']);
    Route::resource('farm-gallery', FarmGalleryController::class)
        ->except(['show'])
        ->parameters(['farm-gallery' => 'farmGallery']);

    // Food Safety & Adulteration Watch
    Route::resource('food-awareness', FoodAwarenessController::class)
        ->except(['show'])
        ->parameters(['food-awareness' => 'foodAwareness']);

    // PDF Guidelines Library
    Route::resource('guidelines', \App\Http\Controllers\Admin\GuidelineController::class)
        ->except(['show']);

    // Orders
    Route::get('/orders', [OrderController::class, 'index'])->middleware('permission:orders.view')->name('orders.index');
    Route::get('/orders/export', [OrderController::class, 'export'])->middleware('permission:orders.view')->name('orders.export');
    Route::post('/orders/bulk-action', [OrderController::class, 'bulkAction'])->middleware('permission:orders.edit')->name('orders.bulkAction');
    Route::get('/orders/{order}/invoice', [OrderController::class, 'invoice'])->middleware('permission:orders.view')->name('orders.invoice');
    Route::get('/orders/{order}/download-invoice', [OrderController::class, 'downloadInvoice'])->middleware('permission:orders.view')->name('orders.downloadInvoice');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->middleware('permission:orders.view')->name('orders.show');
    Route::put('/orders/{order}', [OrderController::class, 'update'])->middleware('permission:orders.edit')->name('orders.update');
    Route::post('/orders/{order}/verify-payment', [OrderController::class, 'verifyPaymentManually'])->middleware('permission:orders.edit')->name('orders.verifyPayment');
    Route::post('/orders/{order}/shiprocket/create', [OrderController::class, 'pushToShiprocket'])->middleware('permission:orders.edit')->name('orders.shiprocket.create');
    Route::get('/orders/{order}/shiprocket/track', [OrderController::class, 'trackShiprocket'])->middleware('permission:orders.view')->name('orders.shiprocket.track');

    // Customers
    Route::get('/customers/export', [CustomerController::class, 'export'])->middleware('permission:customers.view')->name('customers.export');
    Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:customers.view')->name('customers.index');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('permission:customers.view')->name('customers.show');

    Route::resource('shipping', ShippingController::class)->except(['show'])->middleware('permission:shipping.view');

    // Payments
    Route::get('/payments', [PaymentController::class, 'index'])->middleware('permission:payments.view')->name('payments.index');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->middleware('permission:payments.view')->name('payments.show');


    // Inquiries
    Route::get('/inquiries', [InquiryController::class, 'index'])->middleware('permission:inquiries.view')->name('inquiries.index');
    Route::get('/inquiries/{inquiry}', [InquiryController::class, 'show'])->middleware('permission:inquiries.view')->name('inquiries.show');
    Route::put('/inquiries/{inquiry}', [InquiryController::class, 'update'])->middleware('permission:inquiries.manage')->name('inquiries.update');

    Route::get('/consultations', [ConsultationRequestController::class, 'index'])->name('consultations.index');
    Route::get('/consultations/{consultation}', [ConsultationRequestController::class, 'show'])->name('consultations.show');
    Route::put('/consultations/{consultation}', [ConsultationRequestController::class, 'update'])->name('consultations.update');
    Route::post('/consultations/{consultation}/toggle-approval', [ConsultationRequestController::class, 'toggleApproval'])->name('consultations.toggleApproval');
    Route::post('/consultations/{consultation}/schedule-customer', [ConsultationRequestController::class, 'scheduleAndNotifyCustomer'])->name('consultations.scheduleCustomer');
    Route::post('/consultations/{consultation}/send-email', [ConsultationRequestController::class, 'sendEmailToClient'])->name('consultations.sendEmail');
    Route::get('/consultations/{consultation}/patient-pdf', [ConsultationRequestController::class, 'downloadPatientPdf'])->name('consultations.downloadPdf');
    Route::post('/consultations/{consultation}/share-doctor', [ConsultationRequestController::class, 'shareWithDoctorWhatsApp'])->name('consultations.shareDoctor');
    Route::post('/consultations/{consultation}/send-to-doctor', [ConsultationRequestController::class, 'sendToDoctor'])->name('consultations.sendToDoctor');
    Route::post('/consultations/{consultation}/generate-zoom', [\App\Http\Controllers\Consultant\ConsultantAppointmentController::class, 'generateZoom'])->name('consultations.generateZoom');
    Route::post('/consultations/{consultation}/schedule-zoom', [\App\Http\Controllers\Consultant\ConsultantAppointmentController::class, 'schedule'])->name('consultations.scheduleZoom');
    Route::post('/consultations/{consultation}/notify-customer-zoom', [\App\Http\Controllers\Consultant\ConsultantAppointmentController::class, 'notifyCustomer'])->name('consultations.notifyCustomerZoom');
    Route::delete('/consultations/{consultation}', [ConsultationRequestController::class, 'destroy'])->name('consultations.destroy');
    Route::get('/doctor-profiles', [DoctorProfileController::class, 'index'])->name('doctor-profiles.index');
    Route::post('/doctor-profiles', [DoctorProfileController::class, 'store'])->name('doctor-profiles.store');
    Route::put('/doctor-profiles/{doctorProfile}', [DoctorProfileController::class, 'update'])->name('doctor-profiles.update');
    Route::delete('/doctor-profiles/{doctorProfile}', [DoctorProfileController::class, 'destroy'])->name('doctor-profiles.destroy');

    // Frontend Reviews / Testimonials
    Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::patch('/reviews/product/{review}', [ReviewController::class, 'updateProductReview'])->name('reviews.product.update');
    Route::patch('/reviews/testimonial/{testimonial}', [ReviewController::class, 'updateTestimonial'])->name('reviews.testimonial.update');
    Route::delete('/reviews/testimonial/{testimonial}', [ReviewController::class, 'destroyTestimonial'])->name('reviews.testimonial.destroy');

    // Real-Time Double-Entry Accounting
    Route::get('/accounting', [AccountingController::class, 'index'])->name('accounting.index');
    Route::get('/accounting/journal', [AccountingController::class, 'journal'])->name('accounting.journal');
    Route::post('/accounting/sync-sales', [AccountingController::class, 'syncSales'])->name('accounting.syncSales');

    // Statutory GSTR Tax Filing Reports
    Route::get('/reports/gstr1', [GstrReportController::class, 'gstr1'])->name('reports.gstr1');
    Route::get('/reports/gstr2', [GstrReportController::class, 'gstr2'])->name('reports.gstr2');
    Route::get('/reports/gstr3b', [GstrReportController::class, 'gstr3b'])->name('reports.gstr3b');

    // Settings
    Route::get('/discounts', [DiscountController::class, 'index'])->name('discounts.index');
    Route::put('/discounts', [DiscountController::class, 'update'])->name('discounts.update');
    Route::get('/settings', [SettingController::class, 'index'])->middleware('permission:settings.view')->name('settings.index');
    Route::put('/settings', [SettingController::class, 'update'])->middleware('permission:settings.manage')->name('settings.update');
    Route::put('/settings/mail', [SettingController::class, 'updateMail'])->middleware('permission:settings.manage')->name('settings.updateMail');
    Route::post('/settings/test-mail', [SettingController::class, 'testMail'])->middleware('permission:settings.manage')->name('settings.testMail');

    // Instagram Feed Management
    Route::get('/instagram-feed', [\App\Http\Controllers\Admin\InstagramFeedAdminController::class, 'index'])->name('instagram.index');
    Route::post('/instagram-feed', [\App\Http\Controllers\Admin\InstagramFeedAdminController::class, 'update'])->name('instagram.update');
    Route::post('/instagram-feed/fetch-oembed', [\App\Http\Controllers\Admin\InstagramFeedAdminController::class, 'fetchOembed'])->name('instagram.fetch');


    // Notifications
    Route::get('/visitors', [WebsiteVisitorController::class, 'index'])->name('visitors.index');
    Route::get('/notifications', [\App\Http\Controllers\Admin\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [\App\Http\Controllers\Admin\NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
    Route::post('/notifications/{id}/read', [\App\Http\Controllers\Admin\NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::delete('/notifications/{id}', [\App\Http\Controllers\Admin\NotificationController::class, 'destroy'])->name('notifications.destroy');

    // System Queue & Failed Jobs (Super Admin Restricted)
    Route::get('/system-health', [\App\Http\Controllers\Admin\SystemHealthController::class, 'index'])->name('system-health.index');
    Route::get('/system/failed-jobs', [\App\Http\Controllers\Admin\FailedJobController::class, 'index'])->name('system.failed-jobs.index');
    Route::post('/system/failed-jobs/retry-all', [\App\Http\Controllers\Admin\FailedJobController::class, 'retryAll'])->name('system.failed-jobs.retry-all');
    Route::post('/system/failed-jobs/{id}/retry', [\App\Http\Controllers\Admin\FailedJobController::class, 'retry'])->name('system.failed-jobs.retry');
    Route::delete('/system/failed-jobs/{id}', [\App\Http\Controllers\Admin\FailedJobController::class, 'destroy'])->name('system.failed-jobs.destroy');

    // System Backups (Super Admin Restricted)
    Route::get('/system/backups', [\App\Http\Controllers\Admin\BackupController::class, 'index'])->name('system.backups.index');
    Route::post('/system/backups', [\App\Http\Controllers\Admin\BackupController::class, 'create'])->name('system.backups.create');
    Route::get('/system/backups/{filename}/download', [\App\Http\Controllers\Admin\BackupController::class, 'download'])->name('system.backups.download');
    Route::delete('/system/backups/{filename}', [\App\Http\Controllers\Admin\BackupController::class, 'destroy'])->name('system.backups.destroy');
});
