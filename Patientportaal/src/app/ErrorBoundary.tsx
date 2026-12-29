/**
 * Foutgrens: toont nooit stacktraces of responsebodies aan de gebruiker.
 */

import { Component, type ErrorInfo, type ReactNode } from 'react'
import { VEILIGE_FOUTMELDING, logVeiligeFout } from '@/beveiliging/fouten'
import { leesVertalingen } from '@/i18n'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'
import { Icon } from '@/ontwerp/Icon'

interface Props {
  children: ReactNode
}

interface State {
  heeftFout: boolean
}

export class ErrorBoundary extends Component<Props, State> {
  state: State = { heeftFout: false }

  static getDerivedStateFromError(): State {
    return { heeftFout: true }
  }

  componentDidCatch(_error: Error, _info: ErrorInfo): void {
    logVeiligeFout('error-boundary', 'render')
  }

  render() {
    if (this.state.heeftFout) {
      const t = leesVertalingen()
      return (
        <div className="status-scherm" role="alert">
          <div className="kaart status-melding">
            <span className="status-melding__icoon" aria-hidden>
              <Icon name="alert" size={22} />
            </span>
            <h1 className="pagina-titel">{t.meldingen.storing}</h1>
            <p>{vertaalBekendeMelding(VEILIGE_FOUTMELDING, t)}</p>
            <button
              type="button"
              className="btn btn--primair"
              onClick={() => this.setState({ heeftFout: false })}
            >
              {t.meldingen.opnieuwProberen}
            </button>
          </div>
        </div>
      )
    }
    return this.props.children
  }
}
