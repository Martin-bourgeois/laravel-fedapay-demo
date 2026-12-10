<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'description' => 'Panier de produits vivriers',
            'amount' => $this->faker->numberBetween(1, 50) * 500,
            'customer_firstname' => $this->faker->firstName(),
            'customer_lastname' => $this->faker->lastName(),
            'customer_email' => $this->faker->safeEmail(),
            'customer_phone' => '0197000000',
            'status' => OrderStatus::Pending,
        ];
    }
}
