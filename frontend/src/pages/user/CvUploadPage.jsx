import { ArrowLeft, FileUp, Upload } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { extractApiError } from '../../api/axios'
import { cvApi } from '../../api/cvApi'
import { Alert } from '../../components/common/Alert'
import { Button } from '../../components/common/Button'
import { Card, CardBody } from '../../components/common/Card'
import { Input } from '../../components/common/Input'

export function CvUploadPage() {
  const navigate = useNavigate()
  const [title, setTitle] = useState('')
  const [file, setFile] = useState(null)
  const [errors, setErrors] = useState({})
  const [generalError, setGeneralError] = useState('')
  const [uploading, setUploading] = useState(false)

  const handleFileChange = (event) => {
    const selected = event.target.files?.[0] || null
    setFile(selected)
    if (selected && !title) {
      setTitle(selected.name.replace(/\.(pdf|docx)$/i, ''))
    }
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    setErrors({})
    setGeneralError('')

    if (!file) {
      setErrors({ file: ['Pilih file PDF atau DOCX terlebih dahulu.'] })
      return
    }

    setUploading(true)
    try {
      const response = await cvApi.upload({ file, title })
      navigate(`/cvs/${response.data.id}`, { replace: true })
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal mengunggah CV.')
      setErrors(parsed.errors)
      if (!Object.keys(parsed.errors).length) {
        setGeneralError(parsed.message)
      }
    } finally {
      setUploading(false)
    }
  }

  return (
    <div className="space-y-5">
      <div className="flex items-center gap-2">
        <Link to="/cvs">
          <Button variant="ghost" size="sm">
            <ArrowLeft className="h-4 w-4" />
          </Button>
        </Link>
        <h1 className="text-xl font-semibold tracking-tight text-slate-900">Upload CV</h1>
      </div>

      <Card>
        <CardBody>
          <form onSubmit={handleSubmit} className="space-y-4">
            {generalError && <Alert variant="error">{generalError}</Alert>}

            <Input
              id="title"
              label="Nama CV"
              placeholder="Contoh: CV Backend Developer"
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              error={errors.title}
            />

            <div className="space-y-1.5">
              <label htmlFor="cv-file" className="block text-sm font-medium text-slate-700">
                File (PDF / DOCX, maks. 5 MB)
              </label>
              <label
                htmlFor="cv-file"
                className="flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-8 text-center transition-colors hover:border-slate-400"
              >
                <FileUp className="mb-2 h-7 w-7 text-slate-400" />
                <span className="text-sm font-medium text-slate-800">
                  {file ? file.name : 'Klik untuk memilih file'}
                </span>
                <input
                  id="cv-file"
                  type="file"
                  accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                  onChange={handleFileChange}
                  className="sr-only"
                />
              </label>
              {errors.file && <p className="text-xs text-red-600">{errors.file[0]}</p>}
            </div>

            <div className="flex justify-end gap-2 pt-2">
              <Link to="/cvs">
                <Button variant="secondary">Batal</Button>
              </Link>
              <Button type="submit" loading={uploading}>
                <Upload className="h-4 w-4" />
                Unggah
              </Button>
            </div>
          </form>
        </CardBody>
      </Card>
    </div>
  )
}
