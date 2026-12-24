// The critical workflows, driven through a real browser against the real API.
// Usage: see docs/DEVELOPMENT.md. Needs an EMPTY database; it registers the first user itself.
import assert from 'node:assert/strict'
import { createServer } from 'node:http'
import { mkdirSync } from 'node:fs'
import { createRequire } from 'node:module'

const { chromium } = createRequire(import.meta.url)('playwright')
const URL = process.env.NADI_WEB_URL ?? 'http://localhost:5173'
const SHOTS = process.env.NADI_SHOTS
if (SHOTS) mkdirSync(SHOTS, { recursive: true })

// A scripted stand-in for Ollama. It proves the plumbing and permissions, not the quality of any model.
const queue = []
const seen = []
const ollama = createServer((req, res) => {
  let raw = ''
  req.on('data', (c) => (raw += c)).on('end', () => { seen.push(JSON.parse(raw)); res.setHeader('Content-Type', 'application/json'); res.end(JSON.stringify({ message: queue.shift() ?? { role: 'assistant', content: 'Selesai.' } })) })
}).listen(11434, process.env.NADI_STUB_HOST ?? '127.0.0.1')

const browser = await chromium.launch()
const context = await browser.newContext({ viewport: { width: 1360, height: 900 }, locale: 'id-ID', timezoneId: 'Asia/Jakarta' })
const page = await context.newPage()
page.setDefaultTimeout(4000)
const problems = []
page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`))
page.on('console', (m) => { if (m.type() === 'error' && !/401|422|503|ERR_INTERNET|Failed to load resource/.test(m.text())) problems.push(m.text().slice(0, 300)) })

// Buttons are looked up in the open dialog first, as a person would.
const b = (name) => ({ click: async () => { const d = page.getByRole('dialog'); await ((await d.count()) ? d.last() : page).getByRole('button', { name, exact: true }).first().click() } })
const link = (name) => page.getByRole('link', { name, exact: true }).first()
const field = (name) => page.getByRole('dialog').last().getByLabel(name)
const see = (text) => page.getByText(text).first().waitFor()
const shot = async (name, full) => { if (SHOTS) { await page.waitForTimeout(350); await page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: !!full }) } }
const go = async (path) => { await page.goto(URL + path); await page.locator('#main').waitFor() }
const dialogGone = () => page.getByRole('dialog').waitFor({ state: 'detached' })
let n = 0
const step = async (name, run) => {
  try { await run(); console.log(`ok ${++n} ${name}`) } catch (e) { await page.screenshot({ path: `${SHOTS ?? '/tmp'}/FAIL.png` }); console.error(`FAIL ${name}\n${e.stack}`); console.error(problems.join('\n')); await browser.close(); ollama.close(); process.exit(1) }
}

await step('register and onboard', async () => {
  await page.goto(URL)
  await shot('login')
  await b('Buat akun').click()
  await page.getByLabel('Nama').fill('Budi Santoso'); await page.getByLabel('Email').fill('budi@example.test')
  await page.getByLabel('Kata sandi', { exact: true }).fill('rahasia-sekali'); await page.getByLabel('Ulangi kata sandi').fill('rahasia-sekali')
  await b('Buat akun').click()
  await see('Selamat datang, Budi')
  await page.getByLabel('Tempat uang utama').fill('Dompet'); await page.getByLabel('Saldo sekarang').fill('500000'); await page.getByLabel(/Satu tujuan/).fill('Dana darurat')
  await shot('onboarding')
  await b('Mulai').click()
  await see('Prioritas')
  await shot('today-empty', true)
})

await step('create a task', async () => {
  await link('Planning').click()
  await b('Tugas').click()
  await field(/Judul/).fill('Kirim laporan bulanan')
  await field('Tenggat').fill(new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' }).format(new Date()))
  await field('Prioritas').selectOption('urgent')
  await b('Buat tugas').click()
  await dialogGone()
  await see('Kirim laporan bulanan')
})

await step('dashboard reflects it, and completing it reaches the timeline', async () => {
  await link('Today').click()
  await page.getByRole('checkbox', { name: 'Selesai: Kirim laporan bulanan' }).click()
  await see('Belum ada tugas')
  await link('Life Timeline').click()
  await see('Tugas selesai')
})

await step('project with a milestone and linked tasks', async () => {
  await link('Projects & Goals').click()
  await page.locator('#main header button').click()
  await field(/Nama proyek/).fill('Situs portofolio'); await field('Tujuan').selectOption({ label: 'Dana darurat' })
  await page.getByRole('dialog').getByRole('button', { name: 'Buat proyek' }).click()
  await page.waitForURL(/projects\/.+/); await dialogGone()
  await b('Milestone').click(); await field(/Nama/).fill('Desain selesai'); await b('Simpan').click(); await dialogGone()
  for (const t of ['Gambar kerangka', 'Tulis isi']) { await page.locator('section', { has: page.getByRole('heading', { name: 'Tugas' }) }).getByRole('button', { name: 'Tugas', exact: true }).click(); await field(/Judul/).fill(t); await b('Buat tugas').click(); await dialogGone() }
  await page.getByRole('checkbox', { name: 'Selesai: Gambar kerangka' }).click()
  await see('50% dari tugas selesai')
  await shot('project')
})

await step('accounts, income, expense and transfer', async () => {
  await link('Finance').click()
  await see('Enam bulan'); await b('Akun').click(); await field(/Nama akun/).fill('BCA'); await field('Jenis').selectOption('bank'); await b('Buat akun').click(); await dialogGone()
  const tx = async (type, amount, text, more = async () => {}) => { await b('Transaksi').click(); await field('Jenis').selectOption(type); await field(/Jumlah/).fill(amount); await field(/Deskripsi/).fill(text); await more(); await b('Catat transaksi').click(); await dialogGone() }
  await tx('income', '7500000', 'Gaji', async () => { await field(/^Akun/).selectOption({ label: 'BCA' }); await field('Kategori').selectOption({ label: 'Gaji' }) })
  await tx('expense', '85000', 'Makan keluarga', async () => { await field('Kategori').selectOption({ label: 'Makanan' }) })
  await tx('transfer', '1000000', 'Tarik tunai', async () => { await field(/^Akun/).selectOption({ label: 'BCA' }); await field(/Ke akun/).selectOption({ label: 'Dompet' }) })
  await see(/Rp7\.415\.000/) // net cash flow ignores the transfer
  await see(/Rp6\.500\.000/); await see(/Rp1\.415\.000/)
  await shot('finance', true)
  await page.getByRole('group', { name: 'Bagian keuangan' }).getByRole('button', { name: 'Anggaran' }).click()
  await b('Buat anggaran').click(); await field('Kategori').selectOption({ label: 'Makanan' }); await field(/Batas/).fill('100000'); await b('Simpan').click(); await dialogGone()
  await see(/hampir habis/)
  await shot('budgets')
})

await step('capture proposes a transaction and records it only after approval', async () => {
  await link('Today').click()
  await page.getByLabel('Tangkap cepat', { exact: true }).fill('I spent Rp25000 on lunch today')
  await b('Tangkap').click()
  const card = page.getByRole('article', { name: 'Usulan: Transaksi baru' })
  await card.getByText('Makanan').waitFor(); await card.getByText(/Rp25\.000/).waitFor()
  await see(/Rp7\.915\.000/)
  await shot('capture-proposal')
  await card.getByRole('button', { name: 'Simpan' }).click()
  await see(/Rp7\.890\.000/)
  await see('Anggaran Makanan terpakai 110%.')
})

await step('store and find a memory', async () => {
  await link('Memory').click()
  await b('Memori').click()
  await field(/Judul/).fill('Resep rendang ibu'); await field('Isi').fill('Rahasianya **kelapa sangrai** dan api kecil.'); await field('Tag').fill('dapur, keluarga')
  await b('Simpan memori').click()
  await page.waitForURL(/memory\/.+/); await dialogGone(); await page.locator('strong', { hasText: 'kelapa sangrai' }).waitFor()
  await b('Hubungkan').click(); await page.getByLabel('Cari catatan untuk dihubungkan').fill('dana'); await page.getByRole('button', { name: /Dana darurat/ }).click()
  await page.getByRole('link', { name: 'Dana darurat' }).waitFor()
  await shot('memory')
  await link('Memory').click(); await page.getByLabel('Cari memori').fill('sangr'); await see('Resep rendang ibu')
})

await step('AI answers from memory, and its task exists only after approval', async () => {
  await link('Settings').click()
  await page.getByRole('radio', { name: /Ollama/ }).click(); await see('Pengaturan disimpan.')
  await shot('settings', true)
  await link('AI Companion').click()
  queue.push({ role: 'assistant', content: '', tool_calls: [{ function: { name: 'search_memories', arguments: { query: 'rendang' } } }, { function: { name: 'delete_all_tasks', arguments: {} } }] },
    { role: 'assistant', content: '', tool_calls: [{ function: { name: 'create_task_proposal', arguments: { title: 'Beli kelapa parut' } } }] },
    { role: 'assistant', content: 'Rahasianya kelapa sangrai dan api kecil. Saya siapkan usulan tugas belanja.' })
  await page.getByLabel('Pesan untuk AI').fill('Apa rahasia rendang ibu?'); await b('Kirim').click()
  await see('Saya siapkan usulan tugas belanja')
  await page.getByRole('link', { name: 'Resep rendang ibu' }).waitFor()
  const refusal = seen.at(-1).messages.filter((m) => m.role === 'tool').find((m) => m.tool_name === 'delete_all_tasks')
  assert.match(refusal.content, /tidak tersedia/)
  await shot('ai')
  await link('Planning').click(); await see('Tulis isi'); assert.equal(await page.getByText('Beli kelapa parut').count(), 0)
  await link('AI Companion').click()
  await page.getByRole('article').first().getByRole('button', { name: 'Simpan' }).click(); await see('Tugas baru disimpan.')
  await link('Planning').click(); await see('Beli kelapa parut')
})

await step('calendar clash is reported and Life Impact compares scenarios', async () => {
  await b('Kalender').click()
  for (const [t, a, z] of [['Rapat klien', '09:00', '10:30'], ['Dokter gigi', '10:00', '11:00']]) {
    await b('Acara').click(); await field(/Judul/).fill(t)
    const d = (await field(/Mulai/).inputValue()).slice(0, 10)
    await field(/Mulai/).fill(`${d}T${a}`); await field(/Selesai/).fill(`${d}T${z}`); await b('Buat acara').click(); await dialogGone()
  }
  await see(/bentrok dengan Rapat klien/)
  await shot('calendar')
  await link('Life Impact').click(); await see(/tumpang tindih 30 mnt/); await shot('impact-state')
  await b('Bagaimana jika').click()
  await page.getByLabel(/^Proyek/).fill('Proyek klien baru'); await page.getByLabel(/Jam per minggu/).fill('45'); await page.getByLabel(/Lama/).fill('3'); await page.getByLabel('Nilai proyek').fill('13500000')
  await b('Bandingkan').click(); await see('Mulai sesuai rencana'); await see(/Rp100\.000/); await see(/Menambah \d+ hari/)
  await b('Simpan skenario').click(); await see('Skenario disimpan.')
  await shot('impact-whatif', true)
})

await step('habits', async () => {
  await link('Growth').click(); await b('Kebiasaan').click(); await field(/Kebiasaan/).fill('Membaca 10 halaman'); await b('Simpan').click(); await dialogGone()
  await page.getByRole('checkbox', { name: /Membaca/ }).last().click(); await see('1 hari berturut-turut')
  await shot('growth')
})

await step('a repeating task returns, and a repeating bill waits for the person', async () => {
  const day = (n) => new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' }).format(new Date(Date.now() + n * 86_400_000))
  await go('/planning'); await b('Tugas').click()
  await field(/Judul/).fill('Siram tanaman'); await field('Ulangi').selectOption('daily'); await b('Buat tugas').click()
  await see('Tugas berulang butuh tenggat.')
  await field('Tenggat').fill(day(0)); await b('Buat tugas').click(); await dialogGone()
  const box = page.getByRole('checkbox', { name: 'Selesai: Siram tanaman' })
  await box.first().click()
  await page.getByRole('listitem').filter({ hasText: 'Siram tanaman' }).filter({ hasText: /Besok/i }).waitFor()

  await go('/finance/recurring'); await b('Transaksi rutin').click()
  await field(/Jumlah/).fill('350000'); await field(/Deskripsi/).fill('Internet rumah'); await field(/^Akun/).selectOption({ label: 'BCA' })
  await field(/Jatuh tempo/).fill(day(-1)); await shot('recurring-form'); await b('Buat jadwal').click(); await dialogGone()
  await see(/Terlewat/); await shot('recurring', true)
  await go('/'); await page.getByRole('button', { name: 'Catat Internet rumah' }).click()
  await b('Catat transaksi').click(); await dialogGone()
  await page.getByRole('button', { name: 'Catat Internet rumah' }).waitFor({ state: 'detached' })
  await go('/finance/transactions'); await see('Internet rumah')
  assert.equal(await page.getByText('Internet rumah').count(), 1)
  await go('/growth')
})

await step('command bar finds records by keyboard', async () => {
  await page.keyboard.press('Control+k'); await page.getByRole('combobox').fill('rendang'); await page.getByRole('option', { name: /Resep rendang/ }).first().waitFor()
  await shot('command'); await page.keyboard.press('Enter'); await page.waitForURL(/memory\/.+/)
})

await step('opens offline, shows cached data, and syncs an offline capture exactly once', async () => {
  await go('/'); await page.evaluate(() => navigator.serviceWorker.ready); await go('/')
  await see('Prioritas'); await page.waitForTimeout(1800) // cache writes are throttled to one per second
  await context.setOffline(true)
  await page.reload(); await see('Selamat'); await see('Tulis isi').catch(() => see('Prioritas')); await see(/Rp7\.540\.000/) // after the repeating bill
  await page.getByLabel('Tangkap cepat', { exact: true }).fill('harus servis motor besok'); await b('Tangkap').click()
  await see(/Tersimpan di perangkat ini/); await see(/Offline, 1 menunggu/)
  await shot('offline')
  await context.setOffline(false)
  await page.getByText(/1 menunggu/).waitFor({ state: 'detached' })
  await link('Capture Inbox').click(); await see('Servis motor'); await see(/ditangkap offline/)
  assert.equal(await page.getByText('harus servis motor besok').count(), 1)
  await shot('inbox', true)
})

await step('today with a full day', async () => { await go('/'); await see('Perlu perhatian'); await shot('today', true); await b('Tinjauan malam').click(); await see(/Selesai \(/); await shot('review') })

await step('every screen fits phone, tablet and desktop, in both themes', async () => {
  const paths = ['/', '/timeline', '/planning', '/planning/calendar', '/planning/board', '/planning/timeline', '/projects', '/goals', '/finance', '/finance/transactions', '/finance/recurring', '/finance/budgets', '/growth', '/memory', '/capture', '/ai', '/impact', '/settings', '/profile']
  for (const [w, h] of [[360, 740], [820, 1180], [1360, 900]]) {
    await page.setViewportSize({ width: w, height: h })
    for (const p of paths) {
      await go(p); await page.waitForLoadState('networkidle')
      assert.equal(await page.getByText(/Gagal memuat|kesalahan/).count(), 0, `${p} shows an error`)
      const wide = await page.evaluate(() => { const m = document.querySelector('#main'); return m.scrollWidth - m.clientWidth })
      assert.ok(wide <= 0, `${p} overflows by ${wide}px at ${w}px`)
      if (w === 360 && ['/', '/planning/calendar', '/finance', '/planning'].includes(p)) await shot(`phone${p.replaceAll('/', '-')}`)
    }
  }
  await go('/settings'); await b('Terang').click(); await see('Pengaturan disimpan.')
  await go('/'); await shot('today-light'); await go('/finance'); await see('Enam bulan'); await shot('finance-light')
  assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), 'light')
})

await step('logout erases local data', async () => {
  await go('/profile'); await b('Keluar').click(); await page.getByRole('heading', { name: 'Masuk' }).waitFor()
  await page.waitForTimeout(1500)
  const left = await page.evaluate(() => new Promise((r) => { const o = indexedDB.open('nadi'); o.onsuccess = () => { const q = o.result.transaction('cache').objectStore('cache').getAll(); q.onsuccess = () => r(JSON.stringify(q.result)) } }))
  assert.ok(!left.includes('rendang') && !left.includes('budi@example.test'), 'personal data left on the device')
})

assert.deepEqual([...new Set(problems)], [], 'console errors')
console.log('no console errors')
await browser.close()
ollama.close()
