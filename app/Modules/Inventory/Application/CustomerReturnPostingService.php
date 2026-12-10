<?php

namespace App\Modules\Inventory\Application;

use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnItem;
use App\Models\CustomerReturnItemDisposition;
use App\Models\CustomerReturnRefundAllocation;
use App\Models\CustomerReturnSettlement;
use App\Models\FinancialTransaction;
use App\Models\IdempotencyKey;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentAllocationItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Modules\Financial\Application\BalanceProjectionService;
use App\Modules\Financial\Application\CustomerAccountLockService;
use App\Modules\Financial\Application\FinancialAuditService;
use App\Modules\Financial\Application\FinancialTransactionService;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CustomerReturnPostingService
{
    public function __construct(
        private readonly FinancialTransactionService $transactions,
        private readonly CustomerAccountLockService $accountLock,
        private readonly BalanceProjectionService $projections,
        private readonly FinancialAuditService $audit,
        private readonly CustomerReturnEligibilityService $eligibility,
        private readonly StockMovementPostingService $movements,
        private readonly CurrentShop $currentShop,
    ) {}

    /**
     * @param array{
     *   return_date:string,
     *   return_amount:string|int,
     *   cash_refund_amount:string|int,
     *   credit_adjustment_amount:string|int,
     *   reason?:?string,
     *   items:list<array{sale_item_id:int|string,quantity:string|int|float,dispositions:list<array{batch_id:int|string,disposition:string,quantity:string|int|float}>}>
     * } $payload
     */
    public function post(User $actor, Sale $sale, array $payload, string $idempotencyKey): CustomerReturn
    {
        if (! $actor->is_active || ! in_array($actor->role, [User::ROLE_OWNER, User::ROLE_MANAGER], true)) {
            throw new AuthorizationException('केवल सक्रिय Owner और Manager ग्राहक वापसी दर्ज कर सकते हैं।');
        }

        if ((int) $sale->shop_id !== (int) $this->currentShop->require()->getKey() || $sale->posted_at === null) {
            throw new AuthorizationException('बिक्री वर्तमान दुकान की पोस्ट की हुई बिक्री होनी चाहिए।');
        }

        $returnDate = CarbonImmutable::parse($payload['return_date'] ?? '');
        $returnDateString = $returnDate->toDateString();
        $today = CarbonImmutable::now($this->currentShop->require()->timezone ?: config('app.timezone', 'UTC'))->toDateString();
        if ($returnDateString < $sale->sale_date->toDateString() || $returnDateString > $today) {
            throw ValidationException::withMessages(['return_date' => 'वापसी की तारीख बिक्री की तारीख से पहले या आज के बाद नहीं हो सकती।']);
        }

        $amount = $this->money($payload['return_amount'] ?? null, 'return_amount');
        $cash = $this->money($payload['cash_refund_amount'] ?? null, 'cash_refund_amount');
        $credit = $this->money($payload['credit_adjustment_amount'] ?? null, 'credit_adjustment_amount');
        if ($amount->compareTo($cash->plus($credit)) !== 0) {
            throw ValidationException::withMessages(['return_amount' => 'वापसी राशि = नकद रिफंड + उधारी समायोजन होना चाहिए।']);
        }

        $reason = trim((string) ($payload['reason'] ?? ''));
        if (mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Customer Return reason cannot exceed 500 characters.');
        }

        $items = $this->normalizeItems($payload['items'] ?? []);
        $normalizedPayload = [
            'sale_id' => (int) $sale->getKey(),
            'return_date' => $returnDateString,
            'return_amount' => (string) $amount,
            'cash_refund_amount' => (string) $cash,
            'credit_adjustment_amount' => (string) $credit,
            'reason' => $reason === '' ? null : $reason,
            'items' => $items,
        ];

        $transaction = $this->transactions->executeForCustomer(
            $actor,
            $sale->customer,
            FinancialTransaction::TYPE_CUSTOMER_RETURN,
            $idempotencyKey,
            $normalizedPayload,
            function (CustomerAccount $account, IdempotencyKey $key) use (
                $actor, $sale, $returnDate, $returnDateString, $amount, $cash, $credit, $reason, $items
            ): FinancialTransaction {
                $lockedSale = Sale::query()->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
                $customer = Customer::query()->whereKey($lockedSale->customer_id)->firstOrFail();
                if ((int) $customer->shop_id !== (int) $lockedSale->shop_id || $lockedSale->posted_at === null) {
                    throw new AuthorizationException('The Sale and Customer ownership is invalid.');
                }

                if ($account->last_interest_cutoff_date !== null
                    && $account->last_interest_cutoff_date->toDateString() > $returnDateString) {
                    throw new ConflictHttpException('वापसी की तारीख पहले से पूरी हुई ब्याज गणना की तारीख से पहले नहीं हो सकती।');
                }
                if (DB::table('interest_calculation_runs')
                    ->where('shop_id', $sale->shop_id)->where('customer_id', $customer->getKey())
                    ->where('cutoff_date_exclusive', '>', $returnDateString)->exists()) {
                    throw new ConflictHttpException('इस तारीख के बाद ब्याज गणना हो चुकी है; पुरानी तारीख की वापसी अभी अनुमत नहीं है।');
                }
                if (DB::table('interest_settlement_runs')
                    ->where('shop_id', $sale->shop_id)->where('customer_id', $customer->getKey())
                    ->where('cutoff_date_exclusive', '>=', $returnDateString)->where('status', 'COMPLETED')->exists()) {
                    throw new ConflictHttpException('पूरे हो चुके ब्याज निपटान के बाद/उसी तारीख की वापसी अनुमत नहीं है।');
                }

                $eligibility = $this->eligibility->forSale($lockedSale);
                if (! $eligibility['return_enabled']) {
                    throw new ConflictHttpException($eligibility['disabled_reason'] ?? 'इस बिक्री में वापसी योग्य उत्पाद नहीं हैं।');
                }
                if ($amount->isGreaterThan($eligibility['remaining_return_amount'])) {
                    throw ValidationException::withMessages(['return_amount' => 'वापसी राशि पहले की वापसी घटाने के बाद बची बिक्री राशि से अधिक नहीं हो सकती।']);
                }
                if ($credit->isGreaterThan($eligibility['credit_adjustment_available'])) {
                    throw ValidationException::withMessages(['credit_adjustment_amount' => 'उधारी समायोजन इस बिक्री के शेष मूलधन से अधिक नहीं हो सकता।']);
                }
                if ($cash->isGreaterThan($eligibility['cash_refund_available'])) {
                    throw ValidationException::withMessages(['cash_refund_amount' => 'नकद रिफंड इस बिक्री पर वास्तव में जमा हुई शेष मूलधन राशि से अधिक नहीं हो सकता।']);
                }
                if ($items === []) {
                    throw ValidationException::withMessages(['items' => 'कम से कम एक उत्पाद की वापसी मात्रा दर्ज करें।']);
                }

                $transaction = $this->transactions->createHeader(
                    $actor, $customer, $key, FinancialTransaction::TYPE_CUSTOMER_RETURN,
                    $returnDate, 'sale', (int) $lockedSale->getKey(),
                );
                $now = now();
                $return = CustomerReturn::query()->create([
                    'customer_id' => $customer->getKey(),
                    'sale_id' => $lockedSale->getKey(),
                    'return_number' => 'RET-'.Str::ulid(),
                    'return_date' => $returnDateString,
                    'return_amount' => (string) $amount,
                    'cash_refund_amount' => (string) $cash,
                    'credit_adjustment_amount' => (string) $credit,
                    'status' => 'POSTED',
                    'reason' => $reason === '' ? null : $reason,
                    'financial_transaction_id' => $transaction->getKey(),
                    'idempotency_key_id' => $key->getKey(),
                    'created_by' => $actor->getKey(),
                    'posted_by' => $actor->getKey(),
                    'posted_at' => $now,
                    'created_at' => $now,
                ]);

                $this->postInventory($lockedSale, $return, $items, $actor, $returnDate);
                $this->postRefundAllocations($lockedSale, $return, $cash);
                if ($cash->isPositive()) {
                    CustomerReturnSettlement::query()->create([
                        'customer_id' => $customer->getKey(), 'customer_return_id' => $return->getKey(),
                        'settlement_type' => 'CASH_REFUND', 'amount' => (string) $cash, 'created_at' => $now,
                    ]);
                }
                if ($credit->isPositive()) {
                    CustomerReturnSettlement::query()->create([
                        'customer_id' => $customer->getKey(), 'customer_return_id' => $return->getKey(),
                        'settlement_type' => 'CREDIT_ADJUSTMENT', 'amount' => (string) $credit, 'created_at' => $now,
                    ]);
                    LedgerEntry::query()->create([
                        'customer_id' => $customer->getKey(),
                        'financial_transaction_id' => $transaction->getKey(),
                        'sale_id' => $lockedSale->getKey(),
                        'payment_id' => null,
                        'component' => 'PRINCIPAL',
                        'entry_kind' => 'CUSTOMER_RETURN',
                        'debit_amount' => '0.00',
                        'credit_amount' => (string) $credit,
                        'effective_date' => $returnDateString,
                        'sequence_number' => 1,
                    ]);
                }

                $this->projections->rebuildLocked($account, $customer, $returnDateString, (int) $transaction->getKey());
                $this->audit->recordTransaction($actor, $customer, $transaction, 'financial.customer_return_posted', [
                    'customer_return_id' => $return->getKey(),
                    'sale_id' => $lockedSale->getKey(),
                    'return_number' => $return->return_number,
                    'return_date' => $returnDateString,
                    'return_amount' => (string) $amount,
                    'cash_refund_amount' => (string) $cash,
                    'credit_adjustment_amount' => (string) $credit,
                    'item_count' => count($items),
                ], null, $reason === '' ? null : $reason);

                return $transaction;
            },
        );

        return CustomerReturn::query()->where('financial_transaction_id', $transaction->getKey())->firstOrFail();
    }

    private function postInventory(Sale $sale, CustomerReturn $return, array $items, User $actor, DateTimeInterface $returnDate): void
    {
        $eligibilityItems = collect($this->eligibility->forSale($sale)['items'])->keyBy('sale_item_id');
        $anchors = SaleItem::query()->where('sale_id', $sale->getKey())
            ->whereIn('id', array_keys($items))->orderBy('product_id')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($anchors->count() !== count($items)) {
            throw ValidationException::withMessages(['items' => 'कुछ बिक्री उत्पाद इस बिक्री से संबंधित नहीं हैं।']);
        }

        foreach ($items as $saleItemId => $line) {
            $anchor = $anchors->get($saleItemId);
            $eligible = $eligibilityItems->get($saleItemId);
            if ($eligible === null || (int) $anchor->product_id !== (int) $eligible['product_id']) {
                throw ValidationException::withMessages(['items' => 'वापसी उत्पाद की मूल बिक्री से पुष्टि नहीं हो सकी।']);
            }
            $lineQty = BigDecimal::of($line['quantity']);
            if ($lineQty->isGreaterThan($eligible['returnable_quantity'])) {
                throw ValidationException::withMessages(['items' => 'वापसी मात्रा पहले की वापसी के बाद बची मात्रा से अधिक है।']);
            }

            $dispositionTotal = BigDecimal::zero();
            $batchDispositionTotals = [];
            foreach ($line['dispositions'] as $d) {
                $dispositionTotal = $dispositionTotal->plus($d['quantity']);
                $batchId = (int) $d['batch_id'];
                $batchDispositionTotals[$batchId] = ($batchDispositionTotals[$batchId] ?? BigDecimal::zero())
                    ->plus($d['quantity']);
            }
            foreach ($batchDispositionTotals as $batchId => $batchQuantity) {
                $batchAllocation = collect($eligible['batches'])->firstWhere('batch_id', (int) $batchId);
                if ($batchAllocation === null || $batchQuantity->isGreaterThan($batchAllocation['quantity'])) {
                    throw ValidationException::withMessages(['items' => 'एक ही बैच से दर्ज कुल वापसी मात्रा उस बैच की उपलब्ध मात्रा से अधिक है।']);
                }
            }
            if ($dispositionTotal->compareTo($lineQty) !== 0) {
                throw ValidationException::withMessages(['items' => 'हर उत्पाद की पूरी वापसी मात्रा का disposition दर्ज करना अनिवार्य है।']);
            }

            $returnItem = CustomerReturnItem::query()->create([
                'customer_id' => $sale->customer_id, 'sale_id' => $sale->getKey(),
                'customer_return_id' => $return->getKey(), 'sale_item_id' => $saleItemId,
                'quantity' => (string) $lineQty, 'product_name' => $anchor->product_name,
                'unit_name' => $anchor->unit_name, 'unit_price' => $anchor->unit_price,
                'created_at' => now(),
            ]);

            $product = Product::query()->whereKey($anchor->product_id)->lockForUpdate()->firstOrFail();
            $batches = [];
            $batchDisposals = [];
            foreach ($line['dispositions'] as $d) {
                $batchId = (int) $d['batch_id'];
                if (! isset($batches[$batchId])) {
                    $batches[$batchId] = ProductBatch::query()->whereKey($batchId)
                        ->where('product_id', $product->getKey())->lockForUpdate()->firstOrFail();
                }
                $batch = $batches[$batchId];
                $batchAllocation = collect($eligible['batches'])->firstWhere('batch_id', $batchId);
                $disposition = $d['disposition'];
                $expiry = $batch->expiry_date?->toDateString();
                if ($batchAllocation === null) {
                    throw ValidationException::withMessages(['items' => 'चुना गया बैच इस बिक्री की वापसी योग्य मात्रा में शामिल नहीं है।']);
                }
                if ($disposition === 'SALEABLE' && $expiry !== null && $expiry < $returnDate->format('Y-m-d')) {
                    throw ValidationException::withMessages(['items' => 'वापसी की तारीख तक समाप्त हो चुके बैच को बिक्री योग्य स्टॉक में वापस नहीं रखा जा सकता।']);
                }
                if ($disposition === 'EXPIRED' && ($expiry === null || $expiry >= $returnDate->format('Y-m-d'))) {
                    throw ValidationException::withMessages(['items' => 'Expired disposition केवल वापसी की तारीख तक समाप्त हो चुके बैच के लिए मान्य है।']);
                }

                CustomerReturnItemDisposition::query()->create([
                    'customer_return_item_id' => $returnItem->getKey(),
                    'product_id' => $product->getKey(), 'batch_id' => $batch->getKey(),
                    'disposition' => $disposition, 'quantity' => $d['quantity'], 'created_at' => now(),
                ]);
                if ($disposition !== 'SALEABLE') {
                    $movementType = $disposition === 'DAMAGED'
                        ? StockMovement::TYPE_DAMAGE_OUT
                        : StockMovement::TYPE_EXPIRY_OUT;
                    $batchDisposals[$batchId][$movementType] = ($batchDisposals[$batchId][$movementType] ?? BigDecimal::zero())
                        ->plus($d['quantity']);
                }
            }

            $sourceLineId = (int) $anchor->getKey();
            $effectiveAt = CarbonImmutable::parse($returnDate->format('Y-m-d').' 12:00:00');
            foreach ($batchDispositionTotals as $batchId => $batchQuantity) {
                $batch = $batches[$batchId];
                $this->movements->post(
                    (int) $product->getKey(), (int) $batch->getKey(), StockMovement::TYPE_CUSTOMER_RETURN_IN,
                    (string) $batchQuantity, $effectiveAt, 'customer_return', (int) $return->getKey(), $sourceLineId,
                    (int) $actor->getKey(),
                    hash('sha256', 'customer-return|'.$return->getKey().'|'.$returnItem->getKey().'|'.$batch->getKey()),
                    ['customer_return_item_id' => $returnItem->getKey(), 'disposition' => 'RETURNED'],
                );

                foreach ($batchDisposals[$batchId] ?? [] as $movementType => $disposalQuantity) {
                    $disposition = $movementType === StockMovement::TYPE_DAMAGE_OUT ? 'DAMAGED' : 'EXPIRED';
                    $this->movements->post(
                        (int) $product->getKey(), (int) $batch->getKey(), $movementType,
                        (string) $disposalQuantity, $effectiveAt, 'customer_return', (int) $return->getKey(), $sourceLineId,
                        (int) $actor->getKey(),
                        hash('sha256', 'customer-return-disposal|'.$return->getKey().'|'.$returnItem->getKey().'|'.$batch->getKey().'|'.$disposition),
                        ['customer_return_item_id' => $returnItem->getKey(), 'disposition' => $disposition],
                    );
                }
            }
        }
    }

    private function postRefundAllocations(Sale $sale, CustomerReturn $return, BigDecimal $cash): void
    {
        if ($cash->isZero()) {
            return;
        }
        $remaining = $cash;
        $now = now();
        if ($sale->sale_payment_choice === Sale::PAYMENT_CHOICE_PAID) {
            $payment = Payment::query()->where('source_sale_id', $sale->getKey())
                ->where('payment_type', Payment::TYPE_SALE_DAY_AUTO)->whereNotNull('posted_at')->lockForUpdate()->firstOrFail();
            $already = BigDecimal::of((string) DB::table('customer_return_refund_allocations')
                ->where('shop_id', $sale->shop_id)->where('payment_id', $payment->getKey())->sum('amount'));
            $available = BigDecimal::of((string) $payment->amount)->minus($already);
            if ($remaining->isGreaterThan($available)) {
                throw new ConflictHttpException('SALE_DAY_AUTO की शेष राशि नकद रिफंड के लिए पर्याप्त नहीं है।');
            }
            CustomerReturnRefundAllocation::query()->create([
                'customer_id' => $sale->customer_id, 'sale_id' => $sale->getKey(),
                'customer_return_id' => $return->getKey(), 'payment_id' => $payment->getKey(),
                'payment_allocation_item_id' => null, 'amount' => (string) $remaining, 'created_at' => $now,
            ]);

            return;
        }

        $sources = PaymentAllocationItem::query()
            ->where('sale_id', $sale->getKey())
            ->where('customer_id', $sale->customer_id)
            ->where('component_type', PaymentAllocationItem::COMPONENT_PRINCIPAL)
            ->whereNull('reverses_allocation_item_id')
            ->whereHas('payment', fn ($q) => $q->where('payment_type', Payment::TYPE_NORMAL)->whereNotNull('posted_at'))
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($sources as $source) {
            if ($remaining->isZero()) {
                break;
            }
            $reversed = BigDecimal::of((string) PaymentAllocationItem::query()->where('reverses_allocation_item_id', $source->getKey())->sum('amount'));
            $refunded = BigDecimal::of((string) CustomerReturnRefundAllocation::query()->where('payment_allocation_item_id', $source->getKey())->sum('amount'));
            $available = BigDecimal::of((string) $source->amount)->minus($reversed)->minus($refunded);
            if (! $available->isPositive()) {
                continue;
            }
            $allocated = $remaining->isLessThan($available) ? $remaining : $available;
            CustomerReturnRefundAllocation::query()->create([
                'customer_id' => $sale->customer_id, 'sale_id' => $sale->getKey(),
                'customer_return_id' => $return->getKey(), 'payment_id' => $source->payment_id,
                'payment_allocation_item_id' => $source->getKey(), 'amount' => (string) $allocated, 'created_at' => $now,
            ]);
            $remaining = $remaining->minus($allocated);
        }
        if ($remaining->isPositive()) {
            throw new ConflictHttpException('मूल बिक्री पर नकद रिफंड के लिए पर्याप्त शुद्ध भुगतान आवंटन उपलब्ध नहीं है।');
        }
    }

    private function normalizeItems(mixed $items): array
    {
        if (! is_array($items) || count($items) < 1 || count($items) > 100) {
            throw new InvalidArgumentException('Customer Return must contain between 1 and 100 product lines.');
        }
        $normalized = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['sale_item_id'], $item['quantity']) || ! is_array($item['dispositions'] ?? null)) {
                throw new InvalidArgumentException('Each Customer Return line requires a sale item, quantity and dispositions.');
            }
            $id = filter_var($item['sale_item_id'], FILTER_VALIDATE_INT);
            if ($id === false || $id < 1 || isset($normalized[$id])) {
                throw new InvalidArgumentException('Customer Return sale item IDs must be unique positive integers.');
            }
            $quantity = $this->quantity($item['quantity']);
            $dispositions = [];
            foreach ($item['dispositions'] as $d) {
                if (! is_array($d) || ! isset($d['batch_id'], $d['disposition'], $d['quantity'])) {
                    throw new InvalidArgumentException('Each disposition requires a batch, type and quantity.');
                }
                $batchId = filter_var($d['batch_id'], FILTER_VALIDATE_INT);
                $type = strtoupper(trim((string) $d['disposition']));
                if ($batchId === false || $batchId < 1 || ! in_array($type, ['SALEABLE', 'DAMAGED', 'EXPIRED'], true)) {
                    throw new InvalidArgumentException('Customer Return disposition data is invalid.');
                }
                $dispositions[] = ['batch_id' => $batchId, 'disposition' => $type, 'quantity' => $this->quantity($d['quantity'])];
            }
            $normalized[$id] = ['quantity' => $quantity, 'dispositions' => $dispositions];
        }
        ksort($normalized, SORT_NUMERIC);

        return $normalized;
    }

    private function money(mixed $value, string $field): BigDecimal
    {
        $value = trim((string) $value);
        if (! preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages([$field => 'राशि शून्य या उससे अधिक और अधिकतम दो दशमलव अंकों में होनी चाहिए।']);
        }

        return BigDecimal::of($value)->toScale(2);
    }

    private function quantity(mixed $value): string
    {
        $value = trim((string) $value);
        if (! preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/D', $value) || BigDecimal::of($value)->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages(['items' => 'वापसी मात्रा शून्य से अधिक और अधिकतम तीन दशमलव अंकों में होनी चाहिए।']);
        }

        return (string) BigDecimal::of($value)->toScale(3);
    }
}
