import { afterEach, describe, expect, it, vi } from 'vitest'
import { fetchMetTimeout } from './fetchMetTimeout'

describe('fetchMetTimeout', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  it('geeft een response terug binnen de timeout', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response('ok', { status: 200 })),
    )
    const response = await fetchMetTimeout('/x', {}, 1_000)
    expect(response.status).toBe(200)
  })

  it('breekt af bij timeout', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(
        (_url: RequestInfo | URL, init?: RequestInit) =>
          new Promise<Response>((_resolve, reject) => {
            const onAbort = () => {
              reject(new DOMException('Timeout', 'AbortError'))
            }
            if (init?.signal?.aborted) {
              onAbort()
              return
            }
            init?.signal?.addEventListener('abort', onAbort, { once: true })
          }),
      ),
    )

    await expect(fetchMetTimeout('/x', {}, 20)).rejects.toMatchObject({
      name: 'AbortError',
    })
  })
})
