import { describe, expect, it } from 'vitest'
import { PDFDocument } from 'pdf-lib'
import {
  isVragenlijstBestand,
  maakVragenlijstPdf,
  merkVoorOnderzoek,
  toonDocumentWaarde,
  vragenlijstPdfBestandsnaam,
} from './vragenlijstPdf'
import { moetVragenlijstPdfMaken } from './vragenlijstDownload'

const TEKST = [
  'Gezondheidsvragenlijst',
  '',
  'Persoonsgegevens',
  'Aanhef: Dhr.',
  'Geboortedatum: 1990-07-20',
  '',
  'Toestemming',
  'Ik heb alle vragen naar waarheid ingevuld?: ja',
  'Handtekening: getekend',
].join('\n')

describe('vragenlijst-pdf', () => {
  it('kiest het merk van het onderzoek', () => {
    expect(merkVoorOnderzoek(['Privatescan MRI'])).toBe('privatescan')
    expect(merkVoorOnderzoek(['Herniapoli PTED'])).toBe('herniapoli')
    expect(merkVoorOnderzoek(['Order Test'])).toBeUndefined()
  })

  it('maakt een PDF-bestandsnaam', () => {
    expect(vragenlijstPdfBestandsnaam('Gezondheidsvragenlijst')).toBe('Gezondheidsvragenlijst.pdf')
  })

  it('zet datums en ja/nee om voor de PDF', () => {
    expect(toonDocumentWaarde('1990-07-20')).toBe('20-07-1990')
    expect(toonDocumentWaarde('ja')).toBe('Ja')
  })

  it('herkent een vragenlijst die als PDF gedownload moet worden', () => {
    expect(isVragenlijstBestand({ titel: 'Gezondheidsvragenlijst', categorie: 'algemeen' })).toBe(true)
    expect(
      moetVragenlijstPdfMaken(
        {
          id: '1',
          titel: 'Gezondheidsvragenlijst',
          type: 'Algemeen',
          categorie: 'algemeen',
          datum: '2026-12-27T22:34:00',
          downloadbaar: true,
          mimeType: 'text/plain',
          bestandsnaam: 'Gezondheidsvragenlijst',
        },
        'text/plain',
      ),
    ).toBe(true)
    expect(isVragenlijstBestand({ titel: 'Uitslag', categorie: 'algemeen' })).toBe(false)
  })

  it('bouwt een PDF met voorblad en inhoudspagina', async () => {
    const bytes = await maakVragenlijstPdf({
      titel: 'Gezondheidsvragenlijst',
      tekst: TEKST,
      datum: '2026-12-27T22:34:00',
      trajectLabel: 'Privatescan',
      merk: 'privatescan',
    })
    expect(String.fromCharCode(...bytes.slice(0, 4))).toBe('%PDF')
    const pdf = await PDFDocument.load(bytes)
    expect(pdf.getPageCount()).toBeGreaterThanOrEqual(2)
    expect(pdf.getTitle()).toBe('Gezondheidsvragenlijst')
    expect(pdf.getAuthor()).toBe('Privatescan')
  })

  it('zet Herniapoli als auteur bij een hernia-onderzoek', async () => {
    const bytes = await maakVragenlijstPdf({
      titel: 'Anamnese',
      tekst: 'Anamnese\nKlachten\nPijn: ja',
      merk: 'herniapoli',
    })
    const pdf = await PDFDocument.load(bytes)
    expect(pdf.getAuthor()).toBe('Herniapoli')
    expect(pdf.getPageCount()).toBeGreaterThanOrEqual(2)
  })
})
