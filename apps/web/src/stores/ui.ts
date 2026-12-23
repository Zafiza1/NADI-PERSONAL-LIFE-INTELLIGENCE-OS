import { create } from 'zustand'

interface Toast { id: number; text: string; tone: 'ok' | 'error' }
interface Ui {
  sidebar: boolean; aiPanel: boolean; command: boolean; capture: boolean; toasts: Toast[]
  set: (s: Partial<Pick<Ui, 'sidebar' | 'aiPanel' | 'command' | 'capture'>>) => void
  toast: (text: string, tone?: Toast['tone']) => void
}

const stored = (k: string, fallback: boolean) => (localStorage.getItem(k) ?? String(fallback)) === 'true'
let next = 1

export const useUi = create<Ui>((set) => ({
  sidebar: stored('nadi.sidebar', true), aiPanel: stored('nadi.aiPanel', false), command: false, capture: false, toasts: [],
  set: (s) => {
    if (s.sidebar !== undefined) localStorage.setItem('nadi.sidebar', String(s.sidebar))
    if (s.aiPanel !== undefined) localStorage.setItem('nadi.aiPanel', String(s.aiPanel))
    set(s)
  },
  toast: (text, tone = 'ok') => {
    const id = next++
    set((s) => ({ toasts: [...s.toasts, { id, text, tone }].slice(-2) }))
    setTimeout(() => set((s) => ({ toasts: s.toasts.filter((t) => t.id !== id) })), tone === 'error' ? 7000 : 3500)
  },
}))
export const toast = (text: string, tone?: Toast['tone']) => useUi.getState().toast(text, tone)
export const toastError = (e: unknown) => toast(e instanceof Error ? e.message : 'Terjadi kesalahan.', 'error')
