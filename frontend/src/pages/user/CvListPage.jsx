import { Download, Edit3, FileText, Trash2, Upload, Wand2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { aiApi } from '../../api/aiApi'
import { extractApiError } from '../../api/axios'
import { cvApi } from '../../api/cvApi'
import { Alert } from '../../components/common/Alert'
import { Badge } from '../../components/common/Badge'
import { Button } from '../../components/common/Button'
import { Card, CardBody } from '../../components/common/Card'
import { EmptyState } from '../../components/common/EmptyState'

function formatDate(iso) {
  if (!iso) return '-'
  return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(new Date(iso))
}

export function CvListPage() {
  const [searchParams, setSearchParams] = useSearchParams()
  const activeTab = searchParams.get('tab') === 'optimized' ? 'optimized' : 'uploaded'

  const [cvs, setCvs] = useState([])
  const [optimizedCvs, setOptimizedCvs] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [deletingId, setDeletingId] = useState(null)
  const [downloadingKey, setDownloadingKey] = useState(null)

  useEffect(() => {
    let active = true
    Promise.all([cvApi.list(), aiApi.listOptimizedCvs()])
      .then(([cvRes, optRes]) => {
        if (!active) return
        setCvs(cvRes.data || [])
        setOptimizedCvs(optRes.data || [])
      })
      .catch((err) => {
        if (active) setError(extractApiError(err, 'Gagal memuat daftar CV.').message)
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  const handleDeleteCv = async (cv) => {
    if (!window.confirm(`Hapus CV "${cv.title}"?`)) return
    setDeletingId(`cv-${cv.id}`)
    try {
      await cvApi.remove(cv.id)
      setCvs((prev) => prev.filter((item) => item.id !== cv.id))
    } catch (err) {
      setError(extractApiError(err, 'Gagal menghapus CV.').message)
    } finally {
      setDeletingId(null)
    }
  }

  const handleDeleteOptimized = async (item) => {
    if (!window.confirm(`Hapus "${item.title}"?`)) return
    setDeletingId(`opt-${item.id}`)
    try {
      await aiApi.deleteOptimizedCv(item.id)
      setOptimizedCvs((prev) => prev.filter((x) => x.id !== item.id))
    } catch (err) {
      setError(extractApiError(err, 'Gagal menghapus CV.').message)
    } finally {
      setDeletingId(null)
    }
  }

  const handleDownloadCv = async (cv) => {
    setDownloadingKey(`cv-${cv.id}`)
    setError('')
    try {
      await cvApi.downloadFile(cv.id, cv.original_filename || `${cv.title}.${cv.file_extension}`)
    } catch (err) {
      setError(extractApiError(err, 'Gagal mengunduh file CV.').message)
    } finally {
      setDownloadingKey(null)
    }
  }

  const handleDownloadOptimizedPdf = async (item) => {
    setDownloadingKey(`opt-${item.id}`)
    setError('')
    try {
      const filename = `${(item.title || 'cv-ats').toLowerCase().replace(/[^a-z0-9]+/g, '-')}.pdf`
      await aiApi.downloadExportPdf(item.id, filename)
    } catch (err) {
      setError(extractApiError(err, 'Gagal mengunduh PDF.').message)
    } finally {
      setDownloadingKey(null)
    }
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-semibold tracking-tight text-slate-900">CV Saya</h1>
        <Link to="/cvs/upload">
          <Button size="sm">
            <Upload className="h-4 w-4" />
            Upload CV
          </Button>
        </Link>
      </div>

      <div className="inline-flex rounded-lg border border-slate-200 bg-white p-1 text-xs font-medium">
        <button
          type="button"
          onClick={() => setSearchParams({})}
          className={`rounded-md px-3.5 py-1.5 transition-colors ${
            activeTab === 'uploaded' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          CV Diunggah ({cvs.length})
        </button>
        <button
          type="button"
          onClick={() => setSearchParams({ tab: 'optimized' })}
          className={`rounded-md px-3.5 py-1.5 transition-colors ${
            activeTab === 'optimized' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          CV Teroptimasi ({optimizedCvs.length})
        </button>
      </div>

      {error && <Alert variant="error">{error}</Alert>}

      {loading ? (
        <p className="text-sm text-slate-400">Memuat...</p>
      ) : activeTab === 'uploaded' ? (
        cvs.length === 0 ? (
          <EmptyState
            icon={FileText}
            title="Belum ada CV"
            description="Unggah dokumen PDF atau DOCX untuk mulai."
            action={
              <Link to="/cvs/upload">
                <Button size="sm">Upload CV</Button>
              </Link>
            }
          />
        ) : (
          <div className="space-y-3">
            {cvs.map((cv) => (
              <Card key={cv.id}>
                <CardBody className="flex flex-wrap items-center justify-between gap-3 py-4">
                  <div className="min-w-0">
                    <div className="flex items-center gap-2">
                      <Link to={`/cvs/${cv.id}`} className="truncate text-sm font-semibold text-slate-900 hover:underline">
                        {cv.title}
                      </Link>
                      <Badge variant="neutral">{cv.file_extension?.toUpperCase()}</Badge>
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">
                      {cv.original_filename} &bull; {formatDate(cv.updated_at)}
                    </p>
                  </div>

                  <div className="flex items-center gap-2">
                    <Link to={`/cvs/${cv.id}`}>
                      <Button variant="secondary" size="sm">Edit</Button>
                    </Link>
                    <Button
                      variant="secondary"
                      size="sm"
                      loading={downloadingKey === `cv-${cv.id}`}
                      onClick={() => handleDownloadCv(cv)}
                      title="Unduh"
                    >
                      <Download className="h-4 w-4" />
                    </Button>
                    <Button
                      variant="ghost"
                      size="sm"
                      loading={deletingId === `cv-${cv.id}`}
                      onClick={() => handleDeleteCv(cv)}
                      className="text-slate-400 hover:bg-red-50 hover:text-red-600"
                    >
                      <Trash2 className="h-4 w-4" />
                    </Button>
                  </div>
                </CardBody>
              </Card>
            ))}
          </div>
        )
      ) : optimizedCvs.length === 0 ? (
        <EmptyState
          icon={Wand2}
          title="Belum ada CV teroptimasi"
          description="Jalankan analisis pada menu Buat CV untuk membuat versi CV yang disesuaikan."
          action={
            <Link to="/">
              <Button size="sm">Buat CV</Button>
            </Link>
          }
        />
      ) : (
        <div className="space-y-3">
          {optimizedCvs.map((item) => (
            <Card key={item.id}>
              <CardBody className="flex flex-wrap items-center justify-between gap-3 py-4">
                <div className="min-w-0">
                  <Link
                    to={`/optimized-cvs/${item.id}`}
                    className="block truncate text-sm font-semibold text-slate-900 hover:underline"
                  >
                    {item.title}
                  </Link>
                  <p className="mt-0.5 text-xs text-slate-500">
                    {item.job_posting?.job_title || '-'} &bull; {formatDate(item.updated_at)}
                  </p>
                </div>

                <div className="flex items-center gap-2">
                  <Link to={`/optimized-cvs/${item.id}`}>
                    <Button variant="secondary" size="sm">
                      <Edit3 className="h-3.5 w-3.5" />
                      Editor
                    </Button>
                  </Link>
                  <Button
                    size="sm"
                    loading={downloadingKey === `opt-${item.id}`}
                    onClick={() => handleDownloadOptimizedPdf(item)}
                  >
                    <Download className="h-3.5 w-3.5" />
                    PDF
                  </Button>
                  <Button
                    variant="ghost"
                    size="sm"
                    loading={deletingId === `opt-${item.id}`}
                    onClick={() => handleDeleteOptimized(item)}
                    className="text-slate-400 hover:bg-red-50 hover:text-red-600"
                  >
                    <Trash2 className="h-4 w-4" />
                  </Button>
                </div>
              </CardBody>
            </Card>
          ))}
        </div>
      )}
    </div>
  )
}
