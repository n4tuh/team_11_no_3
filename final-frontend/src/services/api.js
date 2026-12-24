import { session } from './session.js'

export const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/+$/, '')

function apiError(message, status, body = null) {
  const error = new Error(message)
  error.status = status
  error.body = body
  return error
}

// Body nhận object JSON hoặc FormData. Kết quả giữ nguyên envelope của PHP.
export async function api(path, options = {}) {
  const url = new URL(path, API_BASE_URL + '/')
  const query = options.query || {}
  for (const key in query) {
    const value = query[key]
    if (value !== undefined && value !== null && value !== '') {
      url.searchParams.set(key, value)
    }
  }

  const headers = new Headers(options.headers)
  let body = options.body || null
  if (body && !(body instanceof FormData)) {
    headers.set('Content-Type', 'application/json')
    body = JSON.stringify(body)
  }

  const version = session.version
  let response
  try {
    response = await fetch(url, {
      method: options.method || 'GET',
      credentials: 'include',
      headers: headers,
      body: body,
    })
  } catch {
    throw apiError('Không kết nối được máy chủ.', 0)
  }

  if (response.status === 401 && options.redirectOnUnauthorized !== false
    && session.user && version === session.version) {
    session.user = null
    session.loaded = true
    session.version += 1
    window.location.assign('/login')
  }

  let data
  try {
    data = await response.json()
  } catch {
    throw apiError('Máy chủ trả về dữ liệu không hợp lệ.', response.status)
  }

  if (!data || typeof data.success !== 'boolean' || typeof data.message !== 'string'
    || !data.errors || typeof data.errors !== 'object') {
    throw apiError('Máy chủ trả về dữ liệu không hợp lệ.', response.status, data)
  }

  return {
    ok: response.ok && data.success,
    status: response.status,
    body: data,
  }
}
