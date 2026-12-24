import { API_BASE_URL } from '../services/api.js'

export function resolveApiUrl(value, baseUrl = API_BASE_URL) {
  if (!value) return null
  try {
    return new URL(value, `${baseUrl.replace(/\/+$/, '')}/`).toString()
  } catch {
    return null
  }
}

export function avatarUrl(user, baseUrl = API_BASE_URL) {
  if (!user || user.role === 'admin') return null

  if (typeof user.avatar_url === 'string' && user.avatar_url !== '') {
    return resolveApiUrl(user.avatar_url, baseUrl)
  }

  if (typeof user.avatar !== 'string' || user.avatar === '') return null
  return resolveApiUrl(`/web/avatar/${encodeURIComponent(user.avatar)}`, baseUrl)
}
