/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_AUTH_MODE: 'mock' | 'keycloak'
  readonly VITE_KEYCLOAK_URL: string
  readonly VITE_KEYCLOAK_REALM: string
  readonly VITE_KEYCLOAK_CLIENT_ID: string
  readonly VITE_CRM_API_URL: string
  readonly VITE_PORTAL_URL?: string
  readonly VITE_SESSION_TIMEOUT_MINUTES: string
  readonly VITE_SESSION_WARNING_MINUTES: string
  readonly VITE_DEMO_OMGEVING?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
