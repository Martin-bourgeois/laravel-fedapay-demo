<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = [
        'reference',
        'description',
        'amount',
        'currency',
        'customer_firstname',
        'customer_lastname',
        'customer_email',
        'customer_phone',
        'status',
        'fedapay_transaction_id',
        'payment_url',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => OrderStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->reference ??= 'CMD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            $order->status ??= OrderStatus::Pending;
            $order->currency ??= config('fedapay.currency');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * Applique un statut FedaPay à la commande.
     * Ignore les retours en arrière (ex. webhook "pending" reçu après "approved").
     */
    public function applyFedaPayStatus(string $fedapayStatus): bool
    {
        $next = OrderStatus::fromFedaPay($fedapayStatus);

        if ($this->status === $next || ($this->status->isFinal() && $next !== OrderStatus::Refunded)) {
            return false;
        }

        $this->status = $next;
        if ($next === OrderStatus::Paid) {
            $this->paid_at = now();
        }

        return $this->save();
    }
}
