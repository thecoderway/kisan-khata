<?php

namespace App\Modules\Customers\Presentation\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customerId = $this->route('customer');

        if ($customerId !== null) {
            $customer = Customer::query()->find($customerId);

            return $customer !== null && ($this->user()?->can('update', $customer) ?? false);
        }

        return $this->user()?->can('create', Customer::class) ?? false;
    }

    protected function getRedirectUrl(): string
    {
        if (! $this->boolean('drawer_context')) {
            return parent::getRedirectUrl();
        }

        $customerId = $this->route('customer');

        return route('customers.index', array_filter([
            'drawer_action' => $customerId ? 'edit' : 'create',
            'drawer_customer_id' => $customerId,
        ], fn ($value) => $value !== null));
    }

    public function rules(): array
    {
        return [
            'name_original' => ['required', 'string', 'max:255'],
            'name_original_language' => ['required', 'string', Rule::in(['hi', 'en'])],
            'name_hi' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+()\\-\\s]{8,20}$/'],
            'village_code' => ['nullable', 'string', 'max:20', Rule::exists('villages', 'villageCode')],
        ];
    }
}
