<?php

namespace App\Actions;

use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveCustomer
{
    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, ?Customer $customer = null): Customer
    {
        return DB::transaction(function () use ($actor, $data, $customer): Customer {
            $customer = $customer === null ? new Customer : Customer::query()->lockForUpdate()->findOrFail($customer->id);
            abort_if(config('billing.demo') && ($data['status'] ?? null) === 'inactive' && (! $customer->exists || $customer->status === 'active'), 403);
            if ($customer->exists && Invoice::query()->where('customer_id', $customer->id)->exists()) {
                foreach (['opening_reading', 'opening_reading_on', 'service_started_on'] as $field) {
                    if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $customer->getAttribute($field)) {
                        throw ValidationException::withMessages([$field => __('ui.Opening details cannot change after billing begins.')]);
                    }
                }
            }
            $before = $customer->exists ? $customer->attributesToArray() : [];
            $action = $customer->exists ? 'customer.updated' : 'customer.created';
            unset($data['code']);
            if (! $customer->exists) {
                do {
                    BusinessSetting::query()->whereKey(1)->increment('next_customer_number');
                    $customer->code = 'C-'.str_pad((string) (BusinessSetting::current()->next_customer_number - 1), 6, '0', STR_PAD_LEFT);
                } while (Customer::query()->where('code', $customer->code)->exists());
            }
            $customer->fill($data);
            $customer->save();
            AuditEvent::record($actor, $action, $customer, ['before' => $before, 'after' => $customer->attributesToArray()]);

            return $customer;
        }, 3);
    }
}
