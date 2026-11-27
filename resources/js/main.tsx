import { createRoot } from 'react-dom/client'
import { AppRoot } from './app/AppRoot'
import '../css/app.css'

const root = document.getElementById('root')!
createRoot(root).render(<AppRoot pageNotFound={root.hasAttribute('data-page-not-found')} />)
