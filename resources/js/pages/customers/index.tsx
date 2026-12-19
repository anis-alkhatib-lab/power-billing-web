import { StatusBadge } from '@/components/status-badge';
import { EmptyState } from '@/components/empty-state';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Plus, Search } from 'lucide-react';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/CustomerController';
import { FormField, SelectField } from '@/components/form-field';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import {
    customerFilterQuery,
    type CustomerListFilters,
} from '@/lib/list-filters';
import type { Customer, Paginated } from '@/types/customer';

export default function Customers({
    customers,
    filters,
}: {
    customers: Paginated<Customer>;
    filters: { search: string; status: string };
}) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const form = useForm<CustomerListFilters>({
        search: filters.search || '',
        status: filters.status || 'all',
    });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform(customerFilterQuery);
        form.get(index.url(), {
            preserveState: 'errors',
            preserveScroll: true,
        });
    }
    return (
        <>
            <Head title={t('Customers')} />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">{t('Customers')}</h1>
                    {auth.canManageBilling && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                {t('New customer')}
                            </Link>
                        </Button>
                    )}
                </div>
                <form
                    onSubmit={submit}
                    aria-label={t('Customer filters')}
                    className="space-y-4 rounded-lg border p-4"
                >
                    <div className="grid items-start gap-4 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <FormField
                                name="search"
                                label="Search customers"
                                value={form.data.search}
                                onChange={(event) =>
                                    form.setData('search', event.target.value)
                                }
                                error={form.errors.search}
                                placeholder={t(
                                    'Code, name, phone, area or meter',
                                )}
                            />
                        </div>
                        <SelectField
                            name="status"
                            label="Status"
                            description="help.Customer status filter"
                            value={form.data.status}
                            controlled
                            onValueChange={(value) =>
                                form.setData('status', value)
                            }
                            error={form.errors.status}
                            options={['all', 'active', 'inactive']}
                        />
                    </div>
                    <div className="flex justify-end border-t pt-4">
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={form.processing}
                        >
                            <Search />
                            {t('Search')}
                        </Button>
                    </div>
                </form>
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-start text-sm">
                        <thead className="bg-muted">
                            <tr>
                                {[
                                    'Customer code',
                                    'Name',
                                    'Category',
                                    'Area',
                                    'Status',
                                ].map((label) => (
                                    <th
                                        key={label}
                                        className="p-3 text-start font-medium"
                                    >
                                        {t(label)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {customers.data.map((customer) => (
                                <tr
                                    key={customer.id}
                                    className="border-t hover:bg-muted/30"
                                >
                                    <td className="p-3">
                                        <Link
                                            className="font-medium underline underline-offset-4"
                                            href={show(customer.id)}
                                        >
                                            <bdi>{customer.code}</bdi>
                                        </Link>
                                    </td>
                                    <td className="p-3">
                                        <Link href={show(customer.id)}>
                                            <bdi>{customer.name}</bdi>
                                        </Link>
                                    </td>
                                    <td className="p-3">
                                        {t(customer.category)}
                                    </td>
                                    <td className="p-3">
                                        <bdi>{customer.area ?? '—'}</bdi>
                                    </td>
                                    <td className="p-3">
                                        <StatusBadge status={customer.status} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {customers.data.length === 0 && (
                        <EmptyState message="No customers found." />
                    )}
                </div>
                <Pagination page={customers} />
            </div>
        </>
    );
}
Customers.layout = { breadcrumbs: [{ title: 'Customers', href: index() }] };
