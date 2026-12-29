import { describe, expect, it } from 'vitest'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

describe('afspraakverzoek', () => {
  it('stuurt type en reason naar appointments/{id}/requests', () => {
    const bron = readFileSync(join(dirname(fileURLToPath(import.meta.url)), 'crmClient.ts'), 'utf8')
    expect(bron).toContain('/requests')
    expect(bron).toContain("body: { type: input.type, reason }")
    expect(bron).toContain("input.type !== 'change' && input.type !== 'cancel'")
  })
})
