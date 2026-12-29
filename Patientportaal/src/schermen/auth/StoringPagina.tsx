/**
 * Productie met mock-auth toont deze pagina in plaats van het portaal.
 */

export function StoringPagina() {
  return (
    <div className="auth-scherm">
      <div className="auth-kaart">
        <h1 className="pagina-titel">Portaal tijdelijk niet beschikbaar</h1>
        <p>
          De authenticatieconfiguratie is ongeldig. Neem contact op met de beheerder. Er wordt
          geen patiëntinhoud getoond.
        </p>
      </div>
    </div>
  )
}
