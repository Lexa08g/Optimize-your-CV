import { useCallback, useEffect, useMemo, useState } from 'react'
import { aiApi } from '../api/aiApi'
import { getStoredAiKey, STORAGE_KEYS } from '../api/axios'
import { ApiKeyContext } from './apiKeyContextObject'

const DEFAULT_PROVIDERS = [
  { id: 'auto', label: 'Otomatis (deteksi dari key)' },
  { id: 'gemini', label: 'Google Gemini' },
  { id: 'openai', label: 'OpenAI' },
  { id: 'anthropic', label: 'Anthropic Claude' },
  { id: 'deepseek', label: 'DeepSeek' },
  { id: 'groq', label: 'Groq' },
  { id: 'openrouter', label: 'OpenRouter' },
  { id: 'mistral', label: 'Mistral AI' },
  { id: 'xai', label: 'xAI (Grok)' },
  { id: 'perplexity', label: 'Perplexity' },
  { id: 'cerebras', label: 'Cerebras' },
  { id: 'together', label: 'Together AI' },
  { id: 'fireworks', label: 'Fireworks AI' },
  { id: 'huggingface', label: 'Hugging Face' },
  { id: 'custom', label: 'Custom (OpenAI-Compatible)' },
]

export function ApiKeyProvider({ children }) {
  const [apiKey, setApiKeyState] = useState(() => getStoredAiKey())
  const [provider, setProviderState] = useState(
    () => localStorage.getItem(STORAGE_KEYS.AI_PROVIDER) || 'auto'
  )
  const [baseUrl, setBaseUrlState] = useState(
    () => localStorage.getItem(STORAGE_KEYS.AI_BASE_URL) || ''
  )
  const [hasServerKey, setHasServerKey] = useState(false)
  const [supportedProviders, setSupportedProviders] = useState(DEFAULT_PROVIDERS)
  const [isModalOpen, setIsModalOpen] = useState(false)

  useEffect(() => {
    let active = true
    aiApi
      .getStatus()
      .then((res) => {
        if (!active) return
        setHasServerKey(Boolean(res.data?.has_server_key))
        if (Array.isArray(res.data?.supported_providers) && res.data.supported_providers.length > 0) {
          setSupportedProviders(res.data.supported_providers)
        }
      })
      .catch(() => {})

    return () => {
      active = false
    }
  }, [])

  const saveConfig = useCallback((nextKey, nextProvider = 'auto', nextBaseUrl = '') => {
    const trimmedKey = (nextKey || '').trim()
    const trimmedProvider = (nextProvider || 'auto').trim() || 'auto'
    const trimmedBaseUrl = (nextBaseUrl || '').trim()

    if (trimmedKey) {
      localStorage.setItem(STORAGE_KEYS.AI_API_KEY, trimmedKey)
    } else {
      localStorage.removeItem(STORAGE_KEYS.AI_API_KEY)
    }

    if (trimmedProvider && trimmedProvider !== 'auto') {
      localStorage.setItem(STORAGE_KEYS.AI_PROVIDER, trimmedProvider)
    } else {
      localStorage.removeItem(STORAGE_KEYS.AI_PROVIDER)
    }

    if (trimmedBaseUrl) {
      localStorage.setItem(STORAGE_KEYS.AI_BASE_URL, trimmedBaseUrl)
    } else {
      localStorage.removeItem(STORAGE_KEYS.AI_BASE_URL)
    }

    // Clean up legacy Gemini-only keys
    localStorage.removeItem(STORAGE_KEYS.LEGACY_GEMINI_KEY)
    localStorage.removeItem(STORAGE_KEYS.LEGACY_GEMINI_MODEL)

    setApiKeyState(trimmedKey)
    setProviderState(trimmedProvider)
    setBaseUrlState(trimmedBaseUrl)
  }, [])

  const clearKey = useCallback(() => {
    localStorage.removeItem(STORAGE_KEYS.AI_API_KEY)
    localStorage.removeItem(STORAGE_KEYS.AI_PROVIDER)
    localStorage.removeItem(STORAGE_KEYS.AI_BASE_URL)
    localStorage.removeItem(STORAGE_KEYS.LEGACY_GEMINI_KEY)
    localStorage.removeItem(STORAGE_KEYS.LEGACY_GEMINI_MODEL)
    setApiKeyState('')
    setProviderState('auto')
    setBaseUrlState('')
  }, [])

  const value = useMemo(
    () => ({
      apiKey,
      provider,
      baseUrl,
      hasServerKey,
      supportedProviders,
      isConfigured: Boolean(apiKey) || Boolean(baseUrl) || hasServerKey,
      isModalOpen,
      openModal: () => setIsModalOpen(true),
      closeModal: () => setIsModalOpen(false),
      saveConfig,
      clearKey,
    }),
    [apiKey, provider, baseUrl, hasServerKey, supportedProviders, isModalOpen, saveConfig, clearKey]
  )

  return <ApiKeyContext.Provider value={value}>{children}</ApiKeyContext.Provider>
}
