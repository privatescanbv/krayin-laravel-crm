import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  ApiFout,
  apiDownload,
  apiRequest,
  leesApiVerbinding,
  metUiAbort,
  resetHttpClientVoorTests,
} from './httpClient'
import { GEEN_TOEGANG_MELDING } from '@/beveiliging/fouten'

describe('ApiFout', () => {
  it('geeft dezelfde veilige melding voor 403 en 404', () => {
    const f403 = new ApiFout(403, 'geen-toegang', GEEN_TOEGANG_MELDING)
    const f404 = new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    expect(f403.message).toBe(f404.message)
    expect(f403.message).toBe(GEEN_TOEGANG_MELDING)
  })
})

describe('apiRequest', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetHttpClientVoorTests()
  })

  it('deelt twee gelijke leesverzoeken zodat er maar één fetch nodig is', async () => {
    let hervat: ((waarde: Response) => void) | undefined
    const fetchMock = vi.fn((url: string) => {
      if (!String(url).includes('/documents')) {
        return Promise.resolve(new Response('{}', { status: 200 }))
      }
      return new Promise<Response>((resolve) => {
        hervat = resolve
      })
    })
    vi.stubGlobal('fetch', fetchMock)

    const eerste = apiRequest<{ data: unknown[] }>('/api/patient/voorbeeld/documents')
    const tweede = apiRequest<{ data: unknown[] }>('/api/patient/voorbeeld/documents')
    await vi.waitFor(() => {
      expect(fetchMock.mock.calls.some((call) => String(call[0]).includes('/documents'))).toBe(true)
      expect(hervat).toBeTypeOf('function')
    })
    hervat?.(
      new Response(JSON.stringify({ data: [] }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    )
    await expect(eerste).resolves.toEqual({ data: [] })
    await expect(tweede).resolves.toEqual({ data: [] })
    expect(fetchMock.mock.calls.filter((call) => String(call[0]).includes('/documents'))).toHaveLength(1)
  })

  it('probeert een leesverzoek opnieuw na HTTP 429', async () => {
    vi.useFakeTimers()
    const responses = [
      new Response('{}', { status: 429 }),
      new Response(JSON.stringify({ data: [] }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    ]
    const fetchMock = vi.fn(async () => {
      const volgende = responses.shift()
      if (!volgende) throw new Error('onverwachte extra fetch')
      return volgende
    })
    vi.stubGlobal('fetch', fetchMock)

    const belofte = apiRequest<{ data: unknown[] }>('/api/patient/voorbeeld/documents')
    await vi.runAllTimersAsync()
    const res = await belofte
    expect(res.data).toEqual([])
    expect(responses).toHaveLength(0)
    vi.useRealTimers()
  })

  it('zet de verbinding op verbonden na een antwoord van de live API', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(JSON.stringify({ ok: true }), { status: 200 })),
    )
    await apiRequest('/api/patient/voorbeeld/counters')
    expect(leesApiVerbinding()).toBe('verbonden')
  })

  it('zet de verbinding op niet verbonden als de live API niet bereikbaar is', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => {
        throw new TypeError('Failed to fetch')
      }),
    )
    await expect(apiRequest('/api/patient/voorbeeld/counters')).rejects.toBeInstanceOf(ApiFout)
    expect(leesApiVerbinding()).toBe('niet-verbonden')
  })
})

describe('metUiAbort', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetHttpClientVoorTests()
  })

  it('laat een volgend verzoek niet achter een afgebroken Strict Mode-signaal hangen', async () => {
    const eerste = new AbortController()
    const tweede = new AbortController()
    let hervatEerste: (() => void) | undefined
    const eersteKlaar = new Promise<void>((resolve) => {
      hervatEerste = resolve
    })

    const eersteWerk = metUiAbort(eerste.signal, () => eersteKlaar)
    eerste.abort()
    const tweedeWerk = metUiAbort(tweede.signal, async () => 'klaar')
    hervatEerste?.()
    await eersteWerk
    await expect(tweedeWerk).resolves.toBe('klaar')

    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(JSON.stringify({ ok: true }), { status: 200 })),
    )
    await expect(apiRequest<{ ok: boolean }>('/api/patient/voorbeeld/naw')).resolves.toEqual({
      ok: true,
    })
  })
})

describe('apiDownload', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetHttpClientVoorTests()
  })

  it('probeert een download opnieuw na HTTP 429', async () => {
    vi.useFakeTimers()
    const responses = [
      new Response('later', { status: 429 }),
      new Response('bestand', {
        status: 200,
        headers: { 'Content-Type': 'text/plain' },
      }),
    ]
    const fetchMock = vi.fn(async () => {
      const volgende = responses.shift()
      if (!volgende) throw new Error('onverwachte extra fetch')
      return volgende
    })
    vi.stubGlobal('fetch', fetchMock)

    const belofte = apiDownload('/api/patient/voorbeeld/documents/35/download')
    await vi.runAllTimersAsync()
    const blob = await belofte
    expect(await blob.text()).toBe('bestand')
    expect(responses).toHaveLength(0)
    vi.useRealTimers()
  })

  it('geeft een eigen melding bij HTTP 409', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(JSON.stringify({ message: 'verouderd' }), { status: 409 })),
    )
    await expect(apiRequest('/api/patient/me/info-cards/12/read')).rejects.toMatchObject({
      status: 409,
      code: 'conflict',
    })
  })
})
