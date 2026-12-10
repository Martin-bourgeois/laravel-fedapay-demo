<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Order::updateOrCreate(
            ['reference' => 'CMD-DEMO-PAID'],
            [
                'description' => 'Sac de maïs 50 kg',
                'amount' => 15000,
                'currency' => 'XOF',
                'customer_firstname' => 'Aïcha',
                'customer_lastname' => 'Dossou',
                'customer_email' => 'aicha.demo@example.com',
                'customer_phone' => '+2290197000000',
                'status' => OrderStatus::Paid,
                'fedapay_transaction_id' => 'demo-transaction-paid',
                'payment_url' => null,
                'paid_at' => now(),
            ],
        );

        Order::updateOrCreate(
            ['reference' => 'CMD-DEMO-PENDING'],
            [
                'description' => 'Panier de produits vivriers',
                'amount' => 8500,
                'currency' => 'XOF',
                'customer_firstname' => 'Koffi',
                'customer_lastname' => 'Mensah',
                'customer_email' => 'koffi.demo@example.com',
                'customer_phone' => '+2290197000001',
                'status' => OrderStatus::Pending,
                'fedapay_transaction_id' => 'demo-transaction-pending',
                'payment_url' => 'https://sandbox.fedapay.com/demo',
                'paid_at' => null,
            ],
        );
    }
}
