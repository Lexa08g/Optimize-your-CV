import { ArrowRight, Plus, Trash2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { aiApi } from '../../api/aiApi'
import { extractApiError } from '../../api/axios'
import { Alert } from '../../components/common/Alert'
import { Badge } from '../../components/common/Badge'
import { Button } from '../../components/common/Button'
import { Card, CardBody } from '../../components/common/Card'

function formatDate(iso) {
  if (!iso) return '-'
  return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso))
}

function scoreVariant(score) {
  if (score >= 75) return 'success'
  if (score >= 50) return 'info'
  return 'warning'
}

export function AnalysisHubPage() {
  const [analyses, setAnalyses] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [deletingId, setDeletingId] = useState(null)

  useEffect(() => {
    let active = true
    aiApi
      .listAnalyses({ per_page: 30 })
      .then((res) => {
        if (active) setAnalyses(res.data || [])
      })
      .catch((err) => {
        if (active) setError(extractApiError(err, 'Gagal memuat riwayat analisis.').message)
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  const handleDelete = async (id) => {
    if (!window.confirm('Hapus hasil analisis ini?')) return
    setDeletingId(id)
    try {
      await aiApi.deleteAnalysis(id)
      setAnalyses((prev) => prev.filter((item) => item.id !== id))
    } catch (err) {
      setError(extractApiError(err, 'Gagal menghapus analisis.').message)
    } finally {
      setDeletingId(null)
    }
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-semibold tracking-tight text-slate-900">Riwayat Analisis</h1>
        <Link to="/">
          <Button size="sm">
            <Plus className="h-4 w-4" />
            Analisis Baru
          </Button>
        </Link>
      </div>

      {error && <Alert variant="error">{error}</Alert>}

      {loading ? (
        <p className="text-sm text-slate-400">Memuat...</p>
      ) : analyses.length === 0 ? (
        <Card>
          <CardBody className="py-10 text-center text-sm text-slate-500">
            Belum ada hasil analisis.
          </CardBody>
        </Card>
      ) : (
        <Card>
          <div className="divide-y divide-slate-100">
            {analyses.map((item) => (
              <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <Link
                      to={`/analysis/${item.id}`}
                      className="truncate text-sm font-semibold text-slate-900 hover:underline"
                    >
                      {item.cv_document?.title || 'CV'} → {item.job_posting?.job_title || 'Lowongan'}
                    </Link>
                    <Badge variant={scoreVariant(item.compatibility_score)}>
                      {Math.round(item.compatibility_score)}%
                    </Badge>
                  </div>
                  <p className="mt-0.5 text-xs text-slate-500">
                    {item.job_posting?.company_name ? `${item.job_posting.company_name} • ` : ''}
                    {formatDate(item.created_at)}
                  </p>
                </div>

                <div className="flex items-center gap-2">
                  <Link to={`/analysis/${item.id}`}>
                    <Button variant="secondary" size="sm">
                      Buka <ArrowRight className="h-3.5 w-3.5" />
                    </Button>
                  </Link>
                  <Button
                    variant="ghost"
                    size="sm"
                    loading={deletingId === item.id}
                    onClick={() => handleDelete(item.id)}
                    className="text-slate-400 hover:bg-red-50 hover:text-red-600"
                  >
                    <Trash2 className="h-4 w-4" />
                  </Button>
                </div>
              </div>
            ))}
          </div>
        </Card>
      )}
    </div>
  )
}
