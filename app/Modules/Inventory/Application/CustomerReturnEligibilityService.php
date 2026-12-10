<?php

namespace App\Modules\Inventory\Application;

use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use LogicException;

class CustomerReturnEligibilityService
{
    public function __construct(
        private readonly CurrentShop $currentShop,
    ) {}

    /**
     * Return the locked-sale-independent limits used by both the form and posting service.
     *
     * @return array<string, mixed>
     */
    public function forSale(Sale $sale): array
    {
        $shopId = (int) $this->currentShop->require()->getKey();

        if ((int) $sale->shop_id !== $shopId || $sale->posted_at === null) {
            throw new LogicException('Customer Return eligibility requires a posted Sale in the current shop.');
        }

        $snapshots = SaleItem::query()
            ->where('sale_id', $sale->getKey())
            ->orderBy('revision_number')
            ->orderBy('id')
            ->get()
            ->groupBy('lineage_key');

        $items = [];
        $hasInventoryHistory = $snapshots->isNotEmpty();

        foreach ($snapshots as $lineage) {
            /** @var SaleItem $anchor */
            $anchor = $lineage->first();
            /** @var SaleItem $current */
            $current = $lineage->last();
            $batchAllocations = $this->outstandingBatchAllocations($sale, $anchor);

            $allocated = BigDecimal::zero();
            foreach ($batchAllocations as $allocation) {
                $allocated = $allocated->plus($allocation['quantity']);
            }

            $originalSaleOut = BigDecimal::of((string) DB::table('stock_movements')
                ->where('shop_id', $shopId)
                ->where('product_id', $anchor->product_id)
                ->where('source_line_id', $anchor->getKey())
                ->where('movement_type', StockMovement::TYPE_SALE_OUT)
                ->whereIn('source_type', ['sale_item', 'sale_revision_item'])
                ->sum('quantity'));

            if ($originalSaleOut->isZero()
                || $originalSaleOut->compareTo((string) $anchor->quantity) !== 0
                || $allocated->isGreaterThan((string) $current->quantity)) {
                $hasInventoryHistory = false;
            }

            $items[] = [
                'sale_item_id' => (int) $anchor->getKey(),
                'product_id' => (int) $current->product_id,
                'product_name' => $current->product_name,
                'unit_name' => $current->unit_name,
                'unit_price' => $current->unit_price,
                'sold_quantity' => $current->quantity,
                'returnable_quantity' => (string) $allocated->toScale(3),
                'batches' => $batchAllocations,
            ];
        }

        $previousReturns = BigDecimal::of((string) DB::table('customer_returns')
            ->where('shop_id', $shopId)
            ->where('sale_id', $sale->getKey())
            ->sum('return_amount'));

        $remainingReturnAmount = BigDecimal::of((string) $sale->amount)
            ->minus($previousReturns)
            ->toScale(2);

        $principalOutstanding = BigDecimal::of((string) DB::table('ledger_entries')
            ->where('shop_id', $shopId)
            ->where('customer_id', $sale->customer_id)
            ->where('sale_id', $sale->getKey())
            ->where('component', 'PRINCIPAL')
            ->sum(DB::raw('debit_amount - credit_amount')))
            ->toScale(2);

        $cashRefundAvailable = $this->cashRefundAvailable($sale);

        return [
            'sale_id' => (int) $sale->getKey(),
            'sale_number' => $sale->sale_number,
            'sale_date' => $sale->sale_date->toDateString(),
            'sale_payment_choice' => $sale->sale_payment_choice,
            'sale_amount' => (string) BigDecimal::of((string) $sale->amount)->toScale(2),
            'collected_amount' => (string) $this->collectedAmount($sale)->toScale(2),
            'principal_outstanding' => (string) $principalOutstanding,
            'previous_return_amount' => (string) $previousReturns->toScale(2),
            'remaining_return_amount' => (string) $remainingReturnAmount,
            'cash_refund_available' => (string) $cashRefundAvailable->toScale(2),
            'credit_adjustment_available' => (string) ($principalOutstanding->isPositive()
                ? $principalOutstanding
                : BigDecimal::zero())->toScale(2),
            // Inventory-only returns are valid even when no refundable sale amount remains.
            // The posting service separately enforces the monetary ceiling when an amount is entered.
            'return_enabled' => $hasInventoryHistory && collect($items)->contains(
                fn (array $item): bool => BigDecimal::of($item['returnable_quantity'])->isPositive(),
            ),
            'disabled_reason' => $hasInventoryHistory
                ? (collect($items)->contains(
                    fn (array $item): bool => BigDecimal::of($item['returnable_quantity'])->isPositive(),
                ) ? null : 'इस बिक्री के सभी उत्पाद पहले ही वापस दर्ज हो चुके हैं।')
                : 'इस पुरानी बिक्री के लिए उत्पाद और बैच का पूरा स्टॉक इतिहास उपलब्ध नहीं है।',
            'items' => $items,
        ];
    }

    /**
     * @return array<int, array{batch_id:int, quantity:string, expiry_date:?string}>
     */
    private function outstandingBatchAllocations(Sale $sale, SaleItem $anchor): array
    {
        $rows = DB::table('stock_movements')
            ->where('shop_id', $sale->shop_id)
            ->where('product_id', $anchor->product_id)
            ->where('source_line_id', $anchor->getKey())
            ->where(function ($query): void {
                $query->where(function ($saleOut): void {
                    $saleOut->where('movement_type', StockMovement::TYPE_SALE_OUT)
                        ->whereIn('source_type', ['sale_item', 'sale_revision_item']);
                })->orWhere(function ($returned): void {
                    $returned->where('movement_type', StockMovement::TYPE_CUSTOMER_RETURN_IN)
                        ->whereIn('source_type', ['sale_revision', 'customer_return']);
                });
            })
            ->select('batch_id')
            ->selectRaw("SUM(CASE WHEN direction = 'out' THEN quantity WHEN direction = 'in' THEN -quantity ELSE 0 END) AS outstanding_quantity")
            ->selectRaw("MAX(CASE WHEN direction = 'out' THEN id ELSE 0 END) AS last_out_id")
            ->groupBy('batch_id')
            ->havingRaw("SUM(CASE WHEN direction = 'out' THEN quantity WHEN direction = 'in' THEN -quantity ELSE 0 END) > 0")
            ->orderByDesc('last_out_id')
            ->get();

        return $rows->map(function ($row): array {
            $batch = ProductBatch::query()->whereKey($row->batch_id)->firstOrFail();

            return [
                'batch_id' => (int) $batch->getKey(),
                'quantity' => (string) BigDecimal::of((string) $row->outstanding_quantity)->toScale(3),
                'expiry_date' => $batch->expiry_date?->toDateString(),
            ];
        })->all();
    }

    private function collectedAmount(Sale $sale): BigDecimal
    {
        if ($sale->sale_payment_choice === Sale::PAYMENT_CHOICE_PAID) {
            return BigDecimal::of((string) Payment::query()
                ->where('source_sale_id', $sale->getKey())
                ->where('payment_type', Payment::TYPE_SALE_DAY_AUTO)
                ->whereNotNull('posted_at')
                ->sum('amount'));
        }

        return BigDecimal::of((string) DB::table('payment_allocation_items as pai')
            ->join('payments as p', 'p.id', '=', 'pai.payment_id')
            ->where('pai.shop_id', $sale->shop_id)
            ->where('pai.customer_id', $sale->customer_id)
            ->where('pai.sale_id', $sale->getKey())
            ->where('pai.component_type', 'PRINCIPAL')
            ->whereNull('pai.reverses_allocation_item_id')
            ->where('p.payment_type', Payment::TYPE_NORMAL)
            ->whereNotNull('p.posted_at')
            ->sum('pai.amount'));
    }

    private function cashRefundAvailable(Sale $sale): BigDecimal
    {
        if ($sale->sale_payment_choice === Sale::PAYMENT_CHOICE_PAID) {
            $autoPayment = Payment::query()
                ->where('source_sale_id', $sale->getKey())
                ->where('payment_type', Payment::TYPE_SALE_DAY_AUTO)
                ->whereNotNull('posted_at')
                ->first();

            if ($autoPayment === null) {
                return BigDecimal::zero();
            }

            $alreadyRefunded = DB::table('customer_return_refund_allocations')
                ->where('shop_id', $sale->shop_id)
                ->where('payment_id', $autoPayment->getKey())
                ->sum('amount');

            return BigDecimal::of((string) $autoPayment->amount)
                ->minus((string) ($alreadyRefunded ?: '0.00'))
                ->toScale(2);
        }

        $sources = DB::table('payment_allocation_items as pai')
            ->join('payments as p', 'p.id', '=', 'pai.payment_id')
            ->where('pai.shop_id', $sale->shop_id)
            ->where('pai.customer_id', $sale->customer_id)
            ->where('pai.sale_id', $sale->getKey())
            ->where('pai.component_type', 'PRINCIPAL')
            ->whereNull('pai.reverses_allocation_item_id')
            ->where('p.payment_type', Payment::TYPE_NORMAL)
            ->whereNotNull('p.posted_at')
            ->select('pai.id', 'pai.amount')
            ->get();

        $available = BigDecimal::zero();

        foreach ($sources as $source) {
            $reversed = DB::table('payment_allocation_items')
                ->where('reverses_allocation_item_id', $source->id)
                ->sum('amount');
            $refunded = DB::table('customer_return_refund_allocations')
                ->where('payment_allocation_item_id', $source->id)
                ->sum('amount');

            $remaining = BigDecimal::of((string) $source->amount)
                ->minus((string) ($reversed ?: '0.00'))
                ->minus((string) ($refunded ?: '0.00'));

            if ($remaining->isPositive()) {
                $available = $available->plus($remaining);
            }
        }

        return $available->toScale(2);
    }
}
