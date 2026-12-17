import { apiClient } from './axios'

function triggerBlobDownload(blob, fallbackFilename, contentDisposition = '') {
  let filename = fallbackFilename
  const match = /filename\*?=(?:UTF-8''|")?([^";\n]+)"?/i.exec(contentDisposition || '')
  if (match && match[1]) {
    filename = decodeURIComponent(match[1].replace(/"/g, '').trim())
  }

  const blobUrl = window.URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = blobUrl
  link.setAttribute('download', filename)
  document.body.appendChild(link)
  link.click()
  link.remove()
  window.URL.revokeObjectURL(blobUrl)
}

export const aiApi = {
  async getStatus() {
    const { data } = await apiClient.get('/api/ai/status')
    return data
  },

  async verifyKey({ apiKey, provider, baseUrl } = {}) {
    const { data } = await apiClient.post(
      '/api/ai/verify-key',
      {},
      {
        headers: {
          ...(apiKey ? { 'X-Ai-Api-Key': apiKey } : {}),
          ...(provider && provider !== 'auto' ? { 'X-Ai-Provider': provider } : {}),
          ...(baseUrl ? { 'X-Ai-Base-Url': baseUrl } : {}),
        },
      }
    )
    return data
  },

  async extractCvWithAi(cvId) {
    const { data } = await apiClient.post(`/api/cvs/${cvId}/ai-extract`)
    return data
  },

  async listAnalyses(params = {}) {
    const { data } = await apiClient.get('/api/analyses', { params })
    return data
  },

  async runAnalysis({ cv_document_id, job_posting_id }) {
    const { data } = await apiClient.post('/api/analyses', {
      cv_document_id: Number(cv_document_id),
      job_posting_id: Number(job_posting_id),
    })
    return data
  },

  async getAnalysis(id) {
    const { data } = await apiClient.get(`/api/analyses/${id}`)
    return data
  },

  async deleteAnalysis(id) {
    const { data } = await apiClient.delete(`/api/analyses/${id}`)
    return data
  },

  async suggestRecommendationAnswer(analysisId, recommendationId, currentNote = '') {
    const { data } = await apiClient.post(
      `/api/analyses/${analysisId}/recommendations/${recommendationId}/suggest-answer`,
      currentNote ? { current_note: currentNote } : {}
    )
    return data
  },

  async optimizeFromAnalysis(analysisId, selectedRecommendations = []) {
    const payload =
      selectedRecommendations.length > 0
        ? { selected_recommendations: selectedRecommendations }
        : {}
    const { data } = await apiClient.post(`/api/analyses/${analysisId}/optimize`, payload)
    return data
  },

  async listOptimizedCvs() {
    const { data } = await apiClient.get('/api/optimized-cvs')
    return data
  },

  async getOptimizedCv(id) {
    const { data } = await apiClient.get(`/api/optimized-cvs/${id}`)
    return data
  },

  async updateOptimizedCv(id, payload) {
    const { data } = await apiClient.put(`/api/optimized-cvs/${id}`, payload)
    return data
  },

  async deleteOptimizedCv(id) {
    const { data } = await apiClient.delete(`/api/optimized-cvs/${id}`)
    return data
  },

  async downloadExportPdf(id, fallbackFilename = 'cv-ats-friendly.pdf') {
    const response = await apiClient.get(`/api/optimized-cvs/${id}/export-pdf`, {
      responseType: 'blob',
    })
    triggerBlobDownload(
      new Blob([response.data], { type: 'application/pdf' }),
      fallbackFilename,
      response.headers['content-disposition']
    )
  },
}
