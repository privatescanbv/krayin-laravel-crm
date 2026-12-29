declare module './server/authSessieMiddleware.mjs' {
  import type { IncomingMessage, ServerResponse } from 'node:http'
  import type { Connect } from 'vite'

  export function handelAuthSessie(
    req: IncomingMessage,
    res: ServerResponse,
    env?: Record<string, string | undefined>,
  ): Promise<boolean>

  export function maakAuthSessieViteMiddleware(
    env: Record<string, string | undefined>,
  ): Connect.NextHandleFunction
}

declare module '../server/authSessieMiddleware.mjs' {
  import type { IncomingMessage, ServerResponse } from 'node:http'
  import type { Connect } from 'vite'

  export function handelAuthSessie(
    req: IncomingMessage,
    res: ServerResponse,
    env?: Record<string, string | undefined>,
  ): Promise<boolean>

  export function maakAuthSessieViteMiddleware(
    env: Record<string, string | undefined>,
  ): Connect.NextHandleFunction
}
