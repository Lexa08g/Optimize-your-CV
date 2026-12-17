<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use ZipArchive;

class CvDocumentParserService
{
    /**
     * Extract plain text and conservative initial structured fields from a PDF or DOCX file.
     * Stage 1 uses standard document parsing without AI; users must review and confirm the data.
     *
     * @return array{
     *   status: string,
     *   raw_text: ?string,
     *   error: ?string,
     *   structured: array<string, mixed>
     * }
     */
    public function parse(string $absolutePath, string $extension): array
    {
        $ext = strtolower($extension);

        try {
            $rawText = match ($ext) {
                'pdf' => $this->extractPdfText($absolutePath),
                'docx' => $this->extractDocxText($absolutePath),
                default => throw new \InvalidArgumentException('Format dokumen tidak didukung.'),
            };

            $normalizedText = $this->normalizeText($rawText);

            if ($normalizedText === '') {
                return [
                    'status' => 'failed',
                    'raw_text' => null,
                    'error' => 'Teks tidak dapat diekstrak dari dokumen ini (kemungkinan dokumen berupa gambar/scan). Anda tetap dapat melengkapi data CV secara manual.',
                    'structured' => $this->emptyStructuredData(),
                ];
            }

            return [
                'status' => 'parsed',
                'raw_text' => $normalizedText,
                'error' => null,
                'structured' => $this->buildInitialDraft($normalizedText),
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'failed',
                'raw_text' => null,
                'error' => 'Dokumen gagal dibaca oleh parser otomatis. Silakan periksa file atau lengkapi informasi CV secara manual.',
                'structured' => $this->emptyStructuredData(),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function emptyStructuredData(): array
    {
        return [
            'personal_info' => [
                'full_name' => '',
                'headline' => '',
                'email' => '',
                'phone' => '',
                'location' => '',
                'linkedin_url' => '',
                'github_url' => '',
                'portfolio_url' => '',
            ],
            'professional_summary' => '',
            'skill_groups' => [],
            'education' => [],
            'work_experience' => [],
            'internship_experience' => [],
            'projects' => [],
            'organizations' => [],
            'technical_skills' => [],
            'soft_skills' => [],
            'certifications' => [],
            'currently_learning' => [],
        ];
    }

    private function extractPdfText(string $absolutePath): string
    {
        $parser = new PdfParser;
        $pdf = $parser->parseFile($absolutePath);

        return $pdf->getText();
    }

    private function extractDocxText(string $absolutePath): string
    {
        $zip = new ZipArchive;
        $opened = $zip->open($absolutePath);

        if ($opened !== true) {
            throw new \RuntimeException('File DOCX tidak dapat dibuka.');
        }

        try {
            $xmlContent = $zip->getFromName('word/document.xml');
            if ($xmlContent === false) {
                throw new \RuntimeException('Struktur word/document.xml tidak ditemukan.');
            }

            $dom = new DOMDocument;
            $previousUseErrors = libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($xmlContent, LIBXML_NONET | LIBXML_NOENT);
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);

            if (! $loaded) {
                throw new \RuntimeException('Konten XML DOCX tidak valid.');
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            $paragraphs = [];
            foreach ($xpath->query('//w:p') as $paragraphNode) {
                $texts = [];
                foreach ($xpath->query('.//w:t', $paragraphNode) as $textNode) {
                    $texts[] = $textNode->textContent;
                }
                $line = trim(implode('', $texts));
                if ($line !== '') {
                    $paragraphs[] = $line;
                }
            }

            return implode("\n", $paragraphs);
        } finally {
            $zip->close();
        }
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Conservative regex-based draft for common contact patterns so users have a starting point.
     *
     * @return array<string, mixed>
     */
    private function buildInitialDraft(string $text): array
    {
        $draft = $this->emptyStructuredData();
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($line) => $line !== ''));

        if (! empty($lines) && mb_strlen($lines[0]) <= 80 && ! str_contains($lines[0], '@')) {
            $draft['personal_info']['full_name'] = $lines[0];
        }

        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $matches)) {
            $draft['personal_info']['email'] = strtolower($matches[0]);
        }

        if (preg_match('/(?:\+62|62|0)[\s\-]?8[1-9][0-9\s\-]{7,13}/', $text, $matches)) {
            $draft['personal_info']['phone'] = trim($matches[0]);
        }

        if (preg_match('/https?:\/\/(?:www\.)?linkedin\.com\/in\/[^\s,;)]+/i', $text, $matches)) {
            $draft['personal_info']['linkedin_url'] = $matches[0];
        }

        if (preg_match('/https?:\/\/(?:www\.)?github\.com\/[A-Za-z0-9_\-]+/i', $text, $matches)) {
            $draft['personal_info']['github_url'] = $matches[0];
        }

        return $draft;
    }
}
