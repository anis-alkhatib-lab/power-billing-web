import type { ComponentProps } from 'react';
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
import { useFormMemory } from '@/components/protected-form';

type FieldProps = ComponentProps<typeof Input> & {
    label: string;
    error?: string;
    description?: string;
};
export function FieldHelp({
    label,
    description,
    id,
}: {
    label: string;
    description?: string;
    id?: string;
}) {
    const { t } = useTranslation();
    return (
        <p id={id} className="text-[0.8125rem] leading-5 text-muted-foreground">
            {t(description ?? `help.${label}`)}
        </p>
    );
}

export function FormField({
    label,
    error,
    name,
    description,
    ...props
}: FieldProps) {
    const { t } = useTranslation();
    const memory = useFormMemory();
    const id = props.id ?? name;
    return (
        <div className="grid gap-2">
            <Label htmlFor={id} required={props.required && !props.disabled}>
                {t(label)}
            </Label>
            <Input
                id={id}
                name={name}
                aria-invalid={!!error}
                aria-describedby={[`${id}-help`, error ? `${id}-error` : '']
                    .filter(Boolean)
                    .join(' ')}
                {...props}
                defaultValue={
                    props.value === undefined &&
                    name &&
                    props.type !== 'password' &&
                    props.type !== 'file'
                        ? (memory[name] ?? props.defaultValue)
                        : props.defaultValue
                }
            />
            <FieldHelp
                id={`${id}-help`}
                label={label}
                description={description}
            />
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
export function SelectField({
    name,
    label,
    value,
    options,
    error,
    onValueChange,
    description,
    controlled = false,
    required = false,
}: {
    name: string;
    label: string;
    value: string;
    options: (string | { value: string; label: string })[];
    error?: string;
    onValueChange?: (value: string) => void;
    description?: string;
    controlled?: boolean;
    required?: boolean;
}) {
    const { t, direction } = useTranslation();
    const memory = useFormMemory();
    return (
        <div className="grid gap-2">
            <Label htmlFor={name} required={required}>
                {t(label)}
            </Label>
            <Select
                name={name}
                required={required}
                defaultValue={memory[name] ?? value}
                value={controlled ? value : undefined}
                dir={direction}
                onValueChange={onValueChange}
            >
                <SelectTrigger
                    id={name}
                    className="w-full"
                    aria-invalid={!!error}
                    aria-required={required}
                    aria-describedby={[
                        `${name}-help`,
                        error ? `${name}-error` : '',
                    ]
                        .filter(Boolean)
                        .join(' ')}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
                        <SelectItem
                            key={
                                typeof option === 'string'
                                    ? option
                                    : option.value
                            }
                            value={
                                typeof option === 'string'
                                    ? option
                                    : option.value
                            }
                        >
                            {typeof option === 'string'
                                ? t(option)
                                : option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <FieldHelp
                id={`${name}-help`}
                label={label}
                description={description}
            />
            <InputError id={`${name}-error`} message={error} />
        </div>
    );
}
