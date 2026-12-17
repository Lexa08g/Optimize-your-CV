import { ArrowLeft, Check, CheckCircle2, HelpCircle, Plus, Sparkles, Wand2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { aiApi } from '../../api/aiApi'
import { extractApiError } from '../../api/axios'
import { Alert } from '../../components/common/Alert'
import { Badge } from '../../components/common/Badge'
import { Button } from '../../components/common/Button'
import { Card, CardBody, CardHeader } from '../../components/common/Card'
import { useApiKey } from '../../hooks/useApiKey'

const statusBadgeVariant = {
  SUPPORTED: 'success',
  'PARTIALLY SUPPORTED': 'info',
  'NEEDS CONFIRMATION': 'warning',
  'NOT FOUND': 'neutral',
}

const categoryLabels = {
  required_skills: 'Skill Wajib',
  preferred_skills: 'Skill Tambahan',
  experience: 'Pengalaman',
  education_qualifications: 'Pendidikan & Kualifikasi',
}

export function AnalysisDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { isConfigured, openModal } = useApiKey()

  const [analysis, setAnalysis] = useState(null)
  const [statusFilter, setStatusFilter] = useState('')
  const [selectedRecs, setSelectedRecs] = useState({})
  const [suggestingRecId, setSuggestingRecId] = useState(null)
  const [loading, setLoading] = useState(true)
  const [optimizing, setOptimizing] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    aiApi
      .getAnalysis(id)
      .then((res) => {
        if (!active) return
        setAnalysis(res.data)
      })
      .catch((err) => {
        if (active) setError(extractApiError(err, 'Gagal memuat analisis.').message)
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [id])

  const toggleRecommendation = (recId) => {
    setSelectedRecs((prev) => {
      if (prev[recId]) {
        const next = { ...prev }
        delete next[recId]
        return next
      }
      return {
        ...prev,
        [recId]: { id: recId, user_note: '' },
      }
    })
  }

  const updateRecNote = (recId, value) => {
    setSelectedRecs((prev) => ({
      ...prev,
      [recId]: { id: recId, user_note: value },
    }))
  }

  const handleSuggestAnswer = async (rec) => {
    if (!isConfigured) {
      openModal()
      return
    }
    setError('')
    setSuggestingRecId(rec.id)
    try {
      const currentNote = selectedRecs[rec.id]?.user_note || ''
      const res = await aiApi.suggestRecommendationAnswer(id, rec.id, currentNote)
      const answers = res.data?.suggested_answers || []

      setAnalysis((prev) => {
        if (!prev) return prev
        return {
          ...prev,
          recommendations: (prev.recommendations || []).map((item) =>
            item.id === rec.id ? { ...item, suggested_answers: answers } : item
          ),
        }
      })

      if (answers.length > 0 && !currentNote.trim()) {
        updateRecNote(rec.id, answers[0])
      }
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal membuat rekomendasi jawaban AI.')
      setError(parsed.message)
      if (parsed.status === 400 || parsed.status === 401) {
        openModal()
      }
    } finally {
      setSuggestingRecId(null)
    }
  }

  const toggleAllRecommendations = (recs) => {
    if (Object.keys(selectedRecs).length === recs.length) {
      setSelectedRecs({})
      return
    }
    const next = {}
    for (const rec of recs) {
      next[rec.id] = { id: rec.id, user_note: selectedRecs[rec.id]?.user_note || '' }
    }
    setSelectedRecs(next)
  }

  const handleOptimize = async () => {
    if (!isConfigured) {
      openModal()
      return
    }
    setError('')
    setOptimizing(true)
    try {
      const selectedPayload = Object.values(selectedRecs).map((item) => ({
        id: item.id,
        user_note: item.user_note?.trim() || null,
      }))
      const response = await aiApi.optimizeFromAnalysis(id, selectedPayload)
      navigate(`/optimized-cvs/${response.data.id}`)
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal mengoptimalkan CV.')
      const firstValidation = Object.values(parsed.errors || {})[0]?.[0]
      setError(firstValidation || parsed.message)
      if (parsed.status === 400 || parsed.status === 401) {
        openModal()
      }
    } finally {
      setOptimizing(false)
    }
  }

  if (loading) return <p className="text-sm text-slate-400">Memuat...</p>
  if (!analysis) return <Alert variant="error">{error || 'Analisis tidak ditemukan.'}</Alert>

  const breakdownCategories = analysis.score_breakdown?.categories || {}
  const matchingResults = analysis.matching_results || []
  const filteredMatching = statusFilter
    ? matchingResults.filter((m) => m.match_status === statusFilter)
    : matchingResults
  const recommendations = analysis.recommendations || []
  const gapSummary = analysis.gap_summary || {}
  const latestOptimized = analysis.optimized_cvs?.[analysis.optimized_cvs.length - 1]
  const selectedCount = Object.keys(selectedRecs).length

  const optimizeButtonLabel = optimizing
    ? 'Membuat CV...'
    : selectedCount > 0
      ? `Buat CV Teroptimasi (${selectedCount} saran)`
      : 'Buat CV Teroptimasi'

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <Link to="/">
            <Button variant="ghost" size="sm">
              <ArrowLeft className="h-4 w-4" />
            </Button>
          </Link>
          <div>
            <h1 className="text-xl font-semibold tracking-tight text-slate-900">
              {analysis.job_posting?.job_title}
            </h1>
            <p className="text-xs text-slate-500">
              {analysis.cv_document?.title}
              {analysis.job_posting?.company_name ? ` • ${analysis.job_posting.company_name}` : ''}
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {latestOptimized && (
            <Link to={`/optimized-cvs/${latestOptimized.id}`}>
              <Button variant="secondary" size="sm">Buka Editor</Button>
            </Link>
          )}
          <Button onClick={handleOptimize} loading={optimizing} size="sm">
            <Wand2 className="h-4 w-4" />
            {optimizeButtonLabel}
          </Button>
        </div>
      </div>

      {error && <Alert variant="error">{error}</Alert>}

      {/* Score + Breakdown */}
      <Card>
        <CardBody className="grid gap-6 md:grid-cols-3 md:items-center">
          <div className="rounded-lg bg-slate-50 p-5 text-center">
            <p className="text-xs text-slate-500">Kecocokan CV</p>
            <p className="mt-1 text-4xl font-semibold tracking-tight text-slate-900">
              {Math.round(analysis.compatibility_score)}%
            </p>
          </div>

          <div className="space-y-3 md:col-span-2">
            {analysis.summary && <p className="text-sm text-slate-700">{analysis.summary}</p>}
            <div className="grid grid-cols-2 gap-2.5">
              {Object.entries(breakdownCategories).map(([key, info]) => (
                <div key={key} className="rounded-lg border border-slate-100 bg-slate-50/50 px-3 py-2">
                  <div className="flex items-center justify-between text-xs text-slate-500">
                    <span>{categoryLabels[key] || key}</span>
                    <span>{info.base_weight}%</span>
                  </div>
                  <p className="mt-0.5 text-sm font-semibold text-slate-900">
                    {info.category_score !== null ? `${Math.round(info.category_score)}%` : '-'}
                  </p>
                </div>
              ))}
            </div>
          </div>
        </CardBody>
      </Card>

      {/* Strengths & Gaps */}
      {(gapSummary.strengths?.length > 0 || gapSummary.key_gaps?.length > 0) && (
        <div className="grid gap-4 md:grid-cols-2">
          <Card>
            <CardHeader title="Sudah Tercantum" />
            <CardBody>
              <ul className="space-y-2 text-sm text-slate-700">
                {(gapSummary.strengths || []).map((s, idx) => (
                  <li key={idx} className="flex items-start gap-2">
                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                    <span>{s}</span>
                  </li>
                ))}
              </ul>
            </CardBody>
          </Card>

          <Card>
            <CardHeader title="Perlu Dilengkapi" />
            <CardBody>
              <ul className="space-y-2 text-sm text-slate-700">
                {[...(gapSummary.key_gaps || []), ...(gapSummary.confirmation_needed || [])].map((g, idx) => (
                  <li key={idx} className="flex items-start gap-2">
                    <HelpCircle className="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
                    <span>{g}</span>
                  </li>
                ))}
              </ul>
            </CardBody>
          </Card>
        </div>
      )}

      {/* Matching */}
      <Card>
        <CardHeader
          title="Rincian Kecocokan"
          action={
            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700"
            >
              <option value="">Semua ({matchingResults.length})</option>
              <option value="SUPPORTED">Supported</option>
              <option value="PARTIALLY SUPPORTED">Partially Supported</option>
              <option value="NEEDS CONFIRMATION">Needs Confirmation</option>
              <option value="NOT FOUND">Not Found</option>
            </select>
          }
        />
        <div className="divide-y divide-slate-100">
          {filteredMatching.map((item) => (
            <div key={item.id} className="space-y-1.5 px-6 py-4">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-sm font-medium text-slate-900">{item.requirement_name}</span>
                <Badge variant={statusBadgeVariant[item.match_status] || 'neutral'}>
                  {item.match_status}
                </Badge>
              </div>
              {item.cv_evidence && (
                <p className="text-xs text-slate-600">
                  <span className="font-medium text-slate-700">Bukti:</span> {item.cv_evidence}
                </p>
              )}
              {item.recommendation && <p className="text-xs text-slate-500">{item.recommendation}</p>}
            </div>
          ))}
        </div>
      </Card>

      {/* Recommendations with Apply Toggle */}
      {recommendations.length > 0 && (
        <Card>
          <CardHeader
            title="Saran Perbaikan"
            description="Pilih saran yang sesuai dengan pengalaman nyata Anda agar ikut diterapkan saat optimasi CV."
            action={
              <button
                type="button"
                onClick={() => toggleAllRecommendations(recommendations)}
                className="text-xs font-medium text-slate-600 hover:text-slate-900 hover:underline"
              >
                {selectedCount === recommendations.length ? 'Batal pilih semua' : 'Pilih semua'}
              </button>
            }
          />
          <div className="divide-y divide-slate-100">
            {recommendations.map((rec) => {
              const isSelected = Boolean(selectedRecs[rec.id])
              return (
                <div
                  key={rec.id}
                  className={`space-y-2.5 px-6 py-4 transition-colors ${isSelected ? 'bg-slate-50/80' : ''}`}
                >
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0 flex-1 space-y-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <h3 className="text-sm font-medium text-slate-900">{rec.title}</h3>
                        <Badge variant={rec.priority === 'high' ? 'warning' : 'neutral'}>
                          {rec.priority}
                        </Badge>
                      </div>
                      <p className="text-xs text-slate-600">{rec.suggested_action}</p>
                      {rec.confirmation_question && (
                        <p className="text-xs text-amber-800">{rec.confirmation_question}</p>
                      )}
                    </div>

                    <Button
                      variant={isSelected ? 'primary' : 'secondary'}
                      size="sm"
                      onClick={() => toggleRecommendation(rec.id)}
                      className="shrink-0"
                    >
                      {isSelected ? (
                        <>
                          <Check className="h-3.5 w-3.5" />
                          Akan Diterapkan
                        </>
                      ) : (
                        <>
                          <Plus className="h-3.5 w-3.5" />
                          Terapkan
                        </>
                      )}
                    </Button>
                  </div>

                  {isSelected && (
                    <div className="space-y-2">
                      <div className="flex flex-wrap items-center gap-2">
                        <input
                          type="text"
                          value={selectedRecs[rec.id]?.user_note || ''}
                          onChange={(e) => updateRecNote(rec.id, e.target.value)}
                          placeholder={
                            rec.confirmation_question
                              ? 'Tulis jawaban atau detail nyata Anda di sini (opsional)...'
                              : 'Tambahkan detail spesifik yang ingin dicantumkan (opsional)...'
                          }
                          className="min-w-[220px] flex-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none"
                        />
                        <Button
                          variant="secondary"
                          size="sm"
                          loading={suggestingRecId === rec.id}
                          onClick={() => handleSuggestAnswer(rec)}
                          className="shrink-0"
                        >
                          <Sparkles className="h-3.5 w-3.5" />
                          Rekomendasi AI
                        </Button>
                      </div>

                      {rec.suggested_answers?.length > 0 && (
                        <div className="space-y-1.5">
                          <p className="text-[11px] text-slate-500">
                            Pilih rekomendasi jawaban (klik untuk mengisi, lalu sesuaikan jika perlu):
                          </p>
                          <div className="flex flex-wrap gap-1.5">
                            {rec.suggested_answers.map((option, idx) => {
                              const active = (selectedRecs[rec.id]?.user_note || '').trim() === option.trim()
                              return (
                                <button
                                  key={idx}
                                  type="button"
                                  onClick={() => updateRecNote(rec.id, option)}
                                  className={`rounded-lg border px-2.5 py-1.5 text-left text-xs transition-colors ${
                                    active
                                      ? 'border-slate-900 bg-slate-900 text-white'
                                      : 'border-slate-200 bg-white text-slate-700 hover:border-slate-400 hover:bg-slate-50'
                                  }`}
                                >
                                  {option}
                                </button>
                              )
                            })}
                          </div>
                        </div>
                      )}
                    </div>
                  )}
                </div>
              )
            })}
          </div>

          <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/60 px-6 py-3.5">
            <span className="text-xs text-slate-600">
              {selectedCount > 0
                ? `${selectedCount} saran perbaikan dipilih untuk diterapkan ke CV teroptimasi.`
                : 'Klik "Terapkan" pada saran di atas jika ingin memasukkannya ke CV teroptimasi.'}
            </span>
            <Button onClick={handleOptimize} loading={optimizing} size="sm">
              <Wand2 className="h-4 w-4" />
              {optimizeButtonLabel}
            </Button>
          </div>
        </Card>
      )}
    </div>
  )
}
