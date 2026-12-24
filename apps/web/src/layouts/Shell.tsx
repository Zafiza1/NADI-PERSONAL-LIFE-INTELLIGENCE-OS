import { useIsFetching } from '@tanstack/react-query'
import { CalendarCheck, CircleUser, CloudOff, CloudUpload, Library, PanelLeft, Plus, Search, Sparkles, Sun, X } from 'lucide-react'
import { lazy, Suspense, useEffect, useState } from 'react'
import { Link, Outlet, useLocation, useSearchParams } from 'react-router'
import { cx, Dialog, IconButton, Skeleton } from '../components/ui'
import { useOutbox } from '../lib/outbox'
import { usePush } from '../lib/push'
import { useSync, useUser } from '../lib/session'
import { Mark } from '../modules/auth/Auth'
import { CaptureBox } from '../modules/capture/CaptureBox'
import { useUi } from '../stores/ui'
import { CommandBar } from './CommandBar'
import { DEFAULT_ASK, matches, NAV } from './nav'

const Chat = lazy(() => import('../modules/intelligence/Chat'))

function useOnline() {
  const [online, setOnline] = useState(navigator.onLine)
  useEffect(() => {
    const f = () => setOnline(navigator.onLine)
    addEventListener('online', f); addEventListener('offline', f)
    return () => { removeEventListener('online', f); removeEventListener('offline', f) }
  }, [])
  return online
}

export default function Shell() {
  const user = useUser()
  useSync(user.id)
  usePush(user.id)
  const { sidebar, aiPanel, command, capture, set } = useUi()
  const { pathname } = useLocation()
  const [params, setParams] = useSearchParams()
  const online = useOnline()
  const { items } = useOutbox()
  const failed = items.some((i) => i.status === 'failed')
  const clash = items.some((i) => i.type === 'task.update' && i.current)
  const loading = useIsFetching() > 0
  const item = NAV.flatMap((g) => g.items).find((i) => matches(i, pathname))
  const panel = aiPanel && pathname !== '/ai'

  useEffect(() => { document.title = item ? `${item.label} · NADI` : 'NADI' }, [item])
  useEffect(() => { if (params.get('capture')) { set({ capture: true }); setParams({}, { replace: true }) } }, [params, set, setParams])
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); set({ command: !useUi.getState().command }) }
      if (e.altKey && e.code === 'KeyC') { e.preventDefault(); set({ capture: true }) }
      if (e.altKey && e.code === 'KeyA') { e.preventDefault(); set({ aiPanel: !useUi.getState().aiPanel }) }
    }
    addEventListener('keydown', onKey)
    return () => removeEventListener('keydown', onKey)
  }, [set])

  return (
    <div className="flex h-dvh">
      <a href="#main" className="absolute -top-20 left-3 z-50 rounded-md bg-accent px-4 py-2 text-white focus:top-3">Lewati ke isi</a>
      <nav aria-label="Utama" className={cx('hidden shrink-0 flex-col border-r border-line bg-surface md:flex', sidebar ? 'w-56' : 'w-16')}>
        <Link to="/" aria-label="NADI, ke Today" className={cx('flex h-14 items-center gap-2 text-lg font-semibold tracking-tight', sidebar ? 'px-4' : 'justify-center')}><Mark />{sidebar && 'NADI'}</Link>
        <div className="flex-1 overflow-y-auto px-2 pb-4">{NAV.map((g) => (
          <div key={g.group} className="mt-4 first:mt-1">{sidebar ? <p className="px-2.5 pb-1 text-[13px] text-muted">{g.group}</p> : <hr className="mx-2 mb-2 border-line" />}
            {g.items.map((i) => { const on = matches(i, pathname); return <Link key={i.to} to={i.to} title={sidebar ? undefined : i.label} aria-label={i.label} aria-current={on ? 'page' : undefined} className={cx('flex min-h-10 items-center gap-3 rounded-md px-2.5 transition', on ? 'bg-raised font-medium text-text' : 'text-muted hover:bg-raised/60 hover:text-text', !sidebar && 'justify-center')}><i.icon size={19} aria-hidden className={cx('shrink-0', on && 'text-accent-text')} />{sidebar && i.label}</Link> })}
          </div>))}</div>
      </nav>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="relative flex h-14 shrink-0 items-center gap-1 border-b border-line px-3">
          <IconButton className="hidden md:grid" icon={PanelLeft} label={sidebar ? 'Ciutkan menu' : 'Lebarkan menu'} aria-expanded={sidebar} onClick={() => set({ sidebar: !sidebar })} />
          <Link to="/" aria-label="NADI, ke Today" className="mr-2 md:hidden"><Mark /></Link>
          <button type="button" onClick={() => set({ command: true })} className="flex min-h-10 w-full max-w-md items-center gap-2.5 rounded-md border border-line px-3 text-left text-muted hover:bg-surface"><Search size={17} aria-hidden /><span className="flex-1 truncate">Cari atau perintah</span><kbd className="font-sans text-[13px] max-md:hidden">Ctrl K</kbd></button>
          <div className="ml-auto flex items-center">
            {(!online || items.length > 0) && <Link to="/capture" className={cx('flex min-h-10 items-center gap-2 px-2 text-sm', failed ? 'text-danger' : 'text-warning')}>{online ? <CloudUpload size={18} aria-hidden /> : <CloudOff size={18} aria-hidden />}<span>{!online && 'Offline'}{!online && items.length > 0 && ', '}{items.length > 0 && (clash ? 'perlu dipilih' : failed ? 'gagal dikirim' : `${items.length} menunggu`)}</span></Link>}
            <IconButton className="hidden md:grid" icon={Plus} label="Tangkap cepat (Alt+C)" onClick={() => set({ capture: true })} />
            <IconButton icon={Sparkles} label="Panel AI (Alt+A)" aria-pressed={panel} className={cx(panel && 'text-accent-text')} onClick={() => set({ aiPanel: !aiPanel })} />
            <Link to="/profile" aria-label="Profil" className="hidden size-10 place-items-center rounded-md text-muted hover:bg-raised hover:text-text md:grid"><CircleUser size={20} aria-hidden /></Link>
          </div>
          {loading && <span aria-hidden className="absolute inset-x-0 -bottom-px h-px animate-pulse bg-cyan" />}
        </header>
        <div className="flex min-h-0 flex-1">
          <main id="main" tabIndex={-1} className="min-w-0 flex-1 overflow-y-auto outline-none"><div className="mx-auto max-w-6xl px-4 pt-6 pb-24 sm:px-8 md:pb-12"><Suspense fallback={<Skeleton rows={8} />}><Outlet /></Suspense></div></main>
          {panel && <aside aria-label="Panel AI" className="flex flex-col border-l border-line bg-surface p-4 max-lg:fixed max-lg:inset-0 max-lg:z-40 lg:w-88 lg:shrink-0"><div className="mb-3 flex items-center justify-between"><h2 className="font-semibold">AI Companion</h2><IconButton icon={X} label="Tutup panel" onClick={() => set({ aiPanel: false })} /></div><div className="min-h-0 flex-1"><Suspense fallback={<Skeleton />}><Chat suggestions={item?.ask.length ? item.ask : DEFAULT_ASK} /></Suspense></div></aside>}
        </div>
        <nav aria-label="Utama (ponsel)" className="grid shrink-0 grid-cols-5 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] md:hidden">
          {([['/', 'Today', Sun], ['/planning', 'Plan', CalendarCheck], null, ['/memory', 'Memory', Library], ['/profile', 'Profile', CircleUser]] as const).map((t) => {
            if (!t) return <button key="c" type="button" onClick={() => set({ capture: true })} className="flex min-h-15 flex-col items-center justify-center gap-0.5 text-[13px]"><span className="grid size-8 place-items-center rounded-full bg-accent text-white"><Plus size={20} aria-hidden /></span>Capture</button>
            const [to, label, Icon] = t
            const on = to === '/' ? pathname === '/' : pathname.startsWith(to)
            return <Link key={to} to={to} aria-current={on ? 'page' : undefined} className={cx('flex min-h-15 flex-col items-center justify-center gap-1 text-[13px]', on ? 'text-accent-text' : 'text-muted')}><Icon size={21} aria-hidden />{label}</Link>
          })}
        </nav>
      </div>
      {command && <CommandBar />}
      {capture && <Dialog title="Tangkap cepat" onClose={() => set({ capture: false })}><CaptureBox autoFocus onDone={() => set({ capture: false })} /></Dialog>}
    </div>
  )
}
