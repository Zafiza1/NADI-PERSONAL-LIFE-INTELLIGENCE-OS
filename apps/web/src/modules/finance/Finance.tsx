import { FileUp, Pencil, Plus } from 'lucide-react'
import { lazy, Suspense, useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { Button, PageHeader, Skeleton, Tabs } from '../../components/ui'
import { useApi } from '../../lib/query'
import type { Account } from '../../types'
import { AccountDialog, TransactionDialog } from './dialogs'
import { Budgets } from './Budgets'
import { Recurring } from './Recurring'
import { Transactions } from './Transactions'

const Import = lazy(() => import('./Import'))
const Overview = lazy(() => import('./Overview'))

export default function Finance() {
  const view = useParams().view ?? 'overview'
  const navigate = useNavigate()
  const accounts = useApi<Account[]>('finance/accounts').data
  const [dialog, setDialog] = useState<'tx' | 'account' | null>(null)
  const ready = accounts?.some((a) => !a.archived_at)
  return (
    <>
      <PageHeader title="Finance">
        {ready && view !== 'import' && <Button icon={FileUp} onClick={() => navigate('/finance/import')}>Impor CSV</Button>}
        {ready ? <Button variant="primary" icon={Plus} onClick={() => setDialog('tx')}>Transaksi</Button> : <Button variant="primary" icon={Pencil} onClick={() => setDialog('account')}>Buat akun</Button>}
      </PageHeader>
      <Tabs label="Bagian keuangan" value={view} onChange={(v) => navigate(v === 'overview' ? '/finance' : `/finance/${v}`)} items={[{ value: 'overview', label: 'Ringkasan' }, { value: 'transactions', label: 'Transaksi' }, { value: 'recurring', label: 'Rutin' }, { value: 'budgets', label: 'Anggaran' }]} />
      <div className="mt-6"><Suspense fallback={<Skeleton />}>{view === 'import' ? <Import /> : view === 'transactions' ? <Transactions /> : view === 'recurring' ? <Recurring /> : view === 'budgets' ? <Budgets /> : <Overview />}</Suspense></div>
      {dialog === 'tx' && <TransactionDialog onClose={() => setDialog(null)} />}
      {dialog === 'account' && <AccountDialog onClose={() => setDialog(null)} />}
    </>
  )
}
