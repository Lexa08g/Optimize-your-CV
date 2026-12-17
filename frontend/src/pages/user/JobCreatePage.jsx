import { ArrowLeft, Globe, PenLine, Save } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { extractApiError } from '../../api/axios'
import { jobPostingApi } from '../../api/jobPostingApi'
import { Alert } from '../../components/common/Alert'
import { Button } from '../../components/common/Button'
import { Card, CardBody } from '../../components/common/Card'
import { Input } from '../../components/common/Input'

const initialForm = {
  input_method: 'manual',
  source_url: '',
  job_title: '',
  company_name: '',
  location: '',
  employment_type: '',
  job_description: '',
  extraction_status: 'manual',
}

export function JobCreatePage() {
  const navigate = useNavigate()
  const [activeTab, setActiveTab] = useState('manual')
  const [urlInput, setUrlInput] = useState('')
  const [extracting, setExtracting] = useState(false)
  const [extractNotice, setExtractNotice] = useState({ type: '', message: '' })

  const [form, setForm] = useState(initialForm)
  const [errors, setErrors] = useState({})
  const [generalError, setGeneralError] = useState('')
  const [saving, setSaving] = useState(false)

  const handleField = (name, value) => {
    setForm((prev) => ({ ...prev, [name]: value }))
  }

  const handleExtractUrl = async (event) => {
    event.preventDefault()
    setExtractNotice({ type: '', message: '' })
    setExtracting(true)

    try {
      const response = await jobPostingApi.extractUrl(urlInput.trim())
      const extracted = response.data
      setForm({
        input_method: 'url',
        source_url: extracted.source_url || urlInput.trim(),
        job_title: extracted.job_title || '',
        company_name: extracted.company_name || '',
        location: extracted.location || '',
        employment_type: extracted.employment_type || '',
        job_description: extracted.job_description || '',
        extraction_status: extracted.extraction_status || 'partial',
      })
      setExtractNotice({ type: 'success', message: 'Data lowongan berhasil diambil.' })
    } catch (err) {
      const parsed = extractApiError(err, 'URL tidak dapat diambil. Silakan isi manual.')
      setExtractNotice({ type: 'error', message: parsed.errors?.url?.[0] || parsed.message })
    } finally {
      setExtracting(false)
    }
  }

  const handleSave = async (event) => {
    event.preventDefault()
    setErrors({})
    setGeneralError('')
    setSaving(true)

    try {
      const response = await jobPostingApi.create({
        ...form,
        input_method: activeTab === 'url' && form.source_url ? 'url' : 'manual',
        source_url: form.source_url.trim() || null,
      })
      navigate(`/jobs/${response.data.id}`, { replace: true })
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal menyimpan lowongan.')
      setErrors(parsed.errors)
      if (!Object.keys(parsed.errors).length) {
        setGeneralError(parsed.message)
      }
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="space-y-5">
      <div className="flex items-center gap-2">
        <Link to="/jobs">
          <Button variant="ghost" size="sm">
            <ArrowLeft className="h-4 w-4" />
          </Button>
        </Link>
        <h1 className="text-xl font-semibold tracking-tight text-slate-900">Tambah Lowongan</h1>
      </div>

      <div className="inline-flex rounded-lg border border-slate-200 bg-white p-1 text-xs font-medium">
        <button
          type="button"
          onClick={() => setActiveTab('manual')}
          className={`inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 ${
            activeTab === 'manual' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          <PenLine className="h-3.5 w-3.5" />
          Tempel Teks
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('url')}
          className={`inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 ${
            activeTab === 'url' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          <Globe className="h-3.5 w-3.5" />
          Dari URL
        </button>
      </div>

      {activeTab === 'url' && (
        <Card>
          <CardBody className="space-y-3">
            <form onSubmit={handleExtractUrl} className="flex flex-wrap gap-2">
              <div className="min-w-[240px] flex-1">
                <Input
                  type="url"
                  placeholder="https://..."
                  required
                  value={urlInput}
                  onChange={(e) => setUrlInput(e.target.value)}
                />
              </div>
              <Button type="submit" variant="secondary" loading={extracting}>
                Ambil Data
              </Button>
            </form>
            {extractNotice.message && <Alert variant={extractNotice.type}>{extractNotice.message}</Alert>}
          </CardBody>
        </Card>
      )}

      <Card>
        <CardBody>
          <form onSubmit={handleSave} className="space-y-4">
            {generalError && <Alert variant="error">{generalError}</Alert>}

            <div className="grid gap-4 sm:grid-cols-2">
              <Input
                label="Posisi *"
                placeholder="Contoh: Backend Developer"
                required
                value={form.job_title}
                onChange={(e) => handleField('job_title', e.target.value)}
                error={errors.job_title}
              />
              <Input
                label="Perusahaan"
                placeholder="Opsional"
                value={form.company_name}
                onChange={(e) => handleField('company_name', e.target.value)}
              />
              <Input
                label="Lokasi"
                placeholder="Jakarta / Remote"
                value={form.location}
                onChange={(e) => handleField('location', e.target.value)}
              />
              <Input
                label="Tipe"
                placeholder="Full-time / Magang"
                value={form.employment_type}
                onChange={(e) => handleField('employment_type', e.target.value)}
              />
            </div>

            <div className="space-y-1.5">
              <label htmlFor="job_description" className="block text-sm font-medium text-slate-700">
                Deskripsi Pekerjaan *
              </label>
              <textarea
                id="job_description"
                rows={8}
                required
                placeholder="Tempel deskripsi & persyaratan lowongan..."
                value={form.job_description}
                onChange={(e) => handleField('job_description', e.target.value)}
                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
              />
              {errors.job_description && <p className="text-xs text-red-600">{errors.job_description[0]}</p>}
            </div>

            <div className="flex justify-end gap-2 pt-2">
              <Link to="/jobs">
                <Button variant="secondary">Batal</Button>
              </Link>
              <Button type="submit" loading={saving}>
                <Save className="h-4 w-4" />
                Simpan
              </Button>
            </div>
          </form>
        </CardBody>
      </Card>
    </div>
  )
}
