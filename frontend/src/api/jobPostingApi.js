import { apiClient } from './axios'

export const jobPostingApi = {
  async list(params = {}) {
    const { data } = await apiClient.get('/api/job-postings', { params })
    return data
  },

  async extractUrl(url) {
    const { data } = await apiClient.post('/api/job-postings/extract-url', { url })
    return data
  },

  async create(payload) {
    const { data } = await apiClient.post('/api/job-postings', payload)
    return data
  },

  async get(id) {
    const { data } = await apiClient.get(`/api/job-postings/${id}`)
    return data
  },

  async update(id, payload) {
    const { data } = await apiClient.put(`/api/job-postings/${id}`, payload)
    return data
  },

  async remove(id) {
    const { data } = await apiClient.delete(`/api/job-postings/${id}`)
    return data
  },
}
