<?php

namespace App\Modules\Inventory\Application;

use App\Modules\Inventory\Domain\Models\Product;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductDirectoryQuery
{
    public function paginate(Request $request): LengthAwarePaginator
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $shop = app(CurrentShop::class)->require();
        $today = CarbonImmutable::now($shop->timezone ?: config('app.timezone', 'UTC'))->toDateString();
        $query = Product::query()
            ->with(['category', 'unit', 'barcodes'])
            ->withSum(['batches as available_quantity' => fn ($batches) => $batches
                ->where('remaining_qty', '>', 0)
                ->where(fn ($batchQuery) => $batchQuery->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', $today))], 'remaining_qty')
            ->orderBy('name')
            ->orderBy('id');
        $status = $validated['status'] ?? 'active';

        if (! $request->user()->can('create', Product::class)) {
            $status = 'active';
        }

        if ($status !== 'all') {
            $query->where('is_active', $status === 'active');
        }

        if (! empty($validated['category_id'])) {
            $query->where('category_id', $validated['category_id']);
        }

        $term = trim((string) ($validated['q'] ?? ''));

        if ($term !== '') {
            $query->where(function ($builder) use ($term): void {
                $builder->where('name', 'like', "%{$term}%")
                    ->orWhere('product_code', 'like', "%{$term}%")
                    ->orWhereHas('barcodes', fn ($barcodes) => $barcodes->where('barcode_value', $term));
            });
        }

        return $query->paginate((int) ($validated['pageSize'] ?? 20))->withQueryString();
    }
}
