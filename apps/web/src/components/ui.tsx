import type { UseQueryResult } from '@tanstack/react-query'
import { CloudOff, X, type LucideIcon } from 'lucide-react'
import { useEffect, useRef, type ButtonHTMLAttributes, type ReactNode } from 'react'

export const cx = (...c: (string | false | null | undefined)[]) => c.filter(Boolean).join(' ')

const VARIANT = {
  primary: 'bg-accent text-white hover:brightness-110',
  ghost: 'text-text hover:bg-raised',
  outline: 'border border-line text-text hover:bg-raised',
  danger: 'text-danger hover:bg-danger/10',
}
type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { variant?: keyof typeof VARIANT; icon?: LucideIcon; busy?: boolean }

export function Button({ variant = 'outline', icon: Icon, busy, className, children, disabled, type = 'button', ...rest }: ButtonProps) {
  return (
    <button type={type} disabled={disabled || busy} aria-busy={busy || undefined} {...rest}
      className={cx('inline-flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-md px-3.5 text-sm font-medium whitespace-nowrap transition disabled:opacity-50', VARIANT[variant], className)}>
      {Icon && <Icon size={17} aria-hidden />}{children}
    </button>
  )
}

export function IconButton({ icon: Icon, label, className, ...rest }: Omit<ButtonProps, 'variant'> & { icon: LucideIcon; label: string }) {
  return (
    <button type="button" aria-label={label} title={label} {...rest}
      className={cx('grid size-10 shrink-0 place-items-center rounded-md text-muted transition hover:bg-raised hover:text-text disabled:opacity-40', className)}>
      <Icon size={19} aria-hidden />
    </button>
  )
}

export function PageHeader({ title, children, note }: { title: string; note?: ReactNode; children?: ReactNode }) {
  return (
    <header className="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
      <div className="min-w-0"><h1 className="text-2xl font-semibold tracking-tight">{title}</h1>{note && <p className="mt-1 max-w-prose text-muted">{note}</p>}</div>
      {children && <div className="flex flex-wrap gap-2">{children}</div>}
    </header>
  )
}

/** A titled region. Separation comes from space and a hairline, not from another box. */
export function Section({ title, action, children, className }: { title: string; action?: ReactNode; children: ReactNode; className?: string }) {
  return (
    <section className={cx('min-w-0', className)}>
      <div className="mb-1 flex min-h-10 items-center justify-between gap-3 border-b border-line"><h2 className="font-semibold">{title}</h2>{action}</div>
      {children}
    </section>
  )
}

export function Empty({ children, action }: { children: ReactNode; action?: ReactNode }) {
  return <div className="flex flex-col items-start gap-3 py-5 text-muted"><p className="max-w-prose">{children}</p>{action}</div>
}

export function Skeleton({ rows = 4 }: { rows?: number }) {
  return (
    <div role="status" aria-label="Memuat" className="space-y-3 py-4">
      {Array.from({ length: rows }, (_, i) => <div key={i} className="h-5 animate-pulse rounded bg-raised" style={{ width: `${90 - ((i * 17) % 45)}%` }} />)}
    </div>
  )
}

/** Loading, offline and error states for a query, in one place. */
export function Load<T>({ q, children, rows }: { q: UseQueryResult<T>; children: (data: T) => ReactNode; rows?: number }) {
  if (q.data !== undefined && q.data !== null) return <>{children(q.data)}</>
  if (q.fetchStatus === 'paused') return <Empty><CloudOff className="mr-2 inline" size={18} aria-hidden />Anda sedang offline dan bagian ini belum pernah dibuka di perangkat ini.</Empty>
  if (q.isError) return <Empty action={<Button onClick={() => void q.refetch()}>Coba lagi</Button>}><span className="text-danger">Gagal memuat.</span> {q.error.message}</Empty>
  return <Skeleton rows={rows} />
}

export function Progress({ value, tone = 'accent', label }: { value: number; tone?: 'accent' | 'warning' | 'danger'; label: string }) {
  return (
    <div role="progressbar" aria-label={label} aria-valuenow={Math.min(100, value)} aria-valuemin={0} aria-valuemax={100} className="h-1.5 overflow-hidden rounded-full bg-raised">
      <div className={cx('h-full rounded-full', { accent: 'bg-accent-text', warning: 'bg-warning', danger: 'bg-danger' }[tone])} style={{ width: `${Math.max(0, Math.min(100, value))}%` }} />
    </div>
  )
}

export function Tag({ children, tone = 'muted' }: { children: ReactNode; tone?: 'muted' | 'accent' | 'warning' | 'danger' | 'success' }) {
  const color = { muted: 'text-muted', accent: 'text-accent-text', warning: 'text-warning', danger: 'text-danger', success: 'text-success' }[tone]
  return <span className={cx('inline-flex items-center gap-1 text-[13px] whitespace-nowrap', color)}>{children}</span>
}

export function Tabs<T extends string>({ value, onChange, items, label }: { value: T; onChange: (v: T) => void; items: { value: T; label: string }[]; label: string }) {
  return (
    <div role="group" aria-label={label} className="flex max-w-full gap-1 overflow-x-auto">
      {items.map((i) => (
        <button key={i.value} type="button" aria-pressed={value === i.value} onClick={() => onChange(i.value)}
          className={cx('min-h-10 shrink-0 rounded-md px-3 text-sm font-medium transition', value === i.value ? 'bg-raised text-text' : 'text-muted hover:text-text')}>{i.label}</button>
      ))}
    </div>
  )
}

export function Dialog({ title, onClose, children, wide, bare }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean; bare?: boolean }) {
  const ref = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    const d = ref.current
    d?.showModal?.()
    return () => d?.close?.()
  }, [])
  return (
    <dialog ref={ref} aria-label={title} onCancel={(e) => { e.preventDefault(); onClose() }} onMouseDown={(e) => { if (e.target === ref.current) onClose() }}
      className={cx('m-auto w-full rounded-lg border border-line bg-surface p-0 text-text shadow-2xl max-sm:mb-0 max-sm:max-h-[92dvh] max-sm:max-w-full max-sm:rounded-b-none', wide ? 'max-w-2xl' : 'max-w-lg')}>
      {!bare && <div className="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-surface py-1.5 pr-2 pl-5"><h2 className="font-semibold">{title}</h2><IconButton icon={X} label="Tutup" onClick={onClose} /></div>}
      <div className={bare ? '' : 'p-5'}>{children}</div>
    </dialog>
  )
}

export function Confirm({ title, children, confirm, onConfirm, onClose, busy }: { title: string; children: ReactNode; confirm: string; onConfirm: () => void; onClose: () => void; busy?: boolean }) {
  return (
    <Dialog title={title} onClose={onClose}>
      <div className="mb-5 text-muted">{children}</div>
      <div className="flex justify-end gap-2"><Button variant="ghost" onClick={onClose}>Batal</Button><Button variant="danger" className="border border-danger/50" busy={busy} onClick={onConfirm}>{confirm}</Button></div>
    </Dialog>
  )
}
