import type { Vertalingen } from '@/i18n'

export type AuthFoutCode = keyof Vertalingen['auth']

export class AuthFout extends Error {
  constructor(public readonly code: AuthFoutCode) {
    super(code)
    this.name = 'AuthFout'
  }
}
