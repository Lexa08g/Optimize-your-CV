import { ArrowLeft, ExternalLink, Save, Trash2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { extractApiError } from '../../api/axios'
import { jobPostingApi } from '../../api/jobPostingApi'
import { Alert } from '../../components/common/Alert'
import { Button } from '../../components/common/Button'
import { Card, CardBody } from '../../components/common/Card'
import { Input } from '../../components/common/Input'

export function JobDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()

  const [job, setJob] = useState(null)
  const [form, setForm] = useState(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [deleting, setDeleting] = useState(false)
  const [errors, setErrors] = useState({})
  const [statusMessage, setStatusMessage] = useState('')
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    jobPostingApi
      .get(id)
      .then((res) => {
        if (!active) return
        const item = res.data
        setJob(item)
        setForm({
          source_url: item.source_url || '',
          job_title: item.job_title || '',
          company_name: item.company_name || '',
          location: item.location || '',
          employment_type: item.employment_type || '',
          job_description: item.job_description || '',
        })
      })
      .catch((err) => {
        if (active) setError(extractApiError(err, 'Gagal memuat lowongan.').message)
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [id])

  const handleField = (name, value) => {
    setForm((prev) => ({ ...prev, [name]: value }))
  }

  const handleUpdate = async (event) => {
    event.preventDefault()
    setSaving(true)
    setErrors({})
    setError('')
    setStatusMessage('')

    try {
      const response = await jobPostingApi.update(id, {
        ...form,
        source_url: form.source_url.trim() || null,
      })
      setJob(response.data)
      setStatusMessage('Lowongan diperbarui.')
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal menyimpan.')
      setErrors(parsed.errors)
      if (!Object.keys(parsed.errors).length) setError(parsed.message)
    } finally {
      setSaving(false)
    }
  }

  const handleDelete = async () => {
    if (!window.confirm(`Hapus lowongan "${job.job_title}"?`)) return
    setDeleting(true)
    try {
      await jobPostingApi.remove(id)
      navigate('/jobs', { replace: true })
    } catch (err) {
      setError(extractApiError(err, 'Gagal menghapus lowongan.').message)
      setDeleting(false)
    }
  }

  if (loading) return <p className="text-sm text-slate-400">Memuat...</p>
  if (!job || !form) return <Alert variant="error">{error || 'Lowongan tidak ditemukan.'}</Alert>

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <Link to="/jobs">
            <Button variant="ghost" size="sm">
              <ArrowLeft className="h-4 w-4" />
            </Button>
          </Link>
          <h1 className="text-xl font-semibold tracking-tight text-slate-900">{job.job_title}</h1>
        </div>

        <div className="flex items-center gap-2">
          {job.source_url && (
            <a
              href={job.source_url}
              target="_blank"
              rel="noreferrer"
              className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
            >
              <ExternalLink className="h-3.5 w-3.5" />
              Sumber
            </a>
          )}
          <Button
            variant="ghost"
            size="sm"
            loading={deleting}
            onClick={handleDelete}
            className="text-slate-400 hover:bg-red-50 hover:text-red-600"
          >
            <Trash2 className="h-4 w-4" />
          </Button>
        </div>
      </div>

      {statusMessage && <Alert variant="success">{statusMessage}</Alert>}
      {error && <Alert variant="error">{error}</Alert>}

      <Card>
        <CardBody>
          <form onSubmit={handleUpdate} className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <Input
                label="Posisi *"
                required
                value={form.job_title}
                onChange={(e) => handleField('job_title', e.target.value)}
                error={errors.job_title}
              />
              <Input
                label="Perusahaan"
                value={form.company_name}
                onChange={(e) => handleField('company_name', e.target.value)}
              />
              <Input
                label="Lokasi"
                value={form.location}
                onChange={(e) => handleField('location', e.target.value)}
              />
              <Input
                label="Tipe"
                value={form.employment_type}
                onChange={(e) => handleField('employment_type', e.target.value)}
              />
            </div>

            <div className="space-y-1.5">
              <label className="block text-sm font-medium text-slate-700">Deskripsi Pekerjaan *</label>
              <textarea
                rows={10}
                required
                value={form.job_description}
                onChange={(e) => handleField('job_description', e.target.value)}
                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
              />
              {errors.job_description && <p className="text-xs text-red-600">{errors.job_description[0]}</p>}
            </div>

            <div className="flex justify-end pt-2">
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
