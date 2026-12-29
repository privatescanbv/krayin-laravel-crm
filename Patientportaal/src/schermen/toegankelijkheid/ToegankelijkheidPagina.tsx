import { useEffect } from 'react'
import { useNavigate } from 'react-router-dom'
import { A11Y_OPEN_EVENT } from '@/ontwerp/ToegankelijkheidModal'

/** Oude URL opent het venster op het overzicht. */
export function ToegankelijkheidPagina() {
  const navigate = useNavigate()

  useEffect(() => {
    window.dispatchEvent(new Event(A11Y_OPEN_EVENT))
    navigate('/', { replace: true })
  }, [navigate])

  return null
}
