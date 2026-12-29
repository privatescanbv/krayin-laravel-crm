export function LaadIndicator() {
  return (
    <div className="laad-indicator" role="status" aria-live="polite">
      <span className="laad-indicator__ring" aria-hidden />
      <span className="laad-indicator__logos" aria-hidden>
        <img
          className="laad-indicator__logo laad-indicator__logo--ps"
          src="/merken/privatescan-logo.png"
          alt=""
        />
        <img
          className="laad-indicator__logo laad-indicator__logo--hp"
          src="/merken/herniapoli-logo.svg"
          alt=""
        />
      </span>
      <span className="sr-only">Bezig met laden…</span>
    </div>
  )
}
