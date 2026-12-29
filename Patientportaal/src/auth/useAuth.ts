/**
 * useAuth in een apart bestand zodat Vite Fast Refresh AuthProvider niet invalideert.
 */

import { useContext } from 'react'
import { AuthContext, type AuthContextWaarde } from './authTypes'

export function useAuth(): AuthContextWaarde {
  const ctx = useContext(AuthContext)
  if (!ctx) {
    throw new Error('useAuth moet binnen AuthProvider gebruikt worden')
  }
  return ctx
}
