import { Briefcase, ExternalLink, Plus, Search, Trash2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { extractApiError } from '../../api/axios'
import { jobPostingApi } from '../../api/jobPostingApi'
import { Alert } from '../../components/common/Alert'
import { Button } from '../../components/common/Button'
import { Card, CardBody } from '../../components/common/Card'
import { EmptyState } from '../../components/common/EmptyState'

function formatDate(iso) {
  if (!iso) return '-'
  return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(new Date(iso))
}

export function JobListPage() {
  const [jobs, setJobs] = useState([])
  const [meta, setMeta] = useState(null)
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [deletingId, setDeletingId] = useState(null)

  useEffect(() => {
    let active = true
    const timer = setTimeout(() => {
      jobPostingApi
        .list({ search: search.trim() || undefined, page })
        .then((res) => {
          if (!active) return
          setJobs(res.data || [])
          setMeta(res.meta || null)
          setError('')
        })
        .catch((err) => {
          if (active) setError(extractApiError(err, 'Gagal memuat lowongan.').message)
        })
        .finally(() => {
          if (active) setLoading(false)
        })
    }, 200)

    return () => {
      active = false
      clearTimeout(timer)
    }
  }, [search, page])

  const handleDelete = async (job) => {
    if (!window.confirm(`Hapus lowongan "${job.job_title}"?`)) return
    setDeletingId(job.id)
    try {
      await jobPostingApi.remove(job.id)
      setJobs((prev) => prev.filter((item) => item.id !== job.id))
    } catch (err) {
      setError(extractApiError(err, 'Gagal menghapus lowongan.').message)
    } finally {
      setDeletingId(null)
    }
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-semibold tracking-tight text-slate-900">Lowongan</h1>
        <Link to="/jobs/new">
          <Button size="sm">
            <Plus className="h-4 w-4" />
            Tambah Lowongan
          </Button>
        </Link>
      </div>

      {error && <Alert variant="error">{error}</Alert>}

      <div className="relative">
        <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
        <input
          type="text"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value)
            setPage(1)
          }}
          placeholder="Cari posisi atau perusahaan..."
          className="w-full rounded-lg border border-slate-200 bg-white py-2 pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-400 focus:outline-none"
        />
      </div>

      {loading ? (
        <p className="text-sm text-slate-400">Memuat...</p>
      ) : jobs.length === 0 ? (
        <EmptyState
          icon={Briefcase}
          title="Belum ada lowongan"
          description="Simpan lowongan dari URL atau tempel deskripsi pekerjaan."
          action={
            <Link to="/jobs/new">
              <Button size="sm">Tambah Lowongan</Button>
            </Link>
          }
        />
      ) : (
        <div className="space-y-3">
          {jobs.map((job) => (
            <Card key={job.id}>
              <CardBody className="flex flex-wrap items-center justify-between gap-3 py-4">
                <div className="min-w-0">
                  <Link to={`/jobs/${job.id}`} className="block truncate text-sm font-semibold text-slate-900 hover:underline">
                    {job.job_title}
                  </Link>
                  <p className="mt-0.5 text-xs text-slate-500">
                    {job.company_name || 'Perusahaan'}
                    {job.location ? ` • ${job.location}` : ''} &bull; {formatDate(job.created_at)}
                  </p>
                </div>

                <div className="flex items-center gap-2">
                  <Link to={`/jobs/${job.id}`}>
                    <Button variant="secondary" size="sm">Detail</Button>
                  </Link>
                  {job.source_url && (
                    <a
                      href={job.source_url}
                      target="_blank"
                      rel="noreferrer"
                      className="rounded-lg border border-slate-200 bg-white p-1.5 text-slate-500 hover:bg-slate-50"
                      title="Buka tautan"
                    >
                      <ExternalLink className="h-4 w-4" />
                    </a>
                  )}
                  <Button
                    variant="ghost"
                    size="sm"
                    loading={deletingId === job.id}
                    onClick={() => handleDelete(job)}
                    className="text-slate-400 hover:bg-red-50 hover:text-red-600"
                  >
                    <Trash2 className="h-4 w-4" />
                  </Button>
                </div>
              </CardBody>
            </Card>
          ))}

          {meta && meta.last_page > 1 && (
            <div className="flex items-center justify-between pt-2 text-xs text-slate-500">
              <span>Halaman {meta.current_page} / {meta.last_page}</span>
              <div className="flex gap-2">
                <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                  Sebelumnya
                </Button>
                <Button variant="secondary" size="sm" disabled={page >= meta.last_page} onClick={() => setPage((p) => p + 1)}>
                  Berikutnya
                </Button>
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  )
}
