import { Plus, Trash2 } from 'lucide-react'
import { Button } from '../common/Button'
import { Input } from '../common/Input'
import { TagInput } from '../common/TagInput'

function ArraySection({ title, items = [], onChange, fields, emptyItem, addLabel }) {
  const handleItemChange = (index, key, val) => {
    const next = items.map((item, idx) => (idx === index ? { ...item, [key]: val } : item))
    onChange(next)
  }

  const handleAdd = () => {
    onChange([...items, { ...emptyItem }])
  }

  const handleRemove = (index) => {
    onChange(items.filter((_, idx) => idx !== index))
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-semibold text-slate-900">{title}</h3>
        <Button variant="secondary" size="sm" onClick={handleAdd}>
          <Plus className="h-3.5 w-3.5" />
          {addLabel}
        </Button>
      </div>

      {items.length === 0 ? (
        <p className="rounded-lg border border-dashed border-slate-300 bg-slate-50/70 px-4 py-5 text-center text-xs text-slate-500">
          Belum ada data {title.toLowerCase()}.
        </p>
      ) : (
        <div className="space-y-4">
          {items.map((item, index) => (
            <div key={index} className="rounded-lg border border-slate-200 bg-slate-50/50 p-4">
              <div className="mb-3 flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-500">
                  {title} #{index + 1}
                </span>
                <button
                  type="button"
                  onClick={() => handleRemove(index)}
                  className="inline-flex items-center gap-1 text-xs font-medium text-red-600 hover:text-red-700"
                >
                  <Trash2 className="h-3.5 w-3.5" />
                  Hapus
                </button>
              </div>
              <div className="grid gap-3 sm:grid-cols-2">
                {fields.map((field) =>
                  field.type === 'textarea' ? (
                    <div key={field.key} className="space-y-1 sm:col-span-2">
                      <label className="block text-xs font-medium text-slate-700">
                        {field.label}
                      </label>
                      <textarea
                        rows={3}
                        placeholder={field.placeholder}
                        value={item[field.key] || ''}
                        onChange={(e) => handleItemChange(index, field.key, e.target.value)}
                        className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                      />
                    </div>
                  ) : (
                    <Input
                      key={field.key}
                      label={field.label}
                      placeholder={field.placeholder}
                      value={item[field.key] || ''}
                      onChange={(e) => handleItemChange(index, field.key, e.target.value)}
                    />
                  )
                )}
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

function SkillGroupsEditor({ groups = [], onChange }) {
  const handleAdd = () => {
    onChange([...groups, { category: '', items: [] }])
  }

  const handleRemove = (index) => {
    onChange(groups.filter((_, idx) => idx !== index))
  }

  const handleCategoryChange = (index, value) => {
    onChange(groups.map((g, idx) => (idx === index ? { ...g, category: value } : g)))
  }

  const handleItemsChange = (index, rawValue) => {
    const items = rawValue
      .split(',')
      .map((s) => s.trim())
      .filter(Boolean)
    onChange(groups.map((g, idx) => (idx === index ? { ...g, items } : g)))
  }

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-semibold text-slate-900">Technical Skills (Per Kategori)</h3>
        <Button variant="secondary" size="sm" onClick={handleAdd}>
          <Plus className="h-3.5 w-3.5" />
          Tambah Kategori
        </Button>
      </div>

      {groups.length > 0 && (
        <div className="space-y-2.5">
          {groups.map((group, index) => (
            <div key={index} className="grid gap-2 rounded-lg border border-slate-200 bg-slate-50/50 p-3 sm:grid-cols-12 sm:items-end">
              <div className="sm:col-span-4">
                <Input
                  label="Kategori"
                  placeholder="Programming Languages"
                  value={group.category || ''}
                  onChange={(e) => handleCategoryChange(index, e.target.value)}
                />
              </div>
              <div className="sm:col-span-7">
                <Input
                  label="Daftar Skill (pisahkan koma)"
                  placeholder="Golang, JavaScript, PHP, Bash"
                  value={Array.isArray(group.items) ? group.items.join(', ') : group.items || ''}
                  onChange={(e) => handleItemsChange(index, e.target.value)}
                />
              </div>
              <div className="flex justify-end sm:col-span-1">
                <button
                  type="button"
                  onClick={() => handleRemove(index)}
                  className="rounded-md p-2 text-red-600 hover:bg-red-50"
                  title="Hapus kategori"
                >
                  <Trash2 className="h-4 w-4" />
                </button>
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

export function StructuredCvEditor({ data, onChange }) {
  const updateField = (key, value) => {
    onChange({ ...data, [key]: value })
  }

  const updatePersonalInfo = (key, value) => {
    onChange({
      ...data,
      personal_info: {
        ...(data.personal_info || {}),
        [key]: value,
      },
    })
  }

  return (
    <div className="space-y-8">
      {/* Personal Information */}
      <section className="space-y-3">
        <h3 className="text-sm font-semibold text-slate-900">Informasi Pribadi</h3>
        <div className="grid gap-3 sm:grid-cols-2">
          <Input
            label="Nama Lengkap"
            placeholder="ASEP NURDIN"
            value={data.personal_info?.full_name || ''}
            onChange={(e) => updatePersonalInfo('full_name', e.target.value)}
          />
          <Input
            label="Headline / Peran"
            placeholder="Backend Developer • DevOps Enthusiast"
            value={data.personal_info?.headline || ''}
            onChange={(e) => updatePersonalInfo('headline', e.target.value)}
          />
          <Input
            label="Email"
            type="email"
            placeholder="nama@email.com"
            value={data.personal_info?.email || ''}
            onChange={(e) => updatePersonalInfo('email', e.target.value)}
          />
          <Input
            label="Telepon"
            placeholder="+62 812-xxxx-xxxx"
            value={data.personal_info?.phone || ''}
            onChange={(e) => updatePersonalInfo('phone', e.target.value)}
          />
          <Input
            label="Lokasi"
            placeholder="Singaraja, Bali"
            value={data.personal_info?.location || ''}
            onChange={(e) => updatePersonalInfo('location', e.target.value)}
          />
          <Input
            label="GitHub URL"
            placeholder="https://github.com/username"
            value={data.personal_info?.github_url || ''}
            onChange={(e) => updatePersonalInfo('github_url', e.target.value)}
          />
          <Input
            label="LinkedIn URL"
            placeholder="https://linkedin.com/in/username"
            value={data.personal_info?.linkedin_url || ''}
            onChange={(e) => updatePersonalInfo('linkedin_url', e.target.value)}
          />
          <Input
            label="Portfolio / Website URL"
            placeholder="https://websiteanda.site/"
            value={data.personal_info?.portfolio_url || ''}
            onChange={(e) => updatePersonalInfo('portfolio_url', e.target.value)}
          />
        </div>
      </section>

      {/* About Me */}
      <section className="space-y-2 border-t border-slate-200 pt-6">
        <label className="block text-sm font-semibold text-slate-900">About Me / Ringkasan</label>
        <textarea
          rows={4}
          placeholder="Ringkasan singkat pengalaman dan bidang keahlian..."
          value={data.professional_summary || ''}
          onChange={(e) => updateField('professional_summary', e.target.value)}
          className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none focus:ring-2 focus:ring-slate-900/10"
        />
      </section>

      {/* Skill Groups + Flat Technical/Soft Skills */}
      <section className="space-y-5 border-t border-slate-200 pt-6">
        <SkillGroupsEditor
          groups={data.skill_groups || []}
          onChange={(val) => updateField('skill_groups', val)}
        />
        <div className="grid gap-6 sm:grid-cols-2">
          <TagInput
            label="Skill Teknis (Daftar Umum)"
            value={data.technical_skills || []}
            onChange={(val) => updateField('technical_skills', val)}
            placeholder="Golang, Laravel, React, MySQL, Docker"
          />
          <TagInput
            label="Soft Skills"
            value={data.soft_skills || []}
            onChange={(val) => updateField('soft_skills', val)}
            placeholder="Komunikasi, Problem Solving"
          />
        </div>
      </section>

      {/* Projects */}
      <section className="border-t border-slate-200 pt-6">
        <ArraySection
          title="Project Experience"
          items={data.projects || []}
          onChange={(val) => updateField('projects', val)}
          addLabel="Tambah Proyek"
          emptyItem={{ name: '', tech_stack: '', client_or_type: '', url_label: 'Source', url: '', description: '' }}
          fields={[
            { key: 'name', label: 'Nama Proyek', placeholder: 'Microservices Application' },
            { key: 'tech_stack', label: 'Tech Stack (Italic)', placeholder: 'Golang, Docker, Nginx, PostgreSQL' },
            { key: 'client_or_type', label: 'Client / Type', placeholder: 'Type: Learning Project atau Client: PT ABC (2025)' },
            { key: 'url', label: 'URL Live / Source', placeholder: 'https://github.com/...' },
            { key: 'description', label: 'Poin Deskripsi (1 baris = 1 bullet)', type: 'textarea', placeholder: '- Merancang REST API menggunakan Laravel...\n- Mengoptimalkan query MySQL...' },
          ]}
        />
      </section>

      {/* Work Experience */}
      <section className="border-t border-slate-200 pt-6">
        <ArraySection
          title="Work Experience"
          items={data.work_experience || []}
          onChange={(val) => updateField('work_experience', val)}
          addLabel="Tambah Pengalaman Kerja"
          emptyItem={{ company: '', role: '', location: '', period: '', description: '' }}
          fields={[
            { key: 'role', label: 'Posisi', placeholder: 'Backend Developer' },
            { key: 'company', label: 'Perusahaan', placeholder: 'PT Teknologi Nusantara' },
            { key: 'period', label: 'Periode', placeholder: 'Jan 2024 - Sekarang' },
            { key: 'location', label: 'Lokasi', placeholder: 'Jakarta / Remote' },
            { key: 'description', label: 'Poin Tanggung Jawab (1 baris = 1 bullet)', type: 'textarea', placeholder: '- Membangun 15 endpoint REST API...' },
          ]}
        />
      </section>

      {/* Internship Experience */}
      <section className="border-t border-slate-200 pt-6">
        <ArraySection
          title="Internship Experience"
          items={data.internship_experience || []}
          onChange={(val) => updateField('internship_experience', val)}
          addLabel="Tambah Magang"
          emptyItem={{ company: '', role: '', period: '', description: '' }}
          fields={[
            { key: 'role', label: 'Posisi Magang', placeholder: 'Frontend Engineer Intern' },
            { key: 'company', label: 'Perusahaan', placeholder: 'PT Digital Solusi' },
            { key: 'period', label: 'Periode', placeholder: 'Agu 2024 - Des 2024' },
            { key: 'description', label: 'Poin Kontribusi (1 baris = 1 bullet)', type: 'textarea', placeholder: '- Membangun komponen dashboard...' },
          ]}
        />
      </section>

      {/* Education */}
      <section className="border-t border-slate-200 pt-6">
        <ArraySection
          title="Education"
          items={data.education || []}
          onChange={(val) => updateField('education', val)}
          addLabel="Tambah Pendidikan"
          emptyItem={{ institution: '', degree: '', field_of_study: '', period: '', gpa: '', notes: '' }}
          fields={[
            { key: 'degree', label: 'Gelar / Jenjang', placeholder: 'Bachelor of Computer Science' },
            { key: 'institution', label: 'Institusi / Universitas', placeholder: 'Universitas Pendidikan Ganesha, Bali' },
            { key: 'field_of_study', label: 'Program Studi (Opsional)', placeholder: 'Teknik Informatika' },
            { key: 'period', label: 'Periode', placeholder: '2024 - present (4th Semester)' },
            { key: 'gpa', label: 'IPK / GPA (Opsional)', placeholder: '3.75 / 4.00' },
            { key: 'notes', label: 'Catatan (1 baris = 1 bullet)', type: 'textarea', placeholder: '- Fokus studi: software engineering & computer networking' },
          ]}
        />
      </section>

      {/* Currently Learning */}
      <section className="border-t border-slate-200 pt-6">
        <TagInput
          label="Currently Learning (Opsional)"
          value={data.currently_learning || []}
          onChange={(val) => updateField('currently_learning', val)}
          placeholder="Kubernetes - container orchestration and deployment strategies"
        />
      </section>

      {/* Certifications */}
      <section className="border-t border-slate-200 pt-6">
        <ArraySection
          title="Certifications"
          items={data.certifications || []}
          onChange={(val) => updateField('certifications', val)}
          addLabel="Tambah Sertifikasi"
          emptyItem={{ name: '', issuer: '', year: '', credential_url: '' }}
          fields={[
            { key: 'name', label: 'Nama Sertifikasi', placeholder: 'AWS Certified Cloud Practitioner' },
            { key: 'issuer', label: 'Penerbit', placeholder: 'Amazon Web Services' },
            { key: 'year', label: 'Tahun', placeholder: '2025' },
            { key: 'credential_url', label: 'URL Kredensial', placeholder: 'https://...' },
          ]}
        />
      </section>

      {/* Organizations */}
      <section className="border-t border-slate-200 pt-6">
        <ArraySection
          title="Organizations"
          items={data.organizations || []}
          onChange={(val) => updateField('organizations', val)}
          addLabel="Tambah Organisasi"
          emptyItem={{ name: '', role: '', period: '', description: '' }}
          fields={[
            { key: 'role', label: 'Jabatan', placeholder: 'Kepala Divisi Teknologi' },
            { key: 'name', label: 'Nama Organisasi', placeholder: 'Himpunan Mahasiswa Informatika' },
            { key: 'period', label: 'Periode', placeholder: '2023 - 2024' },
            { key: 'description', label: 'Deskripsi (1 baris = 1 bullet)', type: 'textarea', placeholder: '- Mengelola website acara...' },
          ]}
        />
      </section>
    </div>
  )
}
