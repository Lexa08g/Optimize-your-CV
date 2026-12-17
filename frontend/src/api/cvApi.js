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

export const cvApi = {
  async list() {
    const { data } = await apiClient.get('/api/cvs')
    return data
  },

  async upload({ file, title }) {
    const formData = new FormData()
    formData.append('file', file)
    if (title && title.trim() !== '') {
      formData.append('title', title.trim())
    }

    const { data } = await apiClient.post('/api/cvs', formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    })
    return data
  },

  async get(id) {
    const { data } = await apiClient.get(`/api/cvs/${id}`)
    return data
  },

  async update(id, payload) {
    const { data } = await apiClient.put(`/api/cvs/${id}`, payload)
    return data
  },

  async remove(id) {
    const { data } = await apiClient.delete(`/api/cvs/${id}`)
    return data
  },

  async downloadFile(id, fallbackFilename = 'cv-document.pdf') {
    const response = await apiClient.get(`/api/cvs/${id}/download`, {
      responseType: 'blob',
    })
    triggerBlobDownload(
      new Blob([response.data]),
      fallbackFilename,
      response.headers['content-disposition']
    )
  },
}
