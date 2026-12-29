import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import '@fontsource/geist/400.css'
import '@fontsource/geist/500.css'
import '@fontsource/geist/600.css'
import '@fontsource/geist/700.css'
import '@fontsource/saira/400.css'
import '@fontsource/saira/500.css'
import '@fontsource/saira/600.css'
import '@fontsource/saira/700.css'
import '@fontsource/mulish/300.css'
import '@fontsource/mulish/700.css'
import '@/ontwerp/tokens.css'
import '@/ontwerp/basis.css'
import '@/ontwerp/componenten.css'
import '@/ontwerp/design-1op1.css'
import '@/ontwerp/schil.css'
import '@/ontwerp/toast.css'
import App from './App'

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
