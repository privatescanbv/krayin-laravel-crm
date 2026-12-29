/**
 * CRM-adapter: altijd de echte CRM-client.
 */

import { crmClient, wisCrmClientCaches } from './crmClient'
import type { CrmPoorten } from './poorten'

export function krijgCrm(): CrmPoorten {
  return crmClient
}

export { wisCrmClientCaches }
export type { CrmPoorten } from './poorten'
