/**
 * S-21: deelvoorstel van een medewerker.
 * Goedkeuren opent eerst de controle; tegenhouden deelt niets.
 */

import { Link } from 'react-router-dom'

export function DeelVoorstelPagina() {

  return (
    <div>
      <h1 className="pagina-titel">Voorstel documenten delen</h1>
      <div className="panel">
        <p>
          Er staat nu geen deelvoorstel klaar. Zonder uw akkoord wordt er geen link gemaakt.
        </p>
        <p>
          <Link to="/bestanden">Terug</Link>
        </p>
      </div>
    </div>
  )
}
