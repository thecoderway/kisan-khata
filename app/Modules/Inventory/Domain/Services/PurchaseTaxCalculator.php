<?php

namespace App\\Modules\\Inventory\\Domain\\Services;

use App\\Modules\\Inventory\\Domain\\Models\\Purchase;
use Brick\\Math\\BigDecimal;
use Brick\\Math\\RoundingMode;

class PurchaseTaxCalculator
{
    public function recalculate(Purchase $purchase, bool $itcEligible): void
    {
        $taxableTotal = BigDecimal::zero();
        $cgstTotal = BigDecimal::zero();
        $sgstTotal = BigDecimal::zero();
        $igstTotal = BigDecimal::zero();

        foreach ($purchase->items as $item) {
            $quantity = BigDecimal::of((string) $item->getRawOriginal('quantity'));
            $rate = BigDecimal::of((string) $item->getRawOriginal('unit_cost'));
            $taxable = $quantity->multipliedBy($rate)->toScale(2, RoundingMode::HALF_UP);
            $cgst = $taxable->multipliedBy((string) $item->cgst_rate)->dividedBy('100', 2, RoundingMode::HALF_UP);
            $sgst = $taxable->multipliedBy((string) $item->sgst_rate)->dividedBy('100', 2, RoundingMode::HALF_UP);
            $igst = $taxable->multipliedBy((string) $item->igst_rate)->dividedBy('100', 2, RoundingMode::HALF_UP);

            $item->forceFill([
                'taxable_amount' => $taxable->toScale(2, RoundingMode::HALF_UP)->toFixed(2),
                'cgst_amount' => $cgst->toFixed(2),
                'sgst_amount' => $sgst->toFixed(2),
                'igst_amount' => $igst->toFixed(2),
            ])->save();

            $taxableTotal = $taxableTotal->plus($taxable);
            $cgstTotal = $cgstTotal->plus($cgst);
            $sgstTotal = $sgstTotal->plus($sgst);
            $igstTotal = $igstTotal->plus($igst);
        }

        $taxTotal = $cgstTotal->plus($sgstTotal)->plus($igstTotal);
        $calculatedInvoiceTotal = $taxableTotal->plus($taxTotal)->toScale(2, RoundingMode::HALF_UP);
        $enteredInvoiceTotal = BigDecimal::of((string) ($purchase->getRawOriginal('invoice_total') ?? '0.00'));
        $invoiceTotal = $enteredInvoiceTotal->isGreaterThan(BigDecimal::zero()) ? $enteredInvoiceTotal : $calculatedInvoiceTotal;
        $purchase->forceFill([
            'itc_eligible' => $itcEligible,
            'taxable_total' => $taxableTotal->toScale(2, RoundingMode::HALF_UP)->toFixed(2),
            'cgst_total' => $cgstTotal->toScale(2, RoundingMode::HALF_UP)->toFixed(2),
            'sgst_total' => $sgstTotal->toScale(2, RoundingMode::HALF_UP)->toFixed(2),
            'igst_total' => $igstTotal->toScale(2, RoundingMode::HALF_UP)->toFixed(2),
            'invoice_total' => $invoiceTotal->toScale(2, RoundingMode::HALF_UP)->toFixed(2),
        ])->save();
    }

    public function inventoryUnitCost(object $item, bool $itcEligible): string
    {
        $cost = BigDecimal::of((string) $item->getRawOriginal('unit_cost'));
        if ($itcEligible) {
            return $cost->toScale(4, RoundingMode::HALF_UP)->toFixed(4);
        }

        $quantity = BigDecimal::of((string) $item->getRawOriginal('quantity'));
        $tax = BigDecimal::of((string) $item->cgst_amount)
            ->plus((string) $item->sgst_amount)
            ->plus((string) $item->igst_amount);
        return $cost->plus($tax->dividedBy($quantity, 4, RoundingMode::HALF_UP))
            ->toScale(4, RoundingMode::HALF_UP)
            ->toFixed(4);
    }
}
