import { Link } from 'react-router-dom'
import { useTaal } from '@/i18n/taalContext'

export function UitgelogdPagina() {
  const { t } = useTaal()
  return (
    <div className="auth-scherm">
      <div className="auth-kaart">
        <h1 className="pagina-titel">{t.uitloggen.paginaTitel}</h1>
        <p className="pagina-lead">{t.uitloggen.paginaLead}</p>
        <div className="auth-kaart__acties">
          <Link className="btn btn--primair btn--pill" to="/auth/inloggen">
            {t.uitloggen.opnieuw}
          </Link>
        </div>
      </div>
    </div>
  )
}
