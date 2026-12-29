/**
 * S-22 MRI-viewer-poort (B-09 open).
 * Toont geen verzonnen series of slices.
 */

import { Link, useParams } from 'react-router-dom'
import { useEffect, useState } from 'react'
import { krijgCrm } from '@/api'
import { Icon } from '@/ontwerp/Icon'

export function MriViewerPagina() {
  const { id = '' } = useParams()
  const crm = krijgCrm()
  const [toegestaan, setToegestaan] = useState(false)

  useEffect(() => {
    let actief = true
    void crm
      .haalDocument(id)
      .then(() => {
        if (!actief) return
        setToegestaan(true)
        void crm.registreerAudit({
          actie: 'mri-inzage',
          objectType: 'mri',
          objectId: id,
          uitkomst: 'ok',
        })
      })
      .catch(() => {
        if (actief) setToegestaan(false)
      })
    return () => {
      actief = false
    }
  }, [crm, id])

  if (!toegestaan) {
    return (
      <div>
        <p style={{ marginBottom: 12 }}>
          <Link className="link-pijl" to="/bestanden" style={{ color: '#8b96ad' }}>
            ← Terug naar bestanden
          </Link>
        </p>
        <h1 className="pagina-titel pagina-titel--sm">MRI-beelden</h1>
        <p className="pagina-lead">Dit onderdeel is niet beschikbaar.</p>
      </div>
    )
  }

  return (
    <div>
      <p style={{ marginBottom: 12 }}>
        <Link className="link-pijl" to="/bestanden" style={{ color: '#8b96ad' }}>
          ← Terug naar bestanden
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">MRI-beelden</h1>
      <p className="pagina-lead">
        Beeldseries zijn hier nog niet beschikbaar. Er worden geen voorbeeldseries getoond.
      </p>
      <p>
        <Icon name="eye" size={16} /> Alleen inzage wanneer de viewer is gekoppeld.
      </p>
    </div>
  )
}
