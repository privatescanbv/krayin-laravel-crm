import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

describe('chat zonder bestanden', () => {
  it('biedt geen bestandskiezer meer aan in de chat', () => {
    const bron = readFileSync(
      join(dirname(fileURLToPath(import.meta.url)), 'BerichtMediaBalk.tsx'),
      'utf8',
    )
    expect(bron).not.toMatch(/>\s*Bestand\s*</)
    expect(bron).not.toContain('type="file"')
    expect(bron).not.toContain('name="attach"')
    expect(bron).toContain('Spraakmemo')
    expect(bron).toContain('Emoticon')
  })
})
