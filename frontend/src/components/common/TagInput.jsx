import { Plus, X } from 'lucide-react'
import { useState } from 'react'

export function TagInput({ label, value = [], onChange, placeholder = 'Ketik lalu tekan Enter', hint }) {
  const [draft, setDraft] = useState('')

  const addTags = (raw) => {
    const parts = raw
      .split(',')
      .map((item) => item.trim())
      .filter(Boolean)

    if (!parts.length) return

    const existingLower = new Set(value.map((v) => v.toLowerCase()))
    const merged = [...value]
    for (const part of parts) {
      if (!existingLower.has(part.toLowerCase())) {
        merged.push(part)
        existingLower.add(part.toLowerCase())
      }
    }
    onChange(merged)
    setDraft('')
  }

  const handleKeyDown = (event) => {
    if (event.key === 'Enter' || event.key === ',') {
      event.preventDefault()
      addTags(draft)
    }
  }

  const removeTag = (index) => {
    onChange(value.filter((_, idx) => idx !== index))
  }

  return (
    <div className="space-y-2">
      {label && <label className="block text-sm font-medium text-slate-700">{label}</label>}
      <div className="flex gap-2">
        <input
          type="text"
          value={draft}
          onChange={(e) => setDraft(e.target.value)}
          onKeyDown={handleKeyDown}
          placeholder={placeholder}
          className="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none focus:ring-2 focus:ring-slate-900/10"
        />
        <button
          type="button"
          onClick={() => addTags(draft)}
          className="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
        >
          <Plus className="h-3.5 w-3.5" />
          Tambah
        </button>
      </div>
      {hint && <p className="text-xs text-slate-500">{hint}</p>}
      {value.length > 0 && (
        <div className="flex flex-wrap gap-1.5 pt-1">
          {value.map((tag, index) => (
            <span
              key={`${tag}-${index}`}
              className="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700"
            >
              {tag}
              <button
                type="button"
                onClick={() => removeTag(index)}
                className="text-slate-400 hover:text-slate-700"
                aria-label={`Hapus ${tag}`}
              >
                <X className="h-3 w-3" />
              </button>
            </span>
          ))}
        </div>
      )}
    </div>
  )
}
