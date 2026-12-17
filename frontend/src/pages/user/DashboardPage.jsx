import { ArrowRight, CheckCircle2, FileUp, Globe, KeyRound, Sparkles } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { aiApi } from '../../api/aiApi'
import { extractApiError } from '../../api/axios'
import { cvApi } from '../../api/cvApi'
import { jobPostingApi } from '../../api/jobPostingApi'
import { Alert } from '../../components/common/Alert'
import { Badge } from '../../components/common/Badge'
import { Button } from '../../components/common/Button'
import { Card, CardBody } from '../../components/common/Card'
import { Input } from '../../components/common/Input'
import { useApiKey } from '../../hooks/useApiKey'

export function DashboardPage() {
  const navigate = useNavigate()
  const { isConfigured, openModal } = useApiKey()

  const [cvs, setCvs] = useState([])
  const [jobs, setJobs] = useState([])
  const [recentAnalyses, setRecentAnalyses] = useState([])
  const [recentOptimized, setRecentOptimized] = useState([])
  const [loading, setLoading] = useState(true)

  const [cvMode, setCvMode] = useState('upload')
  const [selectedCvId, setSelectedCvId] = useState('')
  const [cvFile, setCvFile] = useState(null)
  const [cvTitle, setCvTitle] = useState('')

  const [jobMode, setJobMode] = useState('manual')
  const [selectedJobId, setSelectedJobId] = useState('')
  const [jobUrl, setJobUrl] = useState('')
  const [extractingUrl, setExtractingUrl] = useState(false)
  const [urlError, setUrlError] = useState('')
  const [jobForm, setJobForm] = useState({
    job_title: '',
    company_name: '',
    job_description: '',
    source_url: '',
  })

  const [submitting, setSubmitting] = useState(false)
  const [stepStatus, setStepStatus] = useState('')
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    Promise.all([
      cvApi.list(),
      jobPostingApi.list({ per_page: 30 }),
      aiApi.listAnalyses({ per_page: 5 }),
      aiApi.listOptimizedCvs(),
    ])
      .then(([cvRes, jobRes, analysisRes, optRes]) => {
        if (!active) return
        const cvList = cvRes.data || []
        const jobList = jobRes.data || []
        setCvs(cvList)
        setJobs(jobList)
        setRecentAnalyses(analysisRes.data || [])
        setRecentOptimized((optRes.data || []).slice(0, 4))

        if (cvList.length > 0) {
          setCvMode('existing')
          setSelectedCvId(String(cvList[0].id))
        }
        if (jobList.length > 0) {
          setJobMode('existing')
          setSelectedJobId(String(jobList[0].id))
        }
      })
      .catch(() => {})
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  const handleFileChange = (event) => {
    const file = event.target.files?.[0] || null
    setCvFile(file)
    if (file && !cvTitle) {
      setCvTitle(file.name.replace(/\.(pdf|docx)$/i, ''))
    }
  }

  const handleExtractUrl = async () => {
    if (!jobUrl.trim()) return
    setUrlError('')
    setExtractingUrl(true)
    try {
      const res = await jobPostingApi.extractUrl(jobUrl.trim())
      const d = res.data
      setJobForm({
        job_title: d.job_title || '',
        company_name: d.company_name || '',
        job_description: d.job_description || '',
        source_url: d.source_url || jobUrl.trim(),
      })
      setJobMode('manual')
    } catch (err) {
      const parsed = extractApiError(err, 'URL tidak dapat diambil. Silakan tempel deskripsi manual.')
      setUrlError(parsed.errors?.url?.[0] || parsed.message)
    } finally {
      setExtractingUrl(false)
    }
  }

  const handleStartFlow = async (event) => {
    event.preventDefault()
    setError('')
    setStepStatus('')

    if (!isConfigured) {
      openModal()
      return
    }

    let targetCvId = selectedCvId
    let targetJobId = selectedJobId

    if (cvMode === 'upload' && !cvFile) {
      setError('Pilih file CV (PDF atau DOCX) terlebih dahulu.')
      return
    }
    if (cvMode === 'existing' && !targetCvId) {
      setError('Pilih CV yang akan digunakan.')
      return
    }

    if (jobMode !== 'existing') {
      if (!jobForm.job_title.trim() || jobForm.job_description.trim().length < 20) {
        setError('Isi judul posisi dan deskripsi pekerjaan (minimal 20 karakter).')
        return
      }
    } else if (!targetJobId) {
      setError('Pilih lowongan tujuan terlebih dahulu.')
      return
    }

    setSubmitting(true)
    try {
      if (cvMode === 'upload') {
        setStepStatus('Mengunggah CV...')
        const uploaded = await cvApi.upload({ file: cvFile, title: cvTitle })
        targetCvId = uploaded.data.id

        if (uploaded.data.extraction_status === 'failed') {
          setStepStatus('Membaca dokumen dengan AI...')
          await aiApi.extractCvWithAi(targetCvId)
        }
      }

      if (jobMode !== 'existing') {
        setStepStatus('Menyimpan lowongan...')
        const createdJob = await jobPostingApi.create({
          input_method: jobForm.source_url ? 'url' : 'manual',
          source_url: jobForm.source_url || null,
          job_title: jobForm.job_title.trim(),
          company_name: jobForm.company_name.trim() || null,
          job_description: jobForm.job_description.trim(),
        })
        targetJobId = createdJob.data.id
      }

      setStepStatus('Menganalisis kecocokan CV...')
      const analysis = await aiApi.runAnalysis({
        cv_document_id: targetCvId,
        job_posting_id: targetJobId,
      })

      navigate(`/analysis/${analysis.data.id}`)
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal memproses CV dan lowongan.')
      const firstVal = Object.values(parsed.errors || {})[0]?.[0]
      setError(firstVal || parsed.message)
      if (parsed.status === 400 || parsed.status === 401) {
        openModal()
      }
    } finally {
      setSubmitting(false)
      setStepStatus('')
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-xl font-semibold tracking-tight text-slate-900">Buat & Sesuaikan CV</h1>
        <Button variant="secondary" size="sm" onClick={openModal}>
          <KeyRound className="h-3.5 w-3.5" />
          {isConfigured ? 'API Key Aktif' : 'Masukkan API Key'}
        </Button>
      </div>

      {!isConfigured && (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
          <span>Masukkan API key AI Anda (Gemini, OpenAI, Claude, Groq, OpenRouter, DeepSeek, dll.) untuk menjalankan analisis dan optimasi CV.</span>
          <Button size="sm" onClick={openModal}>
            Atur API Key
          </Button>
        </div>
      )}

      {error && <Alert variant="error">{error}</Alert>}

      <form onSubmit={handleStartFlow} className="space-y-5">
        {/* STEP 1: CV */}
        <Card>
          <CardBody className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <span className="flex h-5 w-5 items-center justify-center rounded-full bg-slate-900 text-[11px] font-semibold text-white">
                  1
                </span>
                <h2 className="text-sm font-semibold text-slate-900">CV Anda</h2>
              </div>

              {cvs.length > 0 && (
                <div className="inline-flex rounded-md border border-slate-200 bg-slate-50 p-0.5 text-xs">
                  <button
                    type="button"
                    onClick={() => setCvMode('existing')}
                    className={`rounded px-2.5 py-1 font-medium ${
                      cvMode === 'existing' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'
                    }`}
                  >
                    Pilih CV ({cvs.length})
                  </button>
                  <button
                    type="button"
                    onClick={() => setCvMode('upload')}
                    className={`rounded px-2.5 py-1 font-medium ${
                      cvMode === 'upload' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'
                    }`}
                  >
                    Upload Baru
                  </button>
                </div>
              )}
            </div>

            {loading ? (
              <p className="text-sm text-slate-400">Memuat...</p>
            ) : cvMode === 'existing' && cvs.length > 0 ? (
              <div className="flex flex-wrap items-center gap-3">
                <select
                  value={selectedCvId}
                  onChange={(e) => setSelectedCvId(e.target.value)}
                  className="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                >
                  {cvs.map((cv) => (
                    <option key={cv.id} value={cv.id}>
                      {cv.title} ({cv.file_extension?.toUpperCase()})
                    </option>
                  ))}
                </select>
                {selectedCvId && (
                  <Link to={`/cvs/${selectedCvId}`} className="text-xs font-medium text-slate-600 hover:text-slate-900 hover:underline">
                    Edit CV
                  </Link>
                )}
              </div>
            ) : (
              <div className="space-y-3">
                <label
                  htmlFor="quick-cv-file"
                  className="flex cursor-pointer items-center justify-between gap-3 rounded-lg border border-dashed border-slate-300 bg-slate-50/70 px-4 py-4 transition-colors hover:border-slate-400"
                >
                  <div className="flex min-w-0 items-center gap-3">
                    {cvFile ? (
                      <CheckCircle2 className="h-5 w-5 shrink-0 text-emerald-600" />
                    ) : (
                      <FileUp className="h-5 w-5 shrink-0 text-slate-400" />
                    )}
                    <p className="truncate text-sm font-medium text-slate-800">
                      {cvFile ? cvFile.name : 'Pilih file CV (PDF atau DOCX, maks. 5 MB)'}
                    </p>
                  </div>
                  <span className="shrink-0 text-xs font-medium text-slate-600">Pilih File</span>
                  <input
                    id="quick-cv-file"
                    type="file"
                    accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                    onChange={handleFileChange}
                    className="sr-only"
                  />
                </label>

                {cvFile && (
                  <Input
                    placeholder="Label CV (opsional)"
                    value={cvTitle}
                    onChange={(e) => setCvTitle(e.target.value)}
                  />
                )}
              </div>
            )}
          </CardBody>
        </Card>

        {/* STEP 2: JOB */}
        <Card>
          <CardBody className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <span className="flex h-5 w-5 items-center justify-center rounded-full bg-slate-900 text-[11px] font-semibold text-white">
                  2
                </span>
                <h2 className="text-sm font-semibold text-slate-900">Lowongan Tujuan</h2>
              </div>

              <div className="inline-flex rounded-md border border-slate-200 bg-slate-50 p-0.5 text-xs">
                {jobs.length > 0 && (
                  <button
                    type="button"
                    onClick={() => setJobMode('existing')}
                    className={`rounded px-2.5 py-1 font-medium ${
                      jobMode === 'existing' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'
                    }`}
                  >
                    Tersimpan ({jobs.length})
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => setJobMode('manual')}
                  className={`rounded px-2.5 py-1 font-medium ${
                    jobMode === 'manual' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'
                  }`}
                >
                  Tempel Teks
                </button>
                <button
                  type="button"
                  onClick={() => setJobMode('url')}
                  className={`rounded px-2.5 py-1 font-medium ${
                    jobMode === 'url' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'
                  }`}
                >
                  Dari URL
                </button>
              </div>
            </div>

            {jobMode === 'existing' && jobs.length > 0 ? (
              <div className="flex flex-wrap items-center gap-3">
                <select
                  value={selectedJobId}
                  onChange={(e) => setSelectedJobId(e.target.value)}
                  className="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none"
                >
                  {jobs.map((job) => (
                    <option key={job.id} value={job.id}>
                      {job.job_title}
                      {job.company_name ? ` — ${job.company_name}` : ''}
                    </option>
                  ))}
                </select>
                {selectedJobId && (
                  <Link to={`/jobs/${selectedJobId}`} className="text-xs font-medium text-slate-600 hover:text-slate-900 hover:underline">
                    Detail
                  </Link>
                )}
              </div>
            ) : jobMode === 'url' ? (
              <div className="space-y-3">
                <div className="flex flex-wrap gap-2">
                  <div className="min-w-[220px] flex-1">
                    <Input
                      type="url"
                      placeholder="https://..."
                      value={jobUrl}
                      onChange={(e) => setJobUrl(e.target.value)}
                    />
                  </div>
                  <Button variant="secondary" loading={extractingUrl} onClick={handleExtractUrl}>
                    <Globe className="h-4 w-4" />
                    Ambil
                  </Button>
                </div>
                {urlError && (
                  <div className="space-y-2">
                    <Alert variant="error">{urlError}</Alert>
                    <button
                      type="button"
                      onClick={() => setJobMode('manual')}
                      className="text-xs font-medium text-slate-700 underline"
                    >
                      Tempel deskripsi secara manual
                    </button>
                  </div>
                )}
              </div>
            ) : (
              <div className="space-y-3">
                <div className="grid gap-3 sm:grid-cols-2">
                  <Input
                    placeholder="Posisi (contoh: Backend Developer)"
                    required
                    value={jobForm.job_title}
                    onChange={(e) => setJobForm((p) => ({ ...p, job_title: e.target.value }))}
                  />
                  <Input
                    placeholder="Perusahaan (opsional)"
                    value={jobForm.company_name}
                    onChange={(e) => setJobForm((p) => ({ ...p, company_name: e.target.value }))}
                  />
                </div>
                <textarea
                  rows={5}
                  required
                  placeholder="Tempel deskripsi & kualifikasi lowongan di sini..."
                  value={jobForm.job_description}
                  onChange={(e) => setJobForm((p) => ({ ...p, job_description: e.target.value }))}
                  className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                />
              </div>
            )}
          </CardBody>
        </Card>

        <div className="flex justify-end">
          <Button type="submit" size="lg" loading={submitting}>
            <Sparkles className="h-4 w-4" />
            {submitting ? stepStatus || 'Memproses...' : 'Analisis & Sesuaikan CV'}
          </Button>
        </div>
      </form>

      {(recentOptimized.length > 0 || recentAnalyses.length > 0) && (
        <div className="grid gap-6 border-t border-slate-200 pt-6 md:grid-cols-2">
          {recentOptimized.length > 0 && (
            <div className="space-y-3">
              <div className="flex items-center justify-between">
                <h3 className="text-xs font-semibold uppercase tracking-wider text-slate-500">
                  CV Teroptimasi
                </h3>
                <Link to="/cvs?tab=optimized" className="text-xs text-slate-500 hover:text-slate-900">
                  Semua
                </Link>
              </div>
              <Card>
                <div className="divide-y divide-slate-100">
                  {recentOptimized.map((item) => (
                    <Link
                      key={item.id}
                      to={`/optimized-cvs/${item.id}`}
                      className="flex items-center justify-between gap-2 px-4 py-3 text-sm hover:bg-slate-50"
                    >
                      <span className="truncate font-medium text-slate-800">{item.title}</span>
                      <ArrowRight className="h-3.5 w-3.5 shrink-0 text-slate-400" />
                    </Link>
                  ))}
                </div>
              </Card>
            </div>
          )}

          {recentAnalyses.length > 0 && (
            <div className="space-y-3">
              <div className="flex items-center justify-between">
                <h3 className="text-xs font-semibold uppercase tracking-wider text-slate-500">
                  Analisis Terakhir
                </h3>
                <Link to="/analysis" className="text-xs text-slate-500 hover:text-slate-900">
                  Semua
                </Link>
              </div>
              <Card>
                <div className="divide-y divide-slate-100">
                  {recentAnalyses.slice(0, 4).map((item) => (
                    <Link
                      key={item.id}
                      to={`/analysis/${item.id}`}
                      className="flex items-center justify-between gap-2 px-4 py-3 text-sm hover:bg-slate-50"
                    >
                      <span className="truncate font-medium text-slate-800">
                        {item.job_posting?.job_title || 'Analisis CV'}
                      </span>
                      <Badge variant="neutral">{Math.round(item.compatibility_score)}%</Badge>
                    </Link>
                  ))}
                </div>
              </Card>
            </div>
          )}
        </div>
      )}
    </div>
  )
}
