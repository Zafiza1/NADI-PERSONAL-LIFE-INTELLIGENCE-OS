import { Brain, CalendarCheck, ChartNoAxesCombined, History, Inbox, Library, Settings, Sprout, Sun, Target, Wallet, type LucideIcon } from 'lucide-react'

export interface NavItem { to: string; label: string; icon: LucideIcon; words: string; also?: string[]; ask: string[] }

export const NAV: { group: string; items: NavItem[] }[] = [
  { group: 'Overview', items: [
    { to: '/', label: 'Today', icon: Sun, words: 'hari ini dashboard beranda', ask: ['Apa yang paling penting hari ini?', 'Apakah hari ini terlalu padat?'] },
    { to: '/timeline', label: 'Life Timeline', icon: History, words: 'riwayat linimasa', ask: ['Apa saja yang saya lakukan minggu ini?'] },
  ] },
  { group: 'Management', items: [
    { to: '/planning', label: 'Planning', icon: CalendarCheck, words: 'tugas kalender acara jadwal papan', ask: ['Tugas mana yang terlambat?', 'Mana yang sebaiknya saya kerjakan dulu?'] },
    { to: '/projects', label: 'Projects & Goals', icon: Target, words: 'proyek tujuan milestone', also: ['/goals', '/milestones'], ask: ['Proyek mana yang paling dekat tenggatnya?'] },
    { to: '/finance', label: 'Finance', icon: Wallet, words: 'keuangan uang transaksi anggaran akun', ask: ['Ke mana uang saya paling banyak pergi bulan ini?', 'Berapa pengeluaran saya tujuh hari terakhir?'] },
    { to: '/growth', label: 'Growth', icon: Sprout, words: 'kebiasaan rutinitas keterampilan habit', ask: ['Kebiasaan mana yang belum selesai hari ini?'] },
  ] },
  { group: 'Knowledge', items: [
    { to: '/memory', label: 'Memory', icon: Library, words: 'memori catatan ide keputusan', ask: ['Keputusan apa saja yang pernah saya catat?', 'Ide apa yang saya simpan?'] },
    { to: '/capture', label: 'Capture Inbox', icon: Inbox, words: 'tangkapan inbox', ask: ['Ingatkan saya menelepon ibu besok'] },
  ] },
  { group: 'Intelligence', items: [
    { to: '/ai', label: 'AI Companion', icon: Brain, words: 'chat tanya', ask: [] },
    { to: '/impact', label: 'Life Impact', icon: ChartNoAxesCombined, words: 'dampak skenario beban bentrok', ask: ['Apakah minggu ini terlalu padat?'] },
  ] },
  { group: 'System', items: [{ to: '/settings', label: 'Settings', icon: Settings, words: 'pengaturan tema ekspor', ask: [] }] },
]

export const matches = (item: NavItem, path: string) => item.to === '/' ? path === '/' : [item.to, ...(item.also ?? [])].some((p) => path === p || path.startsWith(`${p}/`))
export const DEFAULT_ASK = NAV[0].items[0].ask
