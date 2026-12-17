import { BrowserRouter } from 'react-router-dom'
import { ApiKeyProvider } from './context/ApiKeyContext'
import { AppRouter } from './router'

export default function App() {
  return (
    <BrowserRouter>
      <ApiKeyProvider>
        <AppRouter />
      </ApiKeyProvider>
    </BrowserRouter>
  )
}
