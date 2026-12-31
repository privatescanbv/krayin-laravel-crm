/**
 * Externe pagina zonder account.
 * De linktoken blijft in het geheugen. De code geldt 10 minuten, daarna 30 minuten toegang.
 */

import { useEffect, useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import type { DocumentItem } from '@/api/types'

let gedeeldTokenGeheugen = ''

export function ExternGedeeldPagina() {
  const { token = '' } = useParams()
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const crm = krijgCrm()
  const uitUrl = token || params.get('token')?.trim() || ''
  if (uitUrl) gedeeldTokenGeheugen = uitUrl
  const actiefToken = gedeeldTokenGeheugen
  const [stap, setStap] = useState<'code' | 'documenten' | 'fout'>('code')
  const [code, setCode] = useState('')
  const [fout, setFout] = useState('')
  const [documenten, setDocumenten] = useState<DocumentItem[]>([])
  const [bezig, setBezig] = useState(false)

  useEffect(() => {
    document.title = 'Gedeelde documenten'
    if (!uitUrl) return
    navigate('/gedeeld', { replace: true })
  }, [uitUrl, navigate])

  useEffect(() => {
    if (!actiefToken) return
    void crm.vraagDeelcode(actiefToken).catch(() => undefined)
  }, [actiefToken, crm])

  async function controleer() {
    setBezig(true)
    setFout('')
    try {
      await crm.controleerDeelcode(actiefToken, code.trim())
      const lijst = await crm.haalGedeeldeDocumentenExtern(actiefToken)
      setDocumenten(lijst)
      setStap('documenten')
    } catch (err) {
      setFout(err instanceof ApiFout ? 'De code is onjuist, al gebruikt of verlopen.' : 'De link is niet beschikbaar.')
    } finally {
      setBezig(false)
    }
  }

  async function openBestand(id: string, soort: 'view' | 'download', naam: string) {
    const blob = await crm.downloadGedeeldDocument(id, soort)
    const url = URL.createObjectURL(blob)
    if (soort === 'view') {
      window.open(url, '_blank', 'noopener')
    } else {
      const a = document.createElement('a')
      a.href = url
      a.download = naam
      a.click()
    }
    window.setTimeout(() => URL.revokeObjectURL(url), 1500)
  }

  if (!actiefToken || stap === 'fout') {
    return (
      <div className="status-scherm">
        <div className="panel u-max-w-md">
          <h1 className="pagina-titel">Niet beschikbaar</h1>
          <p>Deze link is niet beschikbaar. Neem contact op met de afzender voor een nieuwe link.</p>
        </div>
      </div>
    )
  }

  if (stap === 'code') {
    return (
      <div className="status-scherm">
        <div className="panel u-max-w-md">
          <h1 className="pagina-titel">Gedeelde documenten</h1>
          <p>Als deze link geldig is, is er een code gestuurd naar het e-mailadres waarmee is gedeeld.</p>
          <div className="veld">
            <label htmlFor="deel-code">Code</label>
            <input id="deel-code" inputMode="numeric" value={code} onChange={(e) => setCode(e.target.value)} />
          </div>
          {fout ? <p className="veld__fout">{fout}</p> : null}
          <button type="button" className="btn btn--primair" disabled={bezig || code.trim().length < 4} onClick={() => void controleer()}>
            Code controleren
          </button>
        </div>
      </div>
    )
  }

  return (
    <div className="status-scherm">
      <div className="panel u-max-w-xl">
        <h1 className="pagina-titel">Gedeelde documenten</h1>
        <ul className="lijst-kaarten">
          {documenten.map((doc) => (
            <li key={doc.id} className="panel">
              <strong>{doc.titel}</strong>
              <div className="u-gap-acties">
                <button type="button" className="btn btn--ghost btn--sm" onClick={() => void openBestand(doc.id, 'view', doc.bestandsnaam || doc.titel)}>
                  Bekijken
                </button>
                <button type="button" className="btn btn--primair btn--sm" onClick={() => void openBestand(doc.id, 'download', doc.bestandsnaam || doc.titel)}>
                  Downloaden
                </button>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </div>
  )
}
