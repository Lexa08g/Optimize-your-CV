import { ChevronDown, ChevronRight, Eye, EyeOff, KeyRound, Trash2, X } from 'lucide-react'
import { useState } from 'react'
import { aiApi } from '../../api/aiApi'
import { extractApiError } from '../../api/axios'
import { useApiKey } from '../../hooks/useApiKey'
import { Alert } from '../common/Alert'
import { Button } from '../common/Button'

function detectProviderHint(rawKey) {
  const key = (rawKey || '').trim()
  if (!key) return ''
  if (key.startsWith('AIza')) return 'Google Gemini'
  if (key.startsWith('sk-ant-')) return 'Anthropic Claude'
  if (key.startsWith('sk-or-')) return 'OpenRouter'
  if (key.startsWith('gsk_')) return 'Groq'
  if (key.startsWith('xai-')) return 'xAI (Grok)'
  if (key.startsWith('pplx-')) return 'Perplexity'
  if (key.startsWith('csk-')) return 'Cerebras'
  if (key.startsWith('fw_')) return 'Fireworks AI'
  if (key.startsWith('hf_')) return 'Hugging Face'
  if (key.startsWith('sk-proj-') || key.startsWith('sk-svcacct-') || key.startsWith('sk-admin-')) {
    return 'OpenAI'
  }
  if (/^sk-[0-9a-f]{32}$/.test(key)) return 'DeepSeek / OpenAI'
  if (key.startsWith('sk-')) return 'OpenAI / DeepSeek'
  if (/^[0-9a-f]{64}$/i.test(key)) return 'Together AI'
  return 'Deteksi otomatis'
}

function ApiKeyModalContent({
  apiKey,
  provider,
  baseUrl,
  hasServerKey,
  supportedProviders,
  closeModal,
  saveConfig,
  clearKey,
}) {
  const [draftKey, setDraftKey] = useState(apiKey)
  const [draftProvider, setDraftProvider] = useState(provider || 'auto')
  const [draftBaseUrl, setDraftBaseUrl] = useState(baseUrl || '')
  const [showAdvanced, setShowAdvanced] = useState(Boolean((provider && provider !== 'auto') || baseUrl))
  const [showKey, setShowKey] = useState(false)
  const [testing, setTesting] = useState(false)
  const [status, setStatus] = useState({ type: '', message: '' })

  const detectedHint = draftProvider === 'auto' && !draftBaseUrl ? detectProviderHint(draftKey) : ''

  const handleSaveOnly = (event) => {
    event.preventDefault()
    saveConfig(draftKey, draftProvider, draftBaseUrl)
    setStatus({ type: 'success', message: 'API key disimpan di browser Anda.' })
    setTimeout(() => {
      closeModal()
    }, 450)
  }

  const handleVerifyAndSave = async () => {
    setStatus({ type: '', message: '' })
    setTesting(true)
    try {
      const res = await aiApi.verifyKey({
        apiKey: draftKey.trim() || undefined,
        provider: draftProvider !== 'auto' ? draftProvider : undefined,
        baseUrl: draftBaseUrl.trim() || undefined,
      })
      saveConfig(draftKey, draftProvider, draftBaseUrl)
      const label = res.data?.provider_label || 'AI'
      setStatus({
        type: 'success',
        message: `Terhubung ke ${label} (${res.data?.latency_ms || 0} ms).`,
      })
    } catch (err) {
      setStatus({
        type: 'error',
        message: extractApiError(err, 'API key tidak valid atau gagal terhubung.').message,
      })
    } finally {
      setTesting(false)
    }
  }

  const handleClear = () => {
    clearKey()
    setDraftKey('')
    setDraftProvider('auto')
    setDraftBaseUrl('')
    setStatus({ type: 'info', message: 'API key lokal dihapus.' })
  }

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
      onClick={(e) => {
        if (e.target === e.currentTarget) closeModal()
      }}
    >
      <div className="w-full max-w-md rounded-xl border border-slate-200 bg-white shadow-lg">
        <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
          <div className="flex items-center gap-2">
            <KeyRound className="h-4 w-4 text-slate-700" />
            <h2 className="text-sm font-semibold text-slate-900">Pengaturan AI API Key</h2>
          </div>
          <button
            type="button"
            onClick={closeModal}
            className="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
          >
            <X className="h-4 w-4" />
          </button>
        </div>

        <form onSubmit={handleSaveOnly} className="space-y-4 px-5 py-4">
          {status.message && <Alert variant={status.type}>{status.message}</Alert>}

          {hasServerKey && !draftKey && !draftBaseUrl && (
            <Alert variant="info">
              Server lokal sudah memiliki API key di <code>.env</code>. Anda tetap bisa memasukkan API key sendiri di bawah untuk menimpanya.
            </Alert>
          )}

          <div className="space-y-1.5">
            <div className="flex items-center justify-between gap-2">
              <label htmlFor="ai-api-key" className="text-xs font-medium text-slate-700">
                AI API Key
              </label>
              {detectedHint && (
                <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-600">
                  {detectedHint}
                </span>
              )}
            </div>
            <div className="relative">
              <input
                id="ai-api-key"
                type={showKey ? 'text' : 'password'}
                value={draftKey}
                onChange={(e) => setDraftKey(e.target.value)}
                placeholder="Tempel API key (Gemini, OpenAI, Claude, Groq, OpenRouter, DeepSeek...)"
                className="w-full rounded-lg border border-slate-300 bg-white py-2 pr-9 pl-3 font-mono text-xs text-slate-900 focus:border-slate-500 focus:outline-none"
              />
              <button
                type="button"
                onClick={() => setShowKey((v) => !v)}
                className="absolute top-1/2 right-2.5 -translate-y-1/2 text-slate-400 hover:text-slate-700"
              >
                {showKey ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
              </button>
            </div>
            <p className="text-[11px] text-slate-500">
              Provider dan model dipilih otomatis. Key disimpan hanya di browser Anda (localStorage), tidak pernah disimpan di database.
            </p>
          </div>

          <div className="space-y-2.5">
            <button
              type="button"
              onClick={() => setShowAdvanced((v) => !v)}
              className="inline-flex items-center gap-1 text-xs font-medium text-slate-500 hover:text-slate-800"
            >
              {showAdvanced ? (
                <ChevronDown className="h-3.5 w-3.5" />
              ) : (
                <ChevronRight className="h-3.5 w-3.5" />
              )}
              Opsi lanjutan (provider / Base URL kustom)
            </button>

            {showAdvanced && (
              <div className="space-y-3 rounded-lg border border-slate-200 bg-slate-50/70 p-3">
                <div className="space-y-1">
                  <label htmlFor="ai-provider" className="block text-xs font-medium text-slate-700">
                    Provider
                  </label>
                  <select
                    id="ai-provider"
                    value={draftProvider}
                    onChange={(e) => setDraftProvider(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900 focus:border-slate-500 focus:outline-none"
                  >
                    {supportedProviders.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.label}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="space-y-1">
                  <label htmlFor="ai-base-url" className="block text-xs font-medium text-slate-700">
                    Base URL OpenAI-Compatible (opsional)
                  </label>
                  <input
                    id="ai-base-url"
                    type="url"
                    value={draftBaseUrl}
                    onChange={(e) => setDraftBaseUrl(e.target.value)}
                    placeholder="https://api.example.com/v1 atau http://localhost:11434/v1"
                    className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs text-slate-900 placeholder:font-sans focus:border-slate-500 focus:outline-none"
                  />
                </div>
              </div>
            )}
          </div>

          <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
            {apiKey || baseUrl ? (
              <Button variant="ghost" size="sm" onClick={handleClear} className="text-red-600 hover:bg-red-50">
                <Trash2 className="h-3.5 w-3.5" />
                Hapus
              </Button>
            ) : (
              <div />
            )}

            <div className="flex items-center gap-2">
              <Button variant="secondary" size="sm" loading={testing} onClick={handleVerifyAndSave}>
                Tes & Simpan
              </Button>
              <Button type="submit" size="sm">
                Simpan
              </Button>
            </div>
          </div>
        </form>
      </div>
    </div>
  )
}

export function ApiKeyModal() {
  const ctx = useApiKey()

  if (!ctx.isModalOpen) return null

  return <ApiKeyModalContent {...ctx} />
}
