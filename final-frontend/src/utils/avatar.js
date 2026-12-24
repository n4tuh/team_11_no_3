import { API_BASE_URL } from '../services/api.js'

export function resolveApiUrl(value) {
  if (!value) return null
  try {
    return new URL(value, API_BASE_URL + '/').toString()
  } catch {
    return null
  }
}

export function avatarUrl(user) {
  if (!user || user.role === 'admin') return null
  if (user.avatar_url) return resolveApiUrl(user.avatar_url)
  if (!user.avatar) return null
  return resolveApiUrl('/web/avatar/' + encodeURIComponent(user.avatar))
}
