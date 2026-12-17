import {
  ArrowDown,
  ArrowLeft,
  ArrowUp,
  Columns,
  Download,
  Edit3,
  Eye,
  EyeOff,
  Save,
} from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { aiApi } from '../../api/aiApi'
import { extractApiError } from '../../api/axios'
import { Alert } from '../../components/common/Alert'
import { Button } from '../../components/common/Button'
import { Card, CardBody, CardHeader } from '../../components/common/Card'
import { Input } from '../../components/common/Input'
import { AtsCvPreview } from '../../components/cv/AtsCvPreview'
import { StructuredCvEditor } from '../../components/cv/StructuredCvEditor'

const SECTION_LABELS = {
  professional_summary: 'About Me',
  technical_skills: 'Technical Skills',
  projects: 'Project Experience',
  work_experience: 'Work Experience',
  internship_experience: 'Internship Experience',
  education: 'Education',
  currently_learning: 'Currently Learning',
  certifications: 'Certifications',
  organizations: 'Organizations',
  soft_skills: 'Soft Skills',
}

export function OptimizedCvEditorPage() {
  const { id } = useParams()

  const [record, setRecord] = useState(null)
  const [activeTab, setActiveTab] = useState('preview')
  const [title, setTitle] = useState('')
  const [templateName, setTemplateName] = useState('editorial_serif')
  const [sectionOrder, setSectionOrder] = useState([])
  const [hiddenSections, setHiddenSections] = useState([])
  const [content, setContent] = useState(null)

  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [downloading, setDownloading] = useState(false)
  const [error, setError] = useState('')
  const [statusMessage, setStatusMessage] = useState('')

  useEffect(() => {
    let active = true
    aiApi
      .getOptimizedCv(id)
      .then((res) => {
        if (!active) return
        const item = res.data
        setRecord(item)
        setTitle(item.title || '')
        setTemplateName(item.template_name || 'editorial_serif')
        setSectionOrder(item.section_order || Object.keys(SECTION_LABELS))
        setHiddenSections(item.hidden_sections || [])
        setContent(item.optimized_content || {})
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

  const moveSection = (index, direction) => {
    const targetIndex = index + direction
    if (targetIndex < 0 || targetIndex >= sectionOrder.length) return
    const next = [...sectionOrder]
    ;[next[index], next[targetIndex]] = [next[targetIndex], next[index]]
    setSectionOrder(next)
  }

  const toggleSectionVisibility = (key) => {
    setHiddenSections((prev) =>
      prev.includes(key) ? prev.filter((item) => item !== key) : [...prev, key]
    )
  }

  const handleSave = async () => {
    setSaving(true)
    setError('')
    setStatusMessage('')
    try {
      const response = await aiApi.updateOptimizedCv(id, {
        title,
        template_name: templateName,
        section_order: sectionOrder,
        hidden_sections: hiddenSections,
        optimized_content: content,
      })
      setRecord(response.data)
      setStatusMessage('Tersimpan.')
    } catch (err) {
      setError(extractApiError(err, 'Gagal menyimpan.').message)
    } finally {
      setSaving(false)
    }
  }

  const handleDownloadPdf = async () => {
    setDownloading(true)
    setError('')
    try {
      const filename = `${(title || 'cv-ats-friendly').toLowerCase().replace(/[^a-z0-9]+/g, '-')}.pdf`
      await aiApi.downloadExportPdf(record.id, filename)
    } catch (err) {
      setError(extractApiError(err, 'Gagal mengunduh PDF.').message)
    } finally {
      setDownloading(false)
    }
  }

  if (loading) return <p className="text-sm text-slate-400">Memuat...</p>
  if (!record || !content) return <Alert variant="error">{error || 'CV tidak ditemukan.'}</Alert>

  const before = record.original_snapshot || {}

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2 min-w-0">
          <Link to="/cvs?tab=optimized">
            <Button variant="ghost" size="sm">
              <ArrowLeft className="h-4 w-4" />
            </Button>
          </Link>
          <h1 className="truncate text-xl font-semibold tracking-tight text-slate-900">{title}</h1>
        </div>

        <div className="flex items-center gap-2">
          <Button variant="secondary" size="sm" loading={saving} onClick={handleSave}>
            <Save className="h-4 w-4" />
            Simpan
          </Button>
          <Button size="sm" loading={downloading} onClick={handleDownloadPdf}>
            <Download className="h-4 w-4" />
            Unduh PDF
          </Button>
        </div>
      </div>

      {statusMessage && <Alert variant="success">{statusMessage}</Alert>}
      {error && <Alert variant="error">{error}</Alert>}

      <div className="inline-flex flex-wrap rounded-lg border border-slate-200 bg-white p-1 text-xs font-medium">
        <button
          type="button"
          onClick={() => setActiveTab('preview')}
          className={`inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 ${
            activeTab === 'preview' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          <Eye className="h-3.5 w-3.5" />
          Preview
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('editor')}
          className={`inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 ${
            activeTab === 'editor' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          <Edit3 className="h-3.5 w-3.5" />
          Edit CV
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('compare')}
          className={`inline-flex items-center gap-1.5 rounded-md px-3.5 py-1.5 ${
            activeTab === 'compare' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
          }`}
        >
          <Columns className="h-3.5 w-3.5" />
          Before & After
        </button>
      </div>

      {activeTab === 'preview' && (
        <AtsCvPreview
          title={title}
          template={templateName}
          content={content}
          sectionOrder={sectionOrder}
          hiddenSections={hiddenSections}
        />
      )}

      {activeTab === 'editor' && (
        <div className="space-y-5">
          <Card>
            <CardBody className="space-y-4">
              <div className="grid gap-4 sm:grid-cols-2">
                <Input label="Judul" value={title} onChange={(e) => setTitle(e.target.value)} />
                <div className="space-y-1.5">
                  <label className="block text-sm font-medium text-slate-700">Template</label>
                  <select
                    value={templateName}
                    onChange={(e) => setTemplateName(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                  >
                    <option value="editorial_serif">Editorial Serif (Default)</option>
                    <option value="ats_classic">Classic Sans</option>
                    <option value="ats_modern">Modern Sans</option>
                  </select>
                </div>
              </div>

              <div className="grid gap-2 sm:grid-cols-3">
                {sectionOrder.map((key, idx) => {
                  const isHidden = hiddenSections.includes(key)
                  return (
                    <div
                      key={key}
                      className={`flex items-center justify-between rounded-lg border px-2.5 py-1.5 text-xs ${
                        isHidden ? 'border-slate-200 bg-slate-100 text-slate-400' : 'border-slate-200 bg-white text-slate-800'
                      }`}
                    >
                      <span className="truncate font-medium">{SECTION_LABELS[key] || key}</span>
                      <div className="flex items-center gap-0.5">
                        <button type="button" onClick={() => moveSection(idx, -1)} disabled={idx === 0} className="p-1 disabled:opacity-30">
                          <ArrowUp className="h-3 w-3" />
                        </button>
                        <button
                          type="button"
                          onClick={() => moveSection(idx, 1)}
                          disabled={idx === sectionOrder.length - 1}
                          className="p-1 disabled:opacity-30"
                        >
                          <ArrowDown className="h-3 w-3" />
                        </button>
                        <button type="button" onClick={() => toggleSectionVisibility(key)} className="p-1">
                          {isHidden ? <EyeOff className="h-3 w-3" /> : <Eye className="h-3 w-3" />}
                        </button>
                      </div>
                    </div>
                  )
                })}
              </div>
            </CardBody>
          </Card>

          <Card>
            <CardBody>
              <StructuredCvEditor data={content} onChange={setContent} />
            </CardBody>
          </Card>
        </div>
      )}

      {activeTab === 'compare' && (
        <div className="space-y-4">
          {record.selected_recommendations?.length > 0 && (
            <Card>
              <CardHeader title={`Saran yang Diterapkan (${record.selected_recommendations.length})`} />
              <CardBody>
                <ul className="space-y-2 text-xs text-slate-700">
                  {record.selected_recommendations.map((rec, idx) => (
                    <li key={idx} className="rounded-md bg-slate-50 px-3 py-2">
                      <p className="font-medium text-slate-900">{rec.title}</p>
                      {rec.user_note && <p className="mt-0.5 text-slate-600">Catatan Anda: {rec.user_note}</p>}
                    </li>
                  ))}
                </ul>
              </CardBody>
            </Card>
          )}

          {record.change_highlights?.length > 0 && (
            <Card>
              <CardHeader title="Ringkasan Perubahan" />
              <CardBody>
                <ul className="space-y-2 text-xs text-slate-700">
                  {record.change_highlights.map((item, idx) => (
                    <li key={idx}>
                      <span className="font-medium text-slate-900">{item.section}:</span> {item.what_changed}
                    </li>
                  ))}
                </ul>
              </CardBody>
            </Card>
          )}

          {record.clarification_questions?.length > 0 && (
            <Card>
              <CardHeader title="Detail yang Bisa Ditambahkan" />
              <CardBody>
                <ul className="list-disc space-y-1 pl-4 text-xs text-slate-700">
                  {record.clarification_questions.map((q, idx) => (
                    <li key={idx}>{q}</li>
                  ))}
                </ul>
              </CardBody>
            </Card>
          )}

          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <CardHeader title="Sebelum" />
              <CardBody className="space-y-3 text-xs text-slate-600">
                <p className="whitespace-pre-line">{before.professional_summary || '-'}</p>
                <p><strong>Skills:</strong> {(before.technical_skills || []).join(', ') || '-'}</p>
              </CardBody>
            </Card>
            <Card>
              <CardHeader title="Sesudah" />
              <CardBody className="space-y-3 text-xs text-slate-800">
                <p className="whitespace-pre-line">{content.professional_summary || '-'}</p>
                <p><strong>Skills:</strong> {(content.technical_skills || []).join(', ') || '-'}</p>
              </CardBody>
            </Card>
          </div>
        </div>
      )}
    </div>
  )
}
