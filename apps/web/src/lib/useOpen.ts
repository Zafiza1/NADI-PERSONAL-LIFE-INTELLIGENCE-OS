import { useSearchParams } from 'react-router'

/** Keeps the opened record in the URL, so links from anywhere land on it and Back closes it. */
export function useOpen() {
  const [params, setParams] = useSearchParams()
  const set = (id: string | null) => setParams((p) => { if (id) p.set('open', id); else p.delete('open'); return p }, { replace: id === null })
  return { id: params.get('open'), open: (id: string) => set(id), close: () => set(null) }
}
