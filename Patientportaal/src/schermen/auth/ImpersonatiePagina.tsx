/**
 * AUTH-011: route gereserveerd. Accepteert nog geen token tot API-documentatie.
 */

export function ImpersonatiePagina() {
  return (
    <div className="auth-scherm">
      <div className="auth-kaart">
        <h1 className="pagina-titel">Impersonatie</h1>
        <p>
          Deze route is gereserveerd voor bevoegde CRM-medewerkers. Er wordt momenteel geen token
          geaccepteerd. Impersonatie gebruikt nooit het account van een gemachtigde.
        </p>
      </div>
    </div>
  )
}
