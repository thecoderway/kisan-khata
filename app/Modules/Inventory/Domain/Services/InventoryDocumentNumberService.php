<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Modules\Inventory\Domain\Models\InventoryDocumentSequence;
use App\Tenancy\CurrentShop;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

class InventoryDocumentNumberService
{
    private const DOCUMENT_PREFIXES = [
        'purchase' => 'PUR',
        'opening_stock' => 'OPN',
        'adjustment' => 'ADJ',
        'write_off' => 'WOF',\n        'supplier_return' => 'SRT',
    ];

    public function next(string $documentType, DateTimeInterface $documentDate): string
    {
        $prefix = self::DOCUMENT_PREFIXES[$documentType] ?? null;

        if ($prefix === null) {
            throw new LogicException('Unsupported inventory document type.');
        }

        $shopId = app(CurrentShop::class)->id();

        if ($shopId === null) {
            throw new LogicException('A current shop context is required to generate an inventory document number.');
        }

        $year = (int) $documentDate->format('Y');

        return DB::transaction(function () use ($documentType, $prefix, $shopId, $year): string {
            $now = now();

            DB::table('inventory_document_sequences')->insertOrIgnore([
                'shop_id' => $shopId,
                'document_type' => $documentType,
                'document_year' => $year,
                'next_number' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence = InventoryDocumentSequence::query()
                ->where('document_type', $documentType)
                ->where('document_year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            $number = (int) $sequence->next_number;

            if ($number < 1 || $number > 999999) {
                throw new LogicException('The inventory document number sequence is exhausted for this year.');
            }

            $sequence->forceFill([
                'next_number' => $number + 1,
                'updated_at' => $now,
            ])->save();

            return sprintf('%s-%04d-%06d', $prefix, $year, $number);
        }, 3);
    }
}
