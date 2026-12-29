import { createContext } from 'react'

export type TweedeFactorStatus = 'niet-nodig' | 'wachtend' | 'geverifieerd'

export interface AuthGebruiker {
  id: string
  weergaveNaam: string
  email: string
  initialen: string
  rollen: string[]
}

export interface AuthContextWaarde {
  gereed: boolean
  ingelogd: boolean
  gebruiker: AuthGebruiker | null
  tweedeFactor: TweedeFactorStatus
  isMedewerkerImpersonatie: boolean
  login: (
    redirectPad?: string,
    credentials?: { email: string; wachtwoord: string },
  ) => Promise<void>
  logout: () => Promise<void>
  sessieVerlopen: boolean
  beeindigVerlopenSessie: () => Promise<void>
  naarInloggen: () => void
  verifieerTweedeFactor: (code: string) => Promise<boolean>
  verzendTweedeFactorCode: (opnieuw?: boolean) => Promise<boolean>
  accessToken: () => string | null
}

export const AuthContext = createContext<AuthContextWaarde | null>(null)
