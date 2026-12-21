<?php

namespace App\Http\Controllers\Admin;

use App\Models\Shop;
use App\Models\User;
use App\Support\PlatformAdminAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShopController
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,suspended,closed'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));

        PlatformAdminAudit::record($request, 'shops.listed', $request->user('admin')?->getKey(), [
            'search_used' => $search !== '',
            'status_filter' => $validated['status'] ?? null,
        ]);

        $shops = Shop::query()
            ->with(['users' => fn (HasMany $query) => $query
                ->where('role', User::ROLE_OWNER)
                ->select(['id', 'shop_id', 'name', 'email', 'mobile', 'is_active', 'email_verified_at'])])
            ->withCount('users')
            ->when($validated['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('owner_name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('mobile', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.shops.index', [
            'shops' => $shops,
            'search' => $search,
            'status' => $validated['status'] ?? '',
            'totalShops' => Shop::query()->count(),
            'activeShops' => Shop::query()->where('status', Shop::STATUS_ACTIVE)->count(),
            'suspendedShops' => Shop::query()->where('status', Shop::STATUS_SUSPENDED)->count(),
        ]);
    }

    public function show(Request $request, Shop $shop): View
    {
        PlatformAdminAudit::record($request, 'shop.viewed', $request->user('admin')?->getKey(), ['shop_id' => $shop->getKey()]);

        $shop->load(['users' => fn (HasMany $query) => $query
            ->select(['id', 'shop_id', 'name', 'email', 'mobile', 'role', 'is_active', 'email_verified_at', 'created_at'])
            ->orderBy('role')
            ->orderBy('name')]);

        return view('admin.shops.show', ['shop' => $shop]);
    }
}
