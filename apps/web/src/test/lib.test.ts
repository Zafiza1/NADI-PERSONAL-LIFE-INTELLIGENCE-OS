import { beforeEach, describe, expect, it, vi } from 'vitest'
import { eraseLocalData, localDb } from '../lib/db'
import { addDays, day, localInput, money, parseMoney, prefs } from '../lib/format'
import { enqueueCapture, flushOutbox, useOutbox } from '../lib/outbox'
import { mockApi } from './helpers'

describe('money', () => {
  it('formats rupiah', () => expect(money(1250000)).toBe('Rp1.250.000'))
  it('parses text to integer minor units', () => {
    prefs.exponents = { IDR: 0, USD: 2 }
    expect(parseMoney('1.250.000', 'IDR')).toBe(1250000)
    expect(parseMoney('Rp 25.000', 'IDR')).toBe(25000)
    expect(parseMoney('1.234,5', 'USD')).toBe(123450)
    expect(parseMoney('0,29', 'USD')).toBe(29)
    expect(parseMoney('', 'IDR')).toBeNull()
    expect(parseMoney('-500', 'IDR')).toBe(-500)
  })
})

describe('dates', () => {
  it('keeps calendar dates intact and shows instants in the user timezone', () => {
    expect(day('2026-06-01')).toBe('1 Jun')
    expect(addDays('2026-02-28', 1)).toBe('2026-03-01')
    expect(localInput('2026-06-10T18:00:00Z')).toBe('2026-06-11T01:00')
  })
})

describe('outbox', () => {
  beforeEach(eraseLocalData)
  const count = async () => (await localDb()).count('outbox')

  it('keeps a capture when the server is unreachable, then sends it once with the same key', async () => {
    vi.stubGlobal('fetch', async () => { throw new TypeError('offline') })
    const key = await enqueueCapture('u1', 'beli susu')
    await flushOutbox('u1')
    expect(await count()).toBe(1)

    const calls = mockApi({ 'POST sync': (b) => ({ data: b.operations.map((o: { key: string }) => ({ key: o.key, status: 'done', id: 'c1' })) }) })
    const [first] = await Promise.all([flushOutbox('u1'), flushOutbox('u1')])
    expect(first.get(key)).toBe('c1')
    expect(await count()).toBe(0)
    const sent = calls.filter((c) => c.key === 'POST sync')
    expect(sent).toHaveLength(1)
    expect(sent[0].body.operations[0]).toMatchObject({ key, payload: { content: 'beli susu' } })
  })

  it('shows entries the server refuses instead of dropping them, and leaves temporary failures queued', async () => {
    const a = await enqueueCapture('u1', 'a')
    await enqueueCapture('u1', 'b')
    mockApi({ 'POST sync': (b) => ({ data: b.operations.map((o: { key: string }) => ({ key: o.key, status: 'failed', retryable: o.key !== a, error: 'Isi salah' })) }) })
    await flushOutbox('u1')
    expect(useOutbox.getState().items.map((i) => i.status).sort()).toEqual(['failed', 'pending'])
  })

  it('never sends entries of another user', async () => {
    await enqueueCapture('u1', 'rahasia')
    const calls = mockApi({})
    await flushOutbox('u2')
    expect(calls).toHaveLength(0)
  })
})
