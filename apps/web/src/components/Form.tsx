import { zodResolver } from '@hookform/resolvers/zod'
import { useState, type ReactNode } from 'react'
import { Controller, useForm, type FieldValues } from 'react-hook-form'
import type { z } from 'zod'
import { ApiError } from '../lib/api'
import { exponent, parseMoney, prefs } from '../lib/format'
import { Button, cx } from './ui'

export const inputClass = 'block w-full min-h-10 rounded-md border border-line bg-bg px-3 py-2 text-text placeholder:text-muted/70 focus:border-accent-text focus:outline-none focus:ring-1 focus:ring-accent-text aria-invalid:border-danger max-sm:text-base'

export interface FieldDef {
  name: string; label: string; hint?: ReactNode; half?: boolean; required?: boolean
  type?: 'text' | 'email' | 'password' | 'textarea' | 'select' | 'date' | 'datetime-local' | 'time' | 'number' | 'money' | 'checkbox'
  options?: { value: string; label: string }[]; empty?: string; rows?: number; /** Drop a value that is not among the options, e.g. after another field changed them. */ strict?: boolean; autoComplete?: string; placeholder?: string
  /** Currency of a money field, possibly depending on other values. */
  currency?: (v: FieldValues) => string
  show?: (v: FieldValues) => boolean
}

const group = (n: number, currency: string) => {
  const exp = exponent(currency)
  return new Intl.NumberFormat(prefs.locale, { minimumFractionDigits: n % 10 ** exp ? exp : 0, maximumFractionDigits: exp }).format(n / 10 ** exp)
}

/** Shows grouped digits, reports integer minor units. */
export function MoneyInput({ value, onChange, currency, ...rest }: { value: number | null | undefined; onChange: (v: number | null) => void; currency: string; id?: string; 'aria-invalid'?: boolean; 'aria-describedby'?: string }) {
  const [text, setText] = useState<string | null>(null)
  return (
    <div className="relative">
      <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-muted">{currency === 'IDR' ? 'Rp' : currency}</span>
      <input {...rest} inputMode={exponent(currency) ? 'decimal' : 'numeric'} autoComplete="off" className={cx(inputClass, 'num', currency === 'IDR' ? 'pl-10' : 'pl-13')}
        value={text ?? (value == null ? '' : group(value, currency))}
        onChange={(e) => {
          const parsed = parseMoney(e.target.value, currency)
          // Whole-unit currencies regroup while typing; decimals wait until blur so "1," stays typable.
          setText(exponent(currency) || parsed === null ? e.target.value : null)
          onChange(parsed)
        }}
        onBlur={() => setText(null)} />
    </div>
  )
}

/** Empty inputs mean "no value"; numbers arrive as numbers. */
export function clean(fields: FieldDef[], values: FieldValues): FieldValues {
  return Object.fromEntries(fields.filter((f) => !f.show || f.show(values)).map((f) => {
    const v = values[f.name]
    if (f.strict && !f.options?.some((o) => o.value === v)) return [f.name, null]
    if (f.type === 'number') return [f.name, v === '' || v == null ? null : Number(v)]
    return [f.name, v === '' || v === undefined ? (f.type === 'checkbox' ? false : null) : v]
  }))
}

interface FormProps {
  fields: FieldDef[]; values?: FieldValues; schema?: z.ZodType; submit: string
  onSubmit: (values: FieldValues) => Promise<unknown>; footer?: ReactNode; children?: ReactNode
}

export function Form({ fields, values, schema, submit, onSubmit, footer, children }: FormProps) {
  const form = useForm<FieldValues>({
    defaultValues: Object.fromEntries(fields.map((f) => [f.name, values?.[f.name] ?? (f.type === 'checkbox' ? false : f.type === 'money' ? null : '')])),
    resolver: schema ? async (v, c, o) => zodResolver(schema as z.ZodType<FieldValues, FieldValues>)(clean(fields, v), c, o as never) as never : undefined,
  })
  const { errors, isSubmitting } = form.formState
  const live = form.watch()

  const run = form.handleSubmit(async () => {
    try {
      await onSubmit(clean(fields, form.getValues()))
    } catch (e) {
      if (!(e instanceof ApiError)) throw e
      const known = Object.entries(e.details).filter(([k]) => fields.some((f) => f.name === k))
      known.forEach(([k, m]) => form.setError(k, { message: m[0] }))
      if (!known.length) form.setError('root', { message: Object.values(e.details)[0]?.[0] ?? e.message })
    }
  })

  return (
    <form onSubmit={(e) => { e.stopPropagation(); void run(e) }} noValidate>
      <div className="grid grid-cols-2 gap-x-4 gap-y-4">
        {fields.filter((f) => !f.show || f.show(live)).map((f) => {
          const id = `f-${f.name}`
          const error = errors[f.name]?.message as string | undefined
          const aria = { id, 'aria-invalid': !!error || undefined, 'aria-describedby': error ? `${id}-e` : f.hint ? `${id}-h` : undefined }
          const label = <>{f.label}{f.required && <span className="text-muted"> (wajib)</span>}</>
          return (
            <div key={f.name} className={f.half ? 'col-span-2 min-w-0 sm:col-span-1' : 'col-span-2 min-w-0'}>
              {f.type === 'checkbox' ? (
                <label className="flex min-h-10 items-center gap-3"><input type="checkbox" className="size-5 shrink-0 accent-(--accent)" {...aria} {...form.register(f.name)} />{label}</label>
              ) : (
                <>
                  <label htmlFor={id} className="mb-1.5 block text-sm font-medium">{label}</label>
                  {f.type === 'textarea' ? <textarea rows={f.rows ?? 3} placeholder={f.placeholder} className={inputClass} {...aria} {...form.register(f.name)} />
                    : f.type === 'select' ? (
                      // Controlled, so the choice appears even when its options load after the form.
                      <Controller name={f.name} control={form.control} render={({ field }) => (
                        <select className={inputClass} {...aria} {...field} value={field.value ?? ''}>
                          {f.empty !== undefined && <option value="">{f.empty}</option>}
                          {f.options?.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                        </select>
                      )} />
                    ) : f.type === 'money' ? (
                      <Controller name={f.name} control={form.control} render={({ field }) => <MoneyInput {...aria} aria-invalid={!!error || undefined} value={field.value} onChange={field.onChange} currency={f.currency?.(live) ?? prefs.currency} />} />
                    ) : <input type={f.type ?? 'text'} autoComplete={f.autoComplete ?? 'off'} placeholder={f.placeholder} className={inputClass} {...aria} {...form.register(f.name)} />}
                </>
              )}
              {error ? <p id={`${id}-e`} role="alert" className="mt-1.5 text-sm text-danger">{error}</p> : f.hint && <p id={`${id}-h`} className="mt-1.5 text-sm text-muted">{f.hint}</p>}
            </div>
          )
        })}
      </div>
      {children}
      {errors.root && <p role="alert" className="mt-4 text-sm text-danger">{errors.root.message}</p>}
      <div className="mt-6 flex flex-wrap items-center justify-end gap-2">{footer}<Button type="submit" variant="primary" busy={isSubmitting}>{submit}</Button></div>
    </form>
  )
}
