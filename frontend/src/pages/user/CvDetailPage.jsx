import { ArrowLeft, CheckCircle2, Download, FileText, Save, Sparkles, Trash2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { aiApi } from '../../api/aiApi'
import { extractApiError } from '../../api/axios'
import { cvApi } from '../../api/cvApi'
import { Alert } from '../../components/common/Alert'
import { Button } from '../../components/common/Button'
import { Card, CardBody, CardHeader } from '../../components/common/Card'
import { Input } from '../../components/common/Input'
import { StructuredCvEditor } from '../../components/cv/StructuredCvEditor'
import { useApiKey } from '../../hooks/useApiKey'

const defaultStructured = {
  personal_info: {
    full_name: '',
    headline: '',
    email: '',
    phone: '',
    location: '',
    linkedin_url: '',
    github_url: '',
    portfolio_url: '',
  },
  professional_summary: '',
  skill_groups: [],
  education: [],
  work_experience: [],
  internship_experience: [],
  projects: [],
  organizations: [],
  technical_skills: [],
  soft_skills: [],
  certifications: [],
  currently_learning: [],
}

export function CvDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { isConfigured, openModal } = useApiKey()

  const [cv, setCv] = useState(null)
  const [title, setTitle] = useState('')
  const [structured, setStructured] = useState(defaultStructured)
  const [isConfirmed, setIsConfirmed] = useState(false)
  const [showRawText, setShowRawText] = useState(false)

  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [aiExtracting, setAiExtracting] = useState(false)
  const [downloading, setDownloading] = useState(false)
  const [deleting, setDeleting] = useState(false)
  const [error, setError] = useState('')
  const [statusMessage, setStatusMessage] = useState('')

  useEffect(() => {
    let active = true
    cvApi
      .get(id)
      .then((res) => {
        if (!active) return
        const doc = res.data
        setCv(doc)
        setTitle(doc.title || '')
        setIsConfirmed(Boolean(doc.is_confirmed))
        setStructured({
          ...defaultStructured,
          ...(doc.extracted_data || {}),
          personal_info: {
            ...defaultStructured.personal_info,
            ...(doc.extracted_data?.personal_info || {}),
          },
        })
      })
      .catch((err) => {
        if (active) setError(extractApiError(err, 'Gagal memuat CV.').message)
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [id])

  const handleSave = async (confirmOverride = null) => {
    setSaving(true)
    setError('')
    setStatusMessage('')
    const nextConfirmed = confirmOverride !== null ? confirmOverride : isConfirmed

    try {
      const response = await cvApi.update(id, {
        title,
        is_confirmed: nextConfirmed,
        ...structured,
      })
      setCv(response.data)
      setIsConfirmed(Boolean(response.data.is_confirmed))
      setStatusMessage('CV tersimpan.')
    } catch (err) {
      setError(extractApiError(err, 'Gagal menyimpan CV.').message)
    } finally {
      setSaving(false)
    }
  }

  const handleAiExtract = async () => {
    if (!isConfigured) {
      openModal()
      return
    }
    setAiExtracting(true)
    setError('')
    setStatusMessage('')
    try {
      const response = await aiApi.extractCvWithAi(id)
      const doc = response.data
      setCv(doc)
      setStructured({
        ...defaultStructured,
        ...(doc.extracted_data || {}),
        personal_info: {
          ...defaultStructured.personal_info,
          ...(doc.extracted_data?.personal_info || {}),
        },
      })
      setStatusMessage('Data CV berhasil diisi otomatis.')
    } catch (err) {
      const parsed = extractApiError(err, 'Ekstraksi AI gagal.')
      setError(parsed.message)
      if (parsed.status === 400 || parsed.status === 401) {
        openModal()
      }
    } finally {
      setAiExtracting(false)
    }
  }

  const handleDelete = async () => {
    if (!window.confirm(`Hapus CV "${title}"?`)) return
    setDeleting(true)
    try {
      await cvApi.remove(id)
      navigate('/cvs', { replace: true })
    } catch (err) {
      setError(extractApiError(err, 'Gagal menghapus CV.').message)
      setDeleting(false)
    }
  }

  const handleDownloadFile = async () => {
    setDownloading(true)
    setError('')
    try {
      await cvApi.downloadFile(cv.id, cv.original_filename || `${cv.title}.${cv.file_extension}`)
    } catch (err) {
      setError(extractApiError(err, 'Gagal mengunduh file asli.').message)
    } finally {
      setDownloading(false)
    }
  }

  if (loading) {
    return <p className="text-sm text-slate-400">Memuat...</p>
  }

  if (!cv) {
    return <Alert variant="error">{error || 'CV tidak ditemukan.'}</Alert>
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <Link to="/cvs">
            <Button variant="ghost" size="sm">
              <ArrowLeft className="h-4 w-4" />
            </Button>
          </Link>
          <h1 className="text-xl font-semibold tracking-tight text-slate-900">{cv.title}</h1>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button variant="secondary" size="sm" loading={aiExtracting} onClick={handleAiExtract}>
            <Sparkles className="h-3.5 w-3.5" />
            Isi Otomatis
          </Button>
          <Button variant="secondary" size="sm" loading={downloading} onClick={handleDownloadFile}>
            <Download className="h-3.5 w-3.5" />
            File Asli
          </Button>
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

      {cv.extraction_status === 'failed' && (
        <Alert variant="info">
          Teks tidak terbaca otomatis. Klik <strong>Isi Otomatis</strong> di atas atau lengkapi form di bawah.
        </Alert>
      )}

      {cv.raw_extracted_text && (
        <Card>
          <CardHeader
            title="Teks Dokumen"
            action={
              <Button variant="ghost" size="sm" onClick={() => setShowRawText((v) => !v)}>
                <FileText className="h-3.5 w-3.5" />
                {showRawText ? 'Sembunyikan' : 'Lihat Teks'}
              </Button>
            }
          />
          {showRawText && (
            <CardBody>
              <pre className="max-h-64 overflow-y-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-4 font-mono text-xs text-slate-700">
                {cv.raw_extracted_text}
              </pre>
            </CardBody>
          )}
        </Card>
      )}

      <Card>
        <CardBody className="space-y-6">
          <div className="max-w-md">
            <Input
              id="cv-title"
              label="Nama CV"
              required
              value={title}
              onChange={(e) => setTitle(e.target.value)}
            />
          </div>

          <StructuredCvEditor data={structured} onChange={setStructured} />

          <div className="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 pt-4">
            <Button variant="secondary" loading={saving} onClick={() => handleSave()}>
              <Save className="h-4 w-4" />
              Simpan
            </Button>
            <Button loading={saving} onClick={() => handleSave(true)}>
              <CheckCircle2 className="h-4 w-4" />
              Simpan & Konfirmasi
            </Button>
          </div>
        </CardBody>
      </Card>
    </div>
  )
}
