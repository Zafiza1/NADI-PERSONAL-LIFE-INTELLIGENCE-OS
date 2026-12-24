import { z } from 'zod'
import type { FieldDef } from '../components/Form'
import type { Account, Category, Goal, Project } from '../types'
import { FREQUENCY, GOAL_STATUS, MEMORY_TYPE, options, PRIORITY, PROJECT_STATUS, TASK_STATUS, TX_TYPE } from './format'
import { useApi } from './query'

const text = (label: string) => z.string({ error: `${label} wajib diisi.` }).trim().min(1, `${label} wajib diisi.`)
const named = (list?: { id: string; name: string }[]) => (list ?? []).map((i) => ({ value: i.id, label: i.name }))
const after = (from: string, to: string, message: string): [(v: Record<string, unknown>) => boolean, { message: string; path: string[] }] => [
  (v) => !v[from] || !v[to] || String(v[to]) >= String(v[from]), { message, path: [to] },
]

// Client checks give quick feedback; the server repeats and owns every rule.
export const taskSchema = z.looseObject({ title: text('Judul'), estimated_minutes: z.number().int().min(1, 'Minimal 1 menit.').max(10080, 'Maksimal 10080 menit.').nullish() })
  .refine(...after('start_date', 'due_date', 'Tenggat tidak boleh sebelum tanggal mulai.'))
  .refine((v) => !v.recurrence || !!v.due_date, { message: 'Tugas berulang butuh tenggat.', path: ['due_date'] })
export const projectSchema = z.looseObject({ name: text('Nama') }).refine(...after('start_date', 'deadline', 'Tenggat tidak boleh sebelum tanggal mulai.'))
export const goalSchema = z.looseObject({ name: text('Nama') })
export const memorySchema = z.looseObject({ title: text('Judul') })
export const eventSchema = z.looseObject({ title: text('Judul'), starts_at: text('Waktu mulai'), ends_at: text('Waktu selesai') })
  .refine((v) => v.ends_at > v.starts_at, { message: 'Waktu selesai harus setelah waktu mulai.', path: ['ends_at'] })
const moneySchema = z.looseObject({
  type: z.string(), amount_minor: z.number({ error: 'Jumlah wajib diisi.' }).int().min(1, 'Jumlah harus lebih dari nol.'),
  account_id: text('Akun'), to_account_id: z.string().nullish(), description: text('Deskripsi'),
}).refine((v) => v.type !== 'transfer' || v.to_account_id, { message: 'Akun tujuan wajib diisi.', path: ['to_account_id'] })
  .refine((v) => v.type !== 'transfer' || v.to_account_id !== v.account_id, { message: 'Akun asal dan tujuan harus berbeda.', path: ['to_account_id'] })
export const transactionSchema = moneySchema.and(z.looseObject({ date: text('Tanggal') }))
export const recurringSchema = moneySchema.and(z.looseObject({ next_date: text('Tanggal') }))

export function useTaskFields(): FieldDef[] {
  const projects = useApi<Project[]>('projects?per_page=100').data
  const goals = useApi<Goal[]>('goals').data
  return [
    { name: 'title', label: 'Judul', required: true },
    { name: 'description', label: 'Catatan', type: 'textarea' },
    { name: 'status', label: 'Status', type: 'select', options: options(TASK_STATUS), half: true },
    { name: 'priority', label: 'Prioritas', type: 'select', options: options(PRIORITY), half: true },
    { name: 'start_date', label: 'Mulai', type: 'date', half: true },
    { name: 'due_date', label: 'Tenggat', type: 'date', half: true },
    { name: 'estimated_minutes', label: 'Estimasi (menit)', type: 'number', half: true },
    { name: 'recurrence', label: 'Ulangi', type: 'select', options: options(FREQUENCY), empty: 'Tidak berulang', half: true, hint: 'Tugas berikutnya muncul setelah yang ini selesai.' },
    { name: 'category', label: 'Kategori', half: true },
    { name: 'project_id', label: 'Proyek', type: 'select', options: named(projects), empty: 'Tanpa proyek', half: true },
    { name: 'goal_id', label: 'Tujuan', type: 'select', options: named(goals), empty: 'Tanpa tujuan', half: true },
  ]
}

export function useProjectFields(): FieldDef[] {
  const goals = useApi<Goal[]>('goals').data
  return [
    { name: 'name', label: 'Nama proyek', required: true },
    { name: 'description', label: 'Deskripsi', type: 'textarea' },
    { name: 'status', label: 'Status', type: 'select', options: options(PROJECT_STATUS), half: true },
    { name: 'goal_id', label: 'Tujuan', type: 'select', options: named(goals), empty: 'Tanpa tujuan', half: true },
    { name: 'start_date', label: 'Mulai', type: 'date', half: true },
    { name: 'deadline', label: 'Tenggat', type: 'date', half: true },
  ]
}

export const overrideField: FieldDef = { name: 'progress_override', label: 'Kemajuan manual (%)', type: 'number', half: true, hint: 'Kosongkan agar dihitung otomatis.' }

export function useGoalFields(): FieldDef[] {
  const areas = useApi<{ id: string; name: string }[]>('life-areas').data
  return [
    { name: 'name', label: 'Tujuan', required: true },
    { name: 'description', label: 'Mengapa ini penting', type: 'textarea' },
    { name: 'life_area_id', label: 'Area hidup', type: 'select', options: named(areas), empty: 'Tanpa area', half: true },
    { name: 'status', label: 'Status', type: 'select', options: options(GOAL_STATUS), half: true },
    { name: 'target_date', label: 'Target tanggal', type: 'date', half: true },
    { name: 'target_amount_minor', label: 'Target tabungan', type: 'money', half: true, hint: 'Isi bila tujuan ini soal uang.' },
    overrideField,
  ]
}

export function useMemoryFields(): FieldDef[] {
  const projects = useApi<Project[]>('projects?per_page=100').data
  const goals = useApi<Goal[]>('goals').data
  const decision = (v: Record<string, unknown>) => v.type === 'decision'
  return [
    { name: 'title', label: 'Judul', required: true },
    { name: 'type', label: 'Jenis', type: 'select', options: options(MEMORY_TYPE), half: true },
    { name: 'tags', label: 'Tag', half: true, placeholder: 'keluarga, resep', hint: 'Pisahkan dengan koma.' },
    { name: 'body', label: 'Isi', type: 'textarea', rows: 9, hint: 'Mendukung Markdown.' },
    { name: 'rationale', label: 'Alasan keputusan', type: 'textarea', show: decision },
    { name: 'alternatives', label: 'Pilihan lain yang dipertimbangkan', type: 'textarea', show: decision },
    { name: 'decided_on', label: 'Diputuskan pada', type: 'date', half: true, show: decision },
    { name: 'review_on', label: 'Tinjau kembali pada', type: 'date', half: true, show: decision },
    { name: 'project_id', label: 'Proyek', type: 'select', options: named(projects), empty: 'Tanpa proyek', half: true },
    { name: 'goal_id', label: 'Tujuan', type: 'select', options: named(goals), empty: 'Tanpa tujuan', half: true },
  ]
}

/** Archived accounts stay selectable only on transactions that already use them. */
export function useTransactionFields(using: (string | null)[] = []): FieldDef[] {
  const accounts = useApi<Account[]>('finance/accounts').data?.filter((a) => !a.archived_at || using.includes(a.id))
  const categories = useApi<Category[]>('finance/categories').data
  const goals = useApi<Goal[]>('goals').data
  const currency = (id: unknown) => accounts?.find((a) => a.id === id)?.currency ?? accounts?.[0]?.currency ?? 'IDR'
  const transfer = (v: Record<string, unknown>) => v.type === 'transfer'
  const pick = (kind: string) => named(categories?.filter((c) => c.kind === kind))
  return [
    { name: 'type', label: 'Jenis', type: 'select', options: options(TX_TYPE), half: true },
    { name: 'date', label: 'Tanggal', type: 'date', half: true, required: true },
    { name: 'amount_minor', label: 'Jumlah', type: 'money', required: true, currency: (v) => currency(v.account_id) },
    { name: 'description', label: 'Deskripsi', required: true },
    { name: 'account_id', label: 'Akun', type: 'select', options: named(accounts), empty: 'Pilih akun', half: true, required: true },
    { name: 'to_account_id', label: 'Ke akun', type: 'select', options: named(accounts), empty: 'Pilih akun tujuan', half: true, show: transfer },
    { name: 'to_amount_minor', label: 'Jumlah diterima', type: 'money', currency: (v) => currency(v.to_account_id), hint: 'Mata uang kedua akun berbeda.',
      show: (v) => transfer(v) && !!v.to_account_id && currency(v.to_account_id) !== currency(v.account_id) },
    { name: 'category_id', label: 'Kategori', type: 'select', options: pick('expense'), strict: true, empty: 'Tanpa kategori', half: true, show: (v) => v.type === 'expense' },
    { name: 'category_id', label: 'Kategori', type: 'select', options: pick('income'), strict: true, empty: 'Tanpa kategori', half: true, show: (v) => v.type === 'income' },
    { name: 'goal_id', label: 'Untuk tujuan', type: 'select', options: named(goals), empty: 'Tanpa tujuan', half: true },
    { name: 'notes', label: 'Catatan', type: 'textarea', rows: 2 },
  ]
}

export function useRecurringFields(using: (string | null)[] = []): FieldDef[] {
  const fields = useTransactionFields(using)
  return fields.flatMap((f): FieldDef[] => f.name === 'date' ? [{ name: 'frequency', label: 'Ulangi', type: 'select', options: options(FREQUENCY), half: true }, { ...f, name: 'next_date', label: 'Jatuh tempo berikutnya' }] : [f])
}
