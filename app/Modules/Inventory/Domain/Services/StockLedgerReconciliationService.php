<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class StockLedgerReconciliationService
{
    /**
     * Compare the cached batch quantity with the immutable movement ledger.
     *
     * @return Collection<int, array{batch_id: int, product_id: int, product_name: string, batch_code: ?string, projected_quantity: string, ledger_quantity: string, difference: string, is_reconciled: bool}>
     */
    public function inspect(bool $onlyMismatches = false): Collection
    {
        $shopId = app(CurrentShop::class)->id();

        if ($shopId === null) {
            throw new LogicException('A current shop context is required to reconcile inventory stock.');
        }

        $rows = DB::table('product_batches as batches')
            ->join('products as products', function ($join): void {
                $join->on('products.id', '=', 'batches.product_id')
                    ->on('products.shop_id', '=', 'batches.shop_id');
            })
            ->leftJoinSub(
                DB::table('stock_movements')
                    ->select('shop_id', 'batch_id')
                    ->selectRaw("SUM(CASE WHEN direction = 'in' THEN quantity WHEN direction = 'out' THEN -quantity ELSE 0 END) AS ledger_quantity")
                    ->where('shop_id', $shopId)
                    ->groupBy('shop_id', 'batch_id'),
                'ledger',
                function ($join): void {
                    $join->on('ledger.shop_id', '=', 'batches.shop_id')
                        ->on('ledger.batch_id', '=', 'batches.id');
                },
            )
            ->where('batches.shop_id', $shopId)
            ->orderBy('batches.product_id')
            ->orderBy('batches.id')
            ->get([
                'batches.id as batch_id',
                'batches.product_id',
                'products.name as product_name',
                'batches.batch_code',
                'batches.remaining_qty as projected_quantity',
                DB::raw('COALESCE(ledger.ledger_quantity, 0) as ledger_quantity'),
            ])
            ->map(function (object $row): array {
                $projected = BigDecimal::of((string) $row->projected_quantity)->toScale(3);
                $ledger = BigDecimal::of((string) $row->ledger_quantity)->toScale(3);
                $difference = $projected->minus($ledger)->toScale(3);

                return [
                    'batch_id' => (int) $row->batch_id,
                    'product_id' => (int) $row->product_id,
                    'product_name' => $row->product_name,
                    'batch_code' => $row->batch_code,
                    'projected_quantity' => $projected->toString(),
                    'ledger_quantity' => $ledger->toString(),
                    'difference' => $difference->toString(),
                    'is_reconciled' => $difference->isZero(),
                ];
            });

        return $onlyMismatches ? $rows->where('is_reconciled', false)->values() : $rows;
    }
}
