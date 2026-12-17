const EDITORIAL_TITLES = {
  professional_summary: 'ABOUT ME',
  technical_skills: 'TECHNICAL SKILLS',
  projects: 'PROJECT EXPERIENCE',
  work_experience: 'WORK EXPERIENCE',
  internship_experience: 'INTERNSHIP EXPERIENCE',
  education: 'EDUCATION',
  currently_learning: 'CURRENTLY LEARNING',
  certifications: 'CERTIFICATIONS',
  organizations: 'ORGANIZATIONS',
  soft_skills: 'SOFT SKILLS',
}

const STANDARD_TITLES = {
  professional_summary: 'Professional Summary',
  technical_skills: 'Technical Skills',
  projects: 'Projects',
  work_experience: 'Work Experience',
  internship_experience: 'Internship Experience',
  education: 'Education',
  currently_learning: 'Currently Learning',
  certifications: 'Certifications',
  organizations: 'Organizations',
  soft_skills: 'Soft Skills',
}

function toBullets(text) {
  if (!text) return []
  return String(text)
    .split(/\r\n|\r|\n/)
    .map((line) => line.trim().replace(/^[-•*]+\s*/, ''))
    .filter(Boolean)
}

function stripProtocol(url) {
  return String(url || '').replace(/^https?:\/\/(www\.)?/i, '').trim()
}

export function AtsCvPreview({
  title,
  template = 'editorial_serif',
  content = {},
  sectionOrder = [],
  hiddenSections = [],
}) {
  const isEditorial = template === 'editorial_serif'
  const titles = isEditorial ? EDITORIAL_TITLES : STANDARD_TITLES
  const personal = content.personal_info || {}
  const skillGroups = content.skill_groups || []
  const hiddenSet = new Set(hiddenSections || [])

  const contactItems = []
  if (personal.location) contactItems.push({ text: personal.location, url: null })
  if (personal.email) contactItems.push({ text: personal.email, url: null })
  if (personal.phone) contactItems.push({ text: personal.phone, url: null })
  if (personal.github_url) contactItems.push({ text: stripProtocol(personal.github_url), url: personal.github_url })
  if (personal.linkedin_url) contactItems.push({ text: stripProtocol(personal.linkedin_url), url: personal.linkedin_url })
  if (personal.portfolio_url) contactItems.push({ text: personal.portfolio_url, url: personal.portfolio_url })

  const fontClass =
    template === 'editorial_serif'
      ? 'font-[Georgia,"Times_New_Roman",Times,serif]'
      : template === 'ats_modern'
        ? 'font-sans'
        : 'font-[Helvetica,Arial,sans-serif]'

  const sectionHeadingClass = isEditorial
    ? 'mb-2 border-b-[1.5px] border-[#1e3a5f] pb-0.5 text-[13px] font-bold uppercase tracking-wide text-black'
    : 'mb-1.5 border-b border-slate-300 pb-0.5 text-xs font-bold uppercase tracking-wider text-slate-900'

  return (
    <div
      className={`mx-auto max-w-[794px] rounded-lg border border-slate-200 bg-white p-8 text-black shadow-xs sm:p-11 ${fontClass}`}
    >
      {/* Header */}
      {isEditorial ? (
        <header className="mb-5 text-center">
          <h2 className="text-[26px] font-bold uppercase tracking-wider text-black">
            {personal.full_name || title || 'FULL NAME'}
          </h2>
          {personal.headline && (
            <p className="mt-0.5 text-sm italic text-neutral-900">{personal.headline}</p>
          )}
          {contactItems.length > 0 && (
            <p className="mt-1.5 text-xs leading-relaxed text-neutral-900">
              {contactItems.map((item, idx) => (
                <span key={idx}>
                  {idx > 0 && <span className="mx-1.5 text-neutral-500">|</span>}
                  {item.url ? (
                    <a
                      href={item.url}
                      target="_blank"
                      rel="noreferrer"
                      className="underline decoration-neutral-700"
                    >
                      {item.text}
                    </a>
                  ) : (
                    item.text
                  )}
                </span>
              ))}
            </p>
          )}
        </header>
      ) : (
        <header
          className={`mb-5 pb-3 ${
            template === 'ats_modern' ? 'border-b-2 border-slate-800' : 'border-b border-slate-400'
          }`}
        >
          <h2 className="text-2xl font-bold tracking-tight text-slate-950">
            {personal.full_name || title || 'Full Name'}
          </h2>
          {personal.headline && <p className="mt-0.5 text-sm text-slate-700">{personal.headline}</p>}
          {contactItems.length > 0 && (
            <p className="mt-1 text-xs text-slate-700">
              {contactItems.map((c) => c.text).join(' | ')}
            </p>
          )}
        </header>
      )}

      {/* Body Sections */}
      <div className="space-y-4 text-[13px] leading-[1.45]">
        {sectionOrder.map((key) => {
          if (hiddenSet.has(key)) return null

          if (key === 'professional_summary' && content.professional_summary) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <p className="whitespace-pre-line text-justify text-neutral-900">
                  {content.professional_summary}
                </p>
              </section>
            )
          }

          if (key === 'technical_skills' && (skillGroups.length > 0 || content.technical_skills?.length > 0)) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                {skillGroups.length > 0 ? (
                  <div className="space-y-1">
                    {skillGroups.map((group, idx) =>
                      group.category && group.items?.length > 0 ? (
                        <p key={idx}>
                          <strong className="font-bold">{group.category}:</strong>{' '}
                          {Array.isArray(group.items) ? group.items.join(', ') : group.items}
                        </p>
                      ) : null
                    )}
                  </div>
                ) : (
                  <p>{content.technical_skills.join(', ')}</p>
                )}
              </section>
            )
          }

          if (key === 'projects' && content.projects?.length > 0) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <div className="space-y-3.5">
                  {content.projects.map((item, idx) => {
                    const bullets = toBullets(item.description)
                    const url = (item.url || '').trim()
                    const urlLabel =
                      (item.url_label || '').trim() ||
                      (url.toLowerCase().includes('github.com') ? 'Source' : 'Live')
                    const metaText = (item.client_or_type || '').trim() || (item.role ? `Role: ${item.role}` : '')
                    const [metaLabel, ...metaRest] = metaText.split(':')

                    return (
                      <div key={idx}>
                        <p className="text-[13.5px]">
                          <strong className="font-bold">{item.name || 'Project'}</strong>
                          {item.tech_stack && (
                            <>
                              <span className="mx-1.5 text-neutral-500">|</span>
                              <span className="italic">{item.tech_stack}</span>
                            </>
                          )}
                        </p>
                        {metaText && (
                          <p className="mt-0.5 text-xs">
                            {metaRest.length > 0 ? (
                              <>
                                <strong>{metaLabel.trim()}:</strong> {metaRest.join(':').trim()}
                              </>
                            ) : (
                              <>
                                <strong>Type:</strong> {metaText}
                              </>
                            )}
                          </p>
                        )}
                        {bullets.length > 0 && (
                          <ul className="mt-1.5 list-disc space-y-0.5 pl-6">
                            {bullets.map((b, bIdx) => (
                              <li key={bIdx}>{b}</li>
                            ))}
                          </ul>
                        )}
                        {url && (
                          <p className="mt-1 text-xs">
                            <strong>{urlLabel}:</strong>{' '}
                            <a href={url} target="_blank" rel="noreferrer" className="underline">
                              {url}
                            </a>
                          </p>
                        )}
                      </div>
                    )
                  })}
                </div>
              </section>
            )
          }

          if (key === 'work_experience' && content.work_experience?.length > 0) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <div className="space-y-3">
                  {content.work_experience.map((item, idx) => {
                    const bullets = toBullets(item.description)
                    const meta = [item.period, item.location].filter(Boolean).join(' • ')
                    return (
                      <div key={idx}>
                        <p className="text-[13.5px]">
                          <strong className="font-bold">{item.role}</strong>
                          {item.company && (
                            <>
                              <span className="mx-1.5 text-neutral-500">|</span>
                              <span className="italic">{item.company}</span>
                            </>
                          )}
                        </p>
                        {meta && <p className="text-xs italic text-neutral-700">{meta}</p>}
                        {bullets.length > 0 && (
                          <ul className="mt-1 list-disc space-y-0.5 pl-6">
                            {bullets.map((b, bIdx) => (
                              <li key={bIdx}>{b}</li>
                            ))}
                          </ul>
                        )}
                      </div>
                    )
                  })}
                </div>
              </section>
            )
          }

          if (key === 'internship_experience' && content.internship_experience?.length > 0) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <div className="space-y-3">
                  {content.internship_experience.map((item, idx) => {
                    const bullets = toBullets(item.description)
                    return (
                      <div key={idx}>
                        <p className="text-[13.5px]">
                          <strong className="font-bold">{item.role}</strong>
                          {item.company && (
                            <>
                              <span className="mx-1.5 text-neutral-500">|</span>
                              <span className="italic">{item.company}</span>
                            </>
                          )}
                        </p>
                        {item.period && <p className="text-xs italic text-neutral-700">{item.period}</p>}
                        {bullets.length > 0 && (
                          <ul className="mt-1 list-disc space-y-0.5 pl-6">
                            {bullets.map((b, bIdx) => (
                              <li key={bIdx}>{b}</li>
                            ))}
                          </ul>
                        )}
                      </div>
                    )
                  })}
                </div>
              </section>
            )
          }

          if (key === 'education' && content.education?.length > 0) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <div className="space-y-2.5">
                  {content.education.map((item, idx) => {
                    const bullets = toBullets(item.notes)
                    const degree = [item.degree, item.field_of_study].filter(Boolean).join(' ')
                    const meta = [item.period, item.gpa ? `GPA: ${item.gpa}` : null].filter(Boolean).join(' | ')
                    return (
                      <div key={idx}>
                        <p className="text-[13.5px]">
                          <strong className="font-bold">{degree || item.institution}</strong>
                          {degree && item.institution ? ` - ${item.institution}` : ''}
                        </p>
                        {meta && <p className="text-xs italic text-neutral-700">{meta}</p>}
                        {bullets.length > 0 && (
                          <ul className="mt-1 list-disc space-y-0.5 pl-6">
                            {bullets.map((b, bIdx) => (
                              <li key={bIdx}>{b}</li>
                            ))}
                          </ul>
                        )}
                      </div>
                    )
                  })}
                </div>
              </section>
            )
          }

          if (key === 'currently_learning' && content.currently_learning?.length > 0) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <ul className="list-disc space-y-0.5 pl-6">
                  {content.currently_learning.map((item, idx) => (
                    <li key={idx}>{item}</li>
                  ))}
                </ul>
              </section>
            )
          }

          if (key === 'certifications' && content.certifications?.length > 0) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <ul className="list-disc space-y-0.5 pl-6">
                  {content.certifications.map((item, idx) => (
                    <li key={idx}>
                      <strong>{item.name}</strong>
                      {item.issuer ? ` - ${item.issuer}` : ''}
                      {item.year ? ` (${item.year})` : ''}
                    </li>
                  ))}
                </ul>
              </section>
            )
          }

          if (key === 'organizations' && content.organizations?.length > 0) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <div className="space-y-2.5">
                  {content.organizations.map((item, idx) => {
                    const bullets = toBullets(item.description)
                    return (
                      <div key={idx}>
                        <p className="text-[13.5px]">
                          <strong className="font-bold">{item.role}</strong>
                          {item.name && (
                            <>
                              <span className="mx-1.5 text-neutral-500">|</span>
                              <span className="italic">{item.name}</span>
                            </>
                          )}
                        </p>
                        {item.period && <p className="text-xs italic text-neutral-700">{item.period}</p>}
                        {bullets.length > 0 && (
                          <ul className="mt-1 list-disc space-y-0.5 pl-6">
                            {bullets.map((b, bIdx) => (
                              <li key={bIdx}>{b}</li>
                            ))}
                          </ul>
                        )}
                      </div>
                    )
                  })}
                </div>
              </section>
            )
          }

          if (key === 'soft_skills' && content.soft_skills?.length > 0) {
            return (
              <section key={key}>
                <h3 className={sectionHeadingClass}>{titles[key]}</h3>
                <p>{content.soft_skills.join(', ')}</p>
              </section>
            )
          }

          return null
        })}
      </div>
    </div>
  )
}
