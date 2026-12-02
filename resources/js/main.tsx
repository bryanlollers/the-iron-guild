import { createRoot } from 'react-dom/client'
import { AppRoot } from './app/AppRoot'
import '../css/app.css'

const root = document.getElementById('root')
if (!root) throw new Error('The page is missing its #root element.')
createRoot(root).render(<AppRoot pageNotFound={root.hasAttribute('data-page-not-found')} />)
