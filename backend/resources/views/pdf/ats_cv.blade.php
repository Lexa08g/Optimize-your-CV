<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: 16mm 18mm 16mm 18mm;
        }
        @php
            $isEditorial = $template === 'editorial_serif';
            $fontFamily = match ($template) {
                'editorial_serif' => '"Times New Roman", Times, Georgia, serif',
                'ats_modern' => 'DejaVu Sans, Helvetica, Arial, sans-serif',
                default => 'Helvetica, Arial, sans-serif',
            };
        @endphp
        body {
            font-family: {!! $fontFamily !!};
            font-size: {{ $isEditorial ? '10.2pt' : '10pt' }};
            line-height: {{ $isEditorial ? '1.38' : '1.42' }};
            color: #000000;
            margin: 0;
            padding: 0;
        }

        /* Header */
        .header-editorial {
            text-align: center;
            margin-bottom: 14px;
        }
        .header-editorial .name {
            font-size: 20pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin: 0 0 4px 0;
            color: #000000;
        }
        .header-editorial .headline {
            font-size: 10.8pt;
            font-style: italic;
            margin: 0 0 5px 0;
            color: #111111;
        }
        .header-editorial .contact {
            font-size: 9.2pt;
            margin: 0;
            color: #111111;
            line-height: 1.45;
        }
        .header-editorial .contact a {
            color: #111111;
            text-decoration: underline;
        }

        .header-standard {
            margin-bottom: 14px;
            padding-bottom: 8px;
            border-bottom: {{ $template === 'ats_modern' ? '1.5px solid #1e293b' : '1px solid #374151' }};
        }
        .header-standard .name {
            font-size: 18pt;
            font-weight: bold;
            margin: 0 0 3px 0;
            color: #0f172a;
        }
        .header-standard .headline {
            font-size: 10pt;
            color: #334155;
            margin: 0 0 4px 0;
        }
        .header-standard .contact {
            font-size: 9.2pt;
            color: #374151;
            margin: 0;
        }

        /* Sections */
        .section {
            margin-bottom: 12px;
        }
        .section-title {
            font-size: 10.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #000000;
            border-bottom: {{ $isEditorial ? '1.2px solid #1e3a5f' : '1px solid #cbd5e1' }};
            padding-bottom: 2px;
            margin: 0 0 7px 0;
        }

        /* Skills */
        .skill-row {
            margin: 0 0 3px 0;
        }
        .skill-cat {
            font-weight: bold;
        }

        /* Entries */
        .entry {
            margin-bottom: 9px;
            page-break-inside: avoid;
        }
        .entry-title-line {
            margin: 0 0 2px 0;
            font-size: 10.3pt;
        }
        .entry-title {
            font-weight: bold;
            color: #000000;
        }
        .entry-sep {
            color: #333333;
            padding: 0 3px;
        }
        .entry-tech {
            font-style: italic;
            color: #111111;
        }
        .entry-meta {
            margin: 0 0 4px 0;
            font-size: 9.6pt;
            color: #111111;
        }
        .entry-meta-italic {
            margin: 0 0 4px 0;
            font-size: 9.6pt;
            font-style: italic;
            color: #222222;
        }
        .entry-link {
            margin: 3px 0 0 0;
            font-size: 9.5pt;
        }
        .entry-link a {
            color: #000000;
            text-decoration: underline;
        }

        p {
            margin: 0 0 4px 0;
        }
        ul.bullets {
            margin: 3px 0 3px 18px;
            padding: 0;
        }
        ul.bullets li {
            margin-bottom: 2px;
        }
    </style>
</head>
<body>
@php
    $personal = $content['personal_info'] ?? [];
    $skillGroups = $content['skill_groups'] ?? [];
    $hidden = $hiddenSections ?? [];

    $sectionTitles = $isEditorial
        ? [
            'professional_summary' => 'ABOUT ME',
            'technical_skills' => 'TECHNICAL SKILLS',
            'projects' => 'PROJECT EXPERIENCE',
            'work_experience' => 'WORK EXPERIENCE',
            'internship_experience' => 'INTERNSHIP EXPERIENCE',
            'education' => 'EDUCATION',
            'currently_learning' => 'CURRENTLY LEARNING',
            'certifications' => 'CERTIFICATIONS',
            'organizations' => 'ORGANIZATIONS',
            'soft_skills' => 'SOFT SKILLS',
        ]
        : [
            'professional_summary' => 'Professional Summary',
            'technical_skills' => 'Technical Skills',
            'projects' => 'Projects',
            'work_experience' => 'Work Experience',
            'internship_experience' => 'Internship Experience',
            'education' => 'Education',
            'currently_learning' => 'Currently Learning',
            'certifications' => 'Certifications',
            'organizations' => 'Organizations',
            'soft_skills' => 'Soft Skills',
        ];

    $toBullets = function (?string $text): array {
        if (!$text) return [];
        $lines = preg_split('/\r\n|\r|\n/', trim($text)) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $clean = trim(preg_replace('/^[\-\•\*\x{2022}]+\s*/u', '', trim($line)) ?? '');
            if ($clean !== '') {
                $out[] = $clean;
            }
        }
        return $out;
    };

    $formatLinkDisplay = function (string $url): string {
        return preg_replace('#^https?://(www\.)?#i', '', trim($url)) ?? trim($url);
    };

    $contactItems = [];
    if (!empty($personal['location'])) $contactItems[] = ['text' => $personal['location'], 'url' => null];
    if (!empty($personal['email'])) $contactItems[] = ['text' => $personal['email'], 'url' => null];
    if (!empty($personal['phone'])) $contactItems[] = ['text' => $personal['phone'], 'url' => null];
    if (!empty($personal['github_url'])) $contactItems[] = ['text' => $formatLinkDisplay($personal['github_url']), 'url' => $personal['github_url']];
    if (!empty($personal['linkedin_url'])) $contactItems[] = ['text' => $formatLinkDisplay($personal['linkedin_url']), 'url' => $personal['linkedin_url']];
    if (!empty($personal['portfolio_url'])) $contactItems[] = ['text' => $personal['portfolio_url'], 'url' => $personal['portfolio_url']];
@endphp

<div class="{{ $isEditorial ? 'header-editorial' : 'header-standard' }}">
    <h1 class="name">{{ $personal['full_name'] ?: $title }}</h1>
    @if(!empty($personal['headline']))
        <p class="headline">{{ $personal['headline'] }}</p>
    @endif
    @if(!empty($contactItems))
        <p class="contact">
            @foreach($contactItems as $idx => $item)
                @if($idx > 0) | @endif
                @if($item['url'])
                    <a href="{{ $item['url'] }}">{{ $item['text'] }}</a>
                @else
                    {{ $item['text'] }}
                @endif
            @endforeach
        </p>
    @endif
</div>

@foreach($sectionOrder as $sectionKey)
    @if(in_array($sectionKey, $hidden, true))
        @continue
    @endif

    @if($sectionKey === 'professional_summary' && !empty($content['professional_summary']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'ABOUT ME' }}</h2>
            <p style="white-space: pre-line; text-align: justify;">{{ $content['professional_summary'] }}</p>
        </div>

    @elseif($sectionKey === 'technical_skills' && (!empty($skillGroups) || !empty($content['technical_skills'])))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'TECHNICAL SKILLS' }}</h2>
            @if(!empty($skillGroups))
                @foreach($skillGroups as $group)
                    @if(!empty($group['category']) && !empty($group['items']))
                        <p class="skill-row">
                            <span class="skill-cat">{{ $group['category'] }}:</span>
                            {{ is_array($group['items']) ? implode(', ', $group['items']) : $group['items'] }}
                        </p>
                    @endif
                @endforeach
            @else
                <p>{{ implode(', ', $content['technical_skills']) }}</p>
            @endif
        </div>

    @elseif($sectionKey === 'projects' && !empty($content['projects']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'PROJECT EXPERIENCE' }}</h2>
            @foreach($content['projects'] as $item)
                @php
                    $bullets = $toBullets($item['description'] ?? '');
                    $url = trim((string) ($item['url'] ?? ''));
                    $urlLabel = trim((string) ($item['url_label'] ?? ''));
                    if ($urlLabel === '' && $url !== '') {
                        $urlLabel = str_contains(strtolower($url), 'github.com') ? 'Source' : 'Live';
                    }
                    $metaText = trim((string) ($item['client_or_type'] ?? ''));
                    if ($metaText === '' && !empty($item['role'])) {
                        $metaText = 'Role: ' . $item['role'];
                    }
                @endphp
                <div class="entry">
                    <p class="entry-title-line">
                        <span class="entry-title">{{ $item['name'] ?? 'Project' }}</span>
                        @if(!empty($item['tech_stack']))
                            <span class="entry-sep">|</span>
                            <span class="entry-tech">{{ $item['tech_stack'] }}</span>
                        @endif
                    </p>
                    @if($metaText !== '')
                        @if(str_contains($metaText, ':'))
                            @php [$mLabel, $mVal] = explode(':', $metaText, 2); @endphp
                            <p class="entry-meta"><strong>{{ trim($mLabel) }}:</strong> {{ trim($mVal) }}</p>
                        @else
                            <p class="entry-meta"><strong>Type:</strong> {{ $metaText }}</p>
                        @endif
                    @endif
                    @if(!empty($bullets))
                        <ul class="bullets">
                            @foreach($bullets as $b)
                                <li>{{ $b }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if($url !== '')
                        <p class="entry-link"><strong>{{ $urlLabel }}:</strong> <a href="{{ $url }}">{{ $url }}</a></p>
                    @endif
                </div>
            @endforeach
        </div>

    @elseif($sectionKey === 'work_experience' && !empty($content['work_experience']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'WORK EXPERIENCE' }}</h2>
            @foreach($content['work_experience'] as $item)
                @php $bullets = $toBullets($item['description'] ?? ''); @endphp
                <div class="entry">
                    <p class="entry-title-line">
                        <span class="entry-title">{{ $item['role'] ?? '' }}</span>
                        @if(!empty($item['company']))
                            <span class="entry-sep">|</span>
                            <span class="entry-tech">{{ $item['company'] }}</span>
                        @endif
                    </p>
                    @php $metaParts = array_filter([$item['period'] ?? null, $item['location'] ?? null]); @endphp
                    @if(!empty($metaParts))
                        <p class="entry-meta-italic">{{ implode(' • ', $metaParts) }}</p>
                    @endif
                    @if(!empty($bullets))
                        <ul class="bullets">
                            @foreach($bullets as $b)
                                <li>{{ $b }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>

    @elseif($sectionKey === 'internship_experience' && !empty($content['internship_experience']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'INTERNSHIP EXPERIENCE' }}</h2>
            @foreach($content['internship_experience'] as $item)
                @php $bullets = $toBullets($item['description'] ?? ''); @endphp
                <div class="entry">
                    <p class="entry-title-line">
                        <span class="entry-title">{{ $item['role'] ?? '' }}</span>
                        @if(!empty($item['company']))
                            <span class="entry-sep">|</span>
                            <span class="entry-tech">{{ $item['company'] }}</span>
                        @endif
                    </p>
                    @if(!empty($item['period']))
                        <p class="entry-meta-italic">{{ $item['period'] }}</p>
                    @endif
                    @if(!empty($bullets))
                        <ul class="bullets">
                            @foreach($bullets as $b)
                                <li>{{ $b }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>

    @elseif($sectionKey === 'education' && !empty($content['education']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'EDUCATION' }}</h2>
            @foreach($content['education'] as $item)
                @php
                    $bullets = $toBullets($item['notes'] ?? '');
                    $degreeText = trim(implode(' ', array_filter([$item['degree'] ?? null, $item['field_of_study'] ?? null])));
                    $periodParts = array_filter([$item['period'] ?? null, !empty($item['gpa']) ? 'GPA: ' . $item['gpa'] : null]);
                @endphp
                <div class="entry">
                    <p class="entry-title-line">
                        <span class="entry-title">{{ $degreeText ?: ($item['institution'] ?? '') }}</span>
                        @if($degreeText && !empty($item['institution']))
                            - {{ $item['institution'] }}
                        @endif
                    </p>
                    @if(!empty($periodParts))
                        <p class="entry-meta-italic">{{ implode(' | ', $periodParts) }}</p>
                    @endif
                    @if(!empty($bullets))
                        <ul class="bullets">
                            @foreach($bullets as $b)
                                <li>{{ $b }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>

    @elseif($sectionKey === 'currently_learning' && !empty($content['currently_learning']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'CURRENTLY LEARNING' }}</h2>
            <ul class="bullets">
                @foreach($content['currently_learning'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </div>

    @elseif($sectionKey === 'certifications' && !empty($content['certifications']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'CERTIFICATIONS' }}</h2>
            <ul class="bullets">
                @foreach($content['certifications'] as $item)
                    <li>
                        <strong>{{ $item['name'] ?? '' }}</strong>
                        @if(!empty($item['issuer'])) - {{ $item['issuer'] }}@endif
                        @if(!empty($item['year'])) ({{ $item['year'] }})@endif
                    </li>
                @endforeach
            </ul>
        </div>

    @elseif($sectionKey === 'organizations' && !empty($content['organizations']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'ORGANIZATIONS' }}</h2>
            @foreach($content['organizations'] as $item)
                @php $bullets = $toBullets($item['description'] ?? ''); @endphp
                <div class="entry">
                    <p class="entry-title-line">
                        <span class="entry-title">{{ $item['role'] ?? '' }}</span>
                        @if(!empty($item['name']))
                            <span class="entry-sep">|</span>
                            <span class="entry-tech">{{ $item['name'] }}</span>
                        @endif
                    </p>
                    @if(!empty($item['period']))
                        <p class="entry-meta-italic">{{ $item['period'] }}</p>
                    @endif
                    @if(!empty($bullets))
                        <ul class="bullets">
                            @foreach($bullets as $b)
                                <li>{{ $b }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>

    @elseif($sectionKey === 'soft_skills' && !empty($content['soft_skills']))
        <div class="section">
            <h2 class="section-title">{{ $sectionTitles[$sectionKey] ?? 'SOFT SKILLS' }}</h2>
            <p>{{ implode(', ', $content['soft_skills']) }}</p>
        </div>
    @endif
@endforeach
</body>
</html>
