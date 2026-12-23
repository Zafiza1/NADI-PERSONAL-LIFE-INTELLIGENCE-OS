import { QueryCache, QueryClient, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { PersistedClient, Persister } from '@tanstack/react-query-persist-client'
import { ApiError, request, type Reply } from './api'
import { localDb } from './db'

export const queryClient: QueryClient = new QueryClient({
  queryCache: new QueryCache({
    // The session ended: drop the cached profile so the router shows the login screen.
    onError: (e) => { if (e instanceof ApiError && e.status === 401) queryClient.setQueryData(['api', 'auth/me'], null) },
  }),
  defaultOptions: {
    queries: {
      staleTime: 15_000,
      gcTime: 7 * 86_400_000,
      retry: (n, e) => n < 2 && e instanceof ApiError && (e.status === 0 || e.status >= 500) && e.code !== 'AI_UNAVAILABLE',
    },
    mutations: { networkMode: 'always' },
  },
})

/** Reads one API path. The path is the cache key, so identical reads are shared. */
export function useApi<T>(path: string, options: { enabled?: boolean; keep?: boolean } = {}) {
  return useQuery({
    queryKey: ['api', path],
    queryFn: async () => request<T>('GET', path),
    select: (r: Reply<T> | null) => (r === null ? null : r.data) as T, // null marks a signed-out session
    enabled: options.enabled,
    placeholderData: options.keep ? (prev) => prev : undefined,
  })
}

export function useApiPage<T>(path: string) {
  return useQuery({ queryKey: ['api', path], queryFn: async () => request<T[]>('GET', path), placeholderData: (prev) => prev })
}

export interface Write { method: 'POST' | 'PATCH' | 'PUT' | 'DELETE'; path: string; body?: unknown; headers?: Record<string, string> }

/**
 * Any write refreshes every visible read. In NADI one record feeds many views (a transaction moves a
 * balance, a budget, a goal, the dashboard), so refetching what is on screen beats tracking who depends on whom.
 */
export function useWrite<T = unknown>() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: async (w: Write) => (await request<T>(w.method, w.path, w.body, w.headers)),
    onSuccess: () => client.invalidateQueries({ queryKey: ['api'] }),
  })
}

/** Keeps the last seen data in IndexedDB so the app opens offline. Erased on logout. */
export const persister: Persister = {
  persistClient: async (c: PersistedClient) => { await (await localDb()).put('cache', c, 'queries') },
  restoreClient: async () => (await localDb()).get('cache', 'queries') as Promise<PersistedClient | undefined>,
  removeClient: async () => { await (await localDb()).delete('cache', 'queries') },
}
