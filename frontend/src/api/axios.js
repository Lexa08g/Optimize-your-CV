import axios from 'axios'

const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000'

export const STORAGE_KEYS = {
  WORKSPACE_ID: 'cvmatch_workspace_id',
  AI_API_KEY: 'cvmatch_ai_api_key',
  AI_PROVIDER: 'cvmatch_ai_provider',
  AI_BASE_URL: 'cvmatch_ai_base_url',
  LEGACY_GEMINI_KEY: 'cvmatch_gemini_api_key',
  LEGACY_GEMINI_MODEL: 'cvmatch_gemini_model',
}

export function getStoredAiKey() {
  const current = localStorage.getItem(STORAGE_KEYS.AI_API_KEY)?.trim()
  if (current) return current
  const legacy = localStorage.getItem(STORAGE_KEYS.LEGACY_GEMINI_KEY)?.trim()
  return legacy || ''
}

export function getOrCreateWorkspaceId() {
  let id = localStorage.getItem(STORAGE_KEYS.WORKSPACE_ID)
  if (!id || !/^[A-Za-z0-9_-]{4,64}$/.test(id)) {
    id =
      typeof crypto !== 'undefined' && crypto.randomUUID
        ? crypto.randomUUID()
        : `ws_${Date.now()}_${Math.random().toString(36).slice(2, 10)}`
    localStorage.setItem(STORAGE_KEYS.WORKSPACE_ID, id)
  }
  return id
}

export const apiClient = axios.create({
  baseURL: API_BASE_URL,
  timeout: 95000,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

apiClient.interceptors.request.use((config) => {
  config.headers['X-Workspace-Id'] = getOrCreateWorkspaceId()

  const apiKey = getStoredAiKey()
  if (apiKey) {
    config.headers['X-Ai-Api-Key'] = apiKey
  }

  const provider = localStorage.getItem(STORAGE_KEYS.AI_PROVIDER)?.trim()
  if (provider && provider !== 'auto') {
    config.headers['X-Ai-Provider'] = provider
  }

  const baseUrl = localStorage.getItem(STORAGE_KEYS.AI_BASE_URL)?.trim()
  if (baseUrl) {
    config.headers['X-Ai-Base-Url'] = baseUrl
  }

  return config
})

export function extractApiError(error, fallback = 'Terjadi kesalahan. Silakan coba lagi.') {
  const response = error?.response
  if (!response) {
    if (error?.code === 'ECONNABORTED') {
      return {
        message: 'Permintaan ke layanan AI melebihi batas waktu. Coba ulangi beberapa detik lagi.',
        errors: {},
        status: 504,
      }
    }
    return {
      message: 'Tidak dapat terhubung ke server backend. Pastikan server Laravel berjalan di port 8000.',
      errors: {},
      status: null,
    }
  }

  return {
    message: response.data?.message || fallback,
    errors: response.data?.errors || {},
    status: response.status,
  }
}
