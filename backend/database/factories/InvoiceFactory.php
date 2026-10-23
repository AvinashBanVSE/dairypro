<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Business;
use App\Models\Branch;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        $month = fake()->date('Y-m');
        $periodStart = \Illuminate\Support\Carbon::parse($month . '-01');
        $periodEnd = $periodStart->copy()->endOfMonth();

        return [
            'business_id' => Business::factory(),
            'branch_id' => Branch::factory(),
            'customer_id' => \App\Models\Customer::factory(),
            'invoice_number' => fake()->unique()->numerify('INV-####-####'),
            'invoice_month' => $month,
            'billing_period_start' => $periodStart->toDateString(),
            'billing_period_end' => $periodEnd->toDateString(),
            'total_amount' => fake()->randomFloat(2, 100, 10000),
            'paid_amount' => fake()->randomFloat(2, 0, 10000),
            'balance' => fake()->randomFloat(2, 0, 10000),
            'status' => fake()->randomElement(['draft', 'pending', 'paid', 'partially_paid', 'overdue', 'cancelled']),
            'issued_at' => fake()->dateTimeBetween($periodStart->toDateString(), $periodStart->copy()->addDays(20)->toDateString()),
            'due_date' => fake()->dateTimeBetween($periodStart->toDateString(), $periodEnd->toDateString()),
        ];
    }
}
