import { useEffect, useId, useRef, useState } from 'react';
import { FieldHelp } from '@/components/form-field';
import { useFormMemory } from '@/components/protected-form';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import type { CustomerOption } from '@/types/billing';

export function CustomerPicker({
    customers,
    value,
    error,
    onValueChange,
    navigate = false,
    required = true,
    showDropdown = false,
    controlled = false,
    description = 'polish.Customer search help',
}: {
    customers: CustomerOption[];
    value: string;
    error?: string;
    onValueChange?: (value: string) => void;
    navigate?: boolean;
    required?: boolean;
    showDropdown?: boolean;
    controlled?: boolean;
    description?: string;
}) {
    const { t, direction } = useTranslation();
    const memory = useFormMemory();
    const [selection, setSelected] = useState(memory.customer_id ?? value);
    const selected = controlled ? value : selection;
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const hiddenInput = useRef<HTMLInputElement>(null);
    const listId = useId();
    const customer = customers.find((item) => String(item.id) === selected);
    const matches = customers
        .filter((item) =>
            `${item.code} ${item.name} ${item.phone ?? ''}`
                .toLocaleLowerCase()
                .includes(query.toLocaleLowerCase()),
        )
        .slice(0, 50);
    useEffect(() => {
        hiddenInput.current?.dispatchEvent(
            new Event('change', { bubbles: true }),
        );
    }, [selected]);
    useEffect(() => {
        if (open) {
            document
                .getElementById(`${listId}-${active}`)
                ?.scrollIntoView({ block: 'nearest' });
        }
    }, [active, listId, open]);
    const selectValue = (next: string) => {
        if (!navigate && !controlled) {
            setSelected(next);
        }
        setQuery('');
        setOpen(false);
        onValueChange?.(next);
    };
    const choose = (item: CustomerOption) => selectValue(String(item.id));
    return (
        <div className="relative grid gap-2">
            <Label htmlFor="customer_id" required={required}>
                {t('Customer')}
            </Label>
            <input
                ref={hiddenInput}
                type="hidden"
                name="customer_id"
                value={selected}
            />
            <Input
                id="customer_id"
                role="combobox"
                autoComplete="off"
                aria-autocomplete="list"
                aria-expanded={open}
                aria-controls={listId}
                aria-activedescendant={
                    open && matches[active] ? `${listId}-${active}` : undefined
                }
                aria-invalid={!!error}
                aria-required={required}
                aria-describedby="customer_id-help customer_id-error"
                value={
                    open
                        ? query
                        : customer
                          ? `${customer.code} · ${customer.name}`
                          : ''
                }
                placeholder={t('polish.Search by name, code or phone')}
                onFocus={() => setOpen(true)}
                onBlur={() => {
                    setOpen(false);
                    setQuery('');
                }}
                onChange={(event) => {
                    setQuery(event.target.value);
                    setActive(0);
                    setOpen(true);
                }}
                onKeyDown={(event) => {
                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        setOpen(true);
                        setActive((index) =>
                            Math.max(
                                0,
                                Math.min(
                                    matches.length - 1,
                                    index +
                                        (event.key === 'ArrowDown' ? 1 : -1),
                                ),
                            ),
                        );
                    }
                    if (event.key === 'Enter' && open) {
                        event.preventDefault();
                        if (matches[active]) {
                            choose(matches[active]);
                        }
                    }
                    if (event.key === 'Escape') {
                        event.preventDefault();
                        setOpen(false);
                        setQuery('');
                    }
                }}
            />
            {open && (
                <ul
                    id={listId}
                    role="listbox"
                    aria-label={t('Customers')}
                    className="absolute top-[4.5rem] z-30 max-h-64 w-full overflow-auto rounded-lg border bg-popover p-1 shadow-md"
                >
                    {matches.map((item, index) => (
                        <li
                            key={item.id}
                            id={`${listId}-${index}`}
                            role="option"
                            aria-selected={String(item.id) === selected}
                            className={`cursor-pointer rounded-md px-3 py-2 text-sm ${active === index ? 'bg-accent text-accent-foreground' : ''}`}
                            onMouseDown={(event) => event.preventDefault()}
                            onMouseEnter={() => setActive(index)}
                            onClick={() => choose(item)}
                        >
                            <bdi>
                                {item.code} · {item.name}
                            </bdi>
                            {item.phone && (
                                <span className="ms-2 text-xs text-muted-foreground">
                                    <bdi>{item.phone}</bdi>
                                </span>
                            )}
                        </li>
                    ))}
                    {!matches.length && (
                        <li className="p-3 text-sm text-muted-foreground">
                            {t('polish.No matching customers')}
                        </li>
                    )}
                </ul>
            )}
            {showDropdown && (
                <Select
                    value={selected}
                    onValueChange={selectValue}
                    dir={direction}
                >
                    <SelectTrigger
                        className="w-full"
                        aria-label={t('polish.Customer dropdown')}
                        aria-required={required}
                        aria-invalid={!!error}
                        aria-describedby="customer_id-help customer_id-error"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">
                            {t(required ? 'Select a customer' : 'all')}
                        </SelectItem>
                        {customers.map((item) => (
                            <SelectItem key={item.id} value={String(item.id)}>
                                <bdi>
                                    {item.code} · {item.name}
                                </bdi>
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
            <FieldHelp
                id="customer_id-help"
                label="Customer"
                description={description}
            />
            <InputError id="customer_id-error" message={error} />
        </div>
    );
}
