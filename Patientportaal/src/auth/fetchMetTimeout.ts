/**
 * Fetch met harde timeout, zodat auth- en API-calls niet eindeloos blijven hangen.
 */

export async function fetchMetTimeout(
  input: RequestInfo | URL,
  init: RequestInit = {},
  timeoutMs = 10_000,
): Promise<Response> {
  const controller = new AbortController()
  const bestaand = init.signal
  if (bestaand?.aborted) {
    controller.abort(bestaand.reason)
  } else if (bestaand) {
    bestaand.addEventListener('abort', () => controller.abort(bestaand.reason), {
      once: true,
    })
  }

  const timer = setTimeout(() => {
    controller.abort(new DOMException('Timeout', 'AbortError'))
  }, timeoutMs)

  try {
    return await fetch(input, { ...init, signal: controller.signal })
  } finally {
    clearTimeout(timer)
  }
}
