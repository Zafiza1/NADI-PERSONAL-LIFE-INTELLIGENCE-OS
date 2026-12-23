export class ApiError extends Error {
  status: number
  code: string
  details: Record<string, string[]>
  current?: unknown

  constructor(status: number, body?: { code?: string; message?: string; details?: Record<string, string[]>; current?: unknown }) {
    super(body?.message ?? 'Server tidak dapat dihubungi.')
    this.status = status
    this.code = body?.code ?? 'NETWORK'
    this.details = body?.details ?? {}
    this.current = body?.current
  }
}

export interface Reply<T> { data: T; meta: Record<string, unknown> }

const cookie = (name: string) =>
  decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(`${name}=`))?.slice(name.length + 1) ?? '')

const freshCsrf = () => fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })

async function send(method: string, path: string, body?: unknown, headers?: Record<string, string>): Promise<Response> {
  try {
    if (method !== 'GET' && !cookie('XSRF-TOKEN')) await freshCsrf()
    return await fetch(`/api/v1/${path}`, {
      method,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN'), ...headers },
      body: body === undefined ? undefined : JSON.stringify(body),
    })
  } catch {
    throw new ApiError(0)
  }
}

export async function request<T>(method: string, path: string, body?: unknown, headers?: Record<string, string>): Promise<Reply<T>> {
  let res = await send(method, path, body, headers)
  if (res.status === 419) {
    await freshCsrf().catch(() => undefined)
    res = await send(method, path, body, headers)
  }
  if (res.status === 204) return { data: null as T, meta: {} }
  const json = await res.json().catch(() => null)
  if (!res.ok) throw new ApiError(res.status, json?.error)
  if (!json) throw new ApiError(0) // e.g. a captive portal answering with HTML
  return { data: json.data, meta: json.meta ?? {} }
}
