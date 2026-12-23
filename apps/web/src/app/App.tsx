import { useIsRestoring } from '@tanstack/react-query'
import { PersistQueryClientProvider } from '@tanstack/react-query-persist-client'
import { CircleAlert, CircleCheck } from 'lucide-react'
import { Component, lazy, useEffect, type ReactNode } from 'react'
import { BrowserRouter, Link, Navigate, Route, Routes, useLocation } from 'react-router'
import { Button, cx, Empty } from '../components/ui'
import { persister, queryClient } from '../lib/query'
import { applyPrefs, applyTheme, useMe } from '../lib/session'
import Shell from '../layouts/Shell'
import { Login, Mark, Onboarding } from '../modules/auth/Auth'
import { useUi } from '../stores/ui'

const Today = lazy(() => import('../modules/dashboard/Today'))
const Timeline = lazy(() => import('../modules/timeline/Timeline'))
const Planning = lazy(() => import('../modules/planning/Planning'))
const Projects = lazy(() => import('../modules/projects/Projects'))
const ProjectPage = lazy(() => import('../modules/projects/ProjectPage'))
const MilestoneRedirect = lazy(() => import('../modules/projects/ProjectPage').then((m) => ({ default: m.MilestoneRedirect })))
const Finance = lazy(() => import('../modules/finance/Finance'))
const Growth = lazy(() => import('../modules/growth/Growth'))
const Library = lazy(() => import('../modules/memory/Library'))
const MemoryPage = lazy(() => import('../modules/memory/MemoryPage'))
const Inbox = lazy(() => import('../modules/capture/Inbox'))
const Companion = lazy(() => import('../modules/intelligence/Companion'))
const Impact = lazy(() => import('../modules/intelligence/Impact'))
const Settings = lazy(() => import('../modules/settings/Settings'))
const Profile = lazy(() => import('../modules/settings/Profile'))

export function App() {
  return (
    <ErrorBoundary>
      <PersistQueryClientProvider client={queryClient} persistOptions={{ persister, maxAge: 7 * 86_400_000, buster: '1', dehydrateOptions: { shouldDehydrateQuery: (q) => q.state.status === 'success' && !String(q.queryKey[1]).startsWith('search') } }}>
        <BrowserRouter><Gate /></BrowserRouter>
        <Toasts />
      </PersistQueryClientProvider>
    </ErrorBoundary>
  )
}

const Splash = ({ children }: { children?: ReactNode }) => <div className="grid h-full place-content-center justify-items-center gap-4 px-6 text-center"><Mark size={48} />{children}</div>

function Gate() {
  const restoring = useIsRestoring()
  const me = useMe()
  const user = me.data
  const theme = user?.settings.theme
  if (user) applyPrefs(user)
  useEffect(() => { if (theme) applyTheme(theme) }, [theme])

  if (restoring || me.isPending && me.fetchStatus === 'fetching') return <Splash />
  if (user === null) return <Login />
  if (!user) return <Splash><p className="max-w-sm text-muted">Server NADI tidak dapat dihubungi, dan belum ada data tersimpan di perangkat ini.</p><Button onClick={() => void me.refetch()}>Coba lagi</Button></Splash>
  if (!user.settings.onboarded_at) return <Onboarding />
  return (
    <Routes>
      <Route element={<Shell />}>
        <Route index element={<Today />} />
        <Route path="timeline" element={<Timeline />} />
        <Route path="planning/:view?" element={<Planning />} />
        <Route path="projects" element={<Projects />} />
        <Route path="projects/:id" element={<ProjectPage />} />
        <Route path="milestones/:id" element={<MilestoneRedirect />} />
        <Route path="goals" element={<Projects />} />
        <Route path="finance/:view?" element={<Finance />} />
        <Route path="growth" element={<Growth />} />
        <Route path="memory" element={<Library />} />
        <Route path="memory/:id" element={<MemoryPage />} />
        <Route path="capture" element={<Inbox />} />
        <Route path="ai" element={<Companion />} />
        <Route path="impact" element={<Impact />} />
        <Route path="settings" element={<Settings />} />
        <Route path="profile" element={<Profile />} />
        <Route path="login" element={<Navigate to="/" replace />} />
        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
  )
}

const NotFound = () => <Empty action={<Link to="/" className="text-accent-text underline">Kembali ke Today</Link>}>Halaman {useLocation().pathname} tidak ada.</Empty>

function Toasts() {
  const toasts = useUi((s) => s.toasts)
  return (
    <div role="status" aria-live="polite" className="pointer-events-none fixed inset-x-4 bottom-20 z-50 flex flex-col items-center gap-2 md:bottom-6">
      {toasts.map((t) => <p key={t.id} className="flex max-w-md items-center gap-2.5 rounded-md border border-line bg-raised px-4 py-2.5 shadow-lg">{t.tone === 'ok' ? <CircleCheck size={18} aria-hidden className="shrink-0 text-success" /> : <CircleAlert size={18} aria-hidden className={cx('shrink-0 text-danger')} />}{t.text}</p>)}
    </div>
  )
}

class ErrorBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
  state = { failed: false }
  static getDerivedStateFromError() { return { failed: true } }
  render() {
    return this.state.failed ? <Splash><p className="max-w-sm text-muted">Tampilan ini berhenti karena kesalahan. Data Anda di server tidak terpengaruh.</p><Button onClick={() => location.assign('/')}>Muat ulang</Button></Splash> : this.props.children
  }
}
