<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsReceivedNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'grn_number',
        'purchase_order_id',
        'vendor_id',
        'vendor_invoice_no',
        'invoice_date',
        'received_date',
        'status',
        'payment_status',
        'inward_freight_charge',
        'inward_handling_charge',
        'marketing_charge',
        'storage_charge',
        'monogram_charge',
        'local_charge',
        'other_charge',
        'extra_landed_charges',
        'total_items_taxable',
        'total_tax_amount',
        'total_landed_cost',
        'notes',
        'received_by',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'received_date' => 'date',
        'inward_freight_charge' => 'decimal:2',
        'inward_handling_charge' => 'decimal:2',
        'marketing_charge' => 'decimal:2',
        'storage_charge' => 'decimal:2',
        'monogram_charge' => 'decimal:2',
        'local_charge' => 'decimal:2',
        'other_charge' => 'decimal:2',
        'extra_landed_charges' => 'array',
        'total_items_taxable' => 'decimal:2',
        'total_tax_amount' => 'decimal:2',
        'total_landed_cost' => 'decimal:2',
    ];

    public function getTotalLandedExpensesAttribute(): float
    {
        $base = (float) ($this->inward_freight_charge ?? 0)
            + (float) ($this->inward_handling_charge ?? 0)
            + (float) ($this->marketing_charge ?? 0)
            + (float) ($this->storage_charge ?? 0)
            + (float) ($this->monogram_charge ?? 0)
            + (float) ($this->local_charge ?? 0)
            + (float) ($this->other_charge ?? 0);

        $custom = collect($this->extra_landed_charges ?? [])
            ->sum(fn ($item) => (float) ($item['amount'] ?? 0));

        return round($base + $custom, 2);
    }

    public function getLandedChargeBreakdownAttribute(): array
    {
        $rows = [
            ['label' => 'Inward Freight / Transport', 'amount' => (float) ($this->inward_freight_charge ?? 0), 'always' => true],
            ['label' => 'Handling / Unloading Charge', 'amount' => (float) ($this->inward_handling_charge ?? 0), 'always' => true],
            ['label' => 'Marketing Charge', 'amount' => (float) ($this->marketing_charge ?? 0), 'always' => false],
            ['label' => 'Storage Area Charge', 'amount' => (float) ($this->storage_charge ?? 0), 'always' => false],
            ['label' => 'Monogram / Packaging Charge', 'amount' => (float) ($this->monogram_charge ?? 0), 'always' => false],
            ['label' => 'Local Charge', 'amount' => (float) ($this->local_charge ?? 0), 'always' => false],
            ['label' => 'Other Cost', 'amount' => (float) ($this->other_charge ?? 0), 'always' => false],
        ];

        $breakdown = [];
        foreach ($rows as $row) {
            if ($row['always'] || $row['amount'] > 0) {
                $breakdown[] = [
                    'label' => $row['label'],
                    'amount' => round($row['amount'], 2),
                ];
            }
        }

        foreach (($this->extra_landed_charges ?? []) as $extra) {
            $amount = (float) ($extra['amount'] ?? 0);
            $label = trim((string) ($extra['label'] ?? ''));
            if ($amount > 0) {
                $breakdown[] = [
                    'label' => $label !== '' ? $label : 'Additional Cost',
                    'amount' => round($amount, 2),
                ];
            }
        }

        return $breakdown;
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceivedItem::class, 'grn_id');
    }

    public function purchaseBill(): HasOne
    {
        return $this->hasOne(PurchaseBill::class, 'grn_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public static function generateGrnNumber(): string
    {
        $year = date('Y');
        $count = self::whereYear('created_at', $year)->count() + 1;
        return 'GRN-' . $year . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }

    public static function generateVendorInvoiceNumber(): string
    {
        $prefix = 'INV-' . date('ymd') . '-';
        $existing = self::where('vendor_invoice_no', 'like', "{$prefix}%")
            ->pluck('vendor_invoice_no')
            ->map(function ($inv) use ($prefix) {
                $suffix = substr((string) $inv, strlen($prefix));
                return is_numeric($suffix) ? (int) $suffix : 0;
            });

        $next = $existing->isNotEmpty() ? ($existing->max() + 1) : 1;
        return $prefix . str_pad((string) $next, 2, '0', STR_PAD_LEFT);
    }
}
