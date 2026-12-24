export const API_BASE_URL = (import.meta.env?.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/+$/, '')

const INVALID_RESPONSE_MESSAGE = 'Máy chủ trả về dữ liệu không hợp lệ.'

let getSessionVersion = () => null
let unauthorizedHandler = null

export class ApiError extends Error {
  constructor(message, { status = 0, body = null, cause = undefined } = {}) {
    super(message, { cause })
    this.name = 'ApiError'
    this.status = status
    this.body = body
  }
}

export function configureApiAuth({ getSessionVersion: readVersion, onUnauthorized } = {}) {
  getSessionVersion = typeof readVersion === 'function' ? readVersion : () => null
  unauthorizedHandler = typeof onUnauthorized === 'function' ? onUnauthorized : null
}

function makeUrl(path, query) {
  const url = new URL(path, `${API_BASE_URL}/`)
  if (!query) return url

  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === null || value === '') continue
    const values = Array.isArray(value) ? value : [value]
    url.searchParams.delete(key)
    for (const item of values) {
      if (item !== undefined && item !== null) url.searchParams.append(key, String(item))
    }
  }

  return url
}

function isFormData(value) {
  return typeof FormData !== 'undefined' && value instanceof FormData
}

function isJsonBody(value) {
  return value !== null && typeof value === 'object' && !isFormData(value)
    && !(typeof Blob !== 'undefined' && value instanceof Blob)
    && !(typeof URLSearchParams !== 'undefined' && value instanceof URLSearchParams)
    && !(value instanceof ArrayBuffer)
    && !ArrayBuffer.isView(value)
}

async function notifyUnauthorized(error, version, enabled) {
  if (!enabled || !unauthorizedHandler || version !== getSessionVersion()) return
  await unauthorizedHandler(error, version)
}

/**
 * Call the CRM API and retain the backend's standard JSON envelope.
 * JSON objects are encoded automatically. FormData is passed through so the
 * browser can add its multipart boundary. All requests include the PHP session.
 */
export async function api(path, {
  method = 'GET',
  query,
  body = null,
  headers,
  signal,
  redirectOnUnauthorized = true,
} = {}) {
  const requestVersion = redirectOnUnauthorized ? getSessionVersion() : null
  const requestHeaders = new Headers(headers || {})
  let requestBody = body

  if (isJsonBody(body)) {
    if (!requestHeaders.has('Content-Type')) requestHeaders.set('Content-Type', 'application/json')
    requestBody = JSON.stringify(body)
  }

  let response
  try {
    response = await fetch(makeUrl(path, query), {
      method,
      credentials: 'include',
      headers: requestHeaders,
      body: requestBody,
      signal,
    })
  } catch (cause) {
    throw new ApiError('Không kết nối được máy chủ.', { cause })
  }

  let responseBody
  try {
    responseBody = await response.json()
  } catch (cause) {
    const error = new ApiError(INVALID_RESPONSE_MESSAGE, { status: response.status, cause })
    if (response.status === 401) await notifyUnauthorized(error, requestVersion, redirectOnUnauthorized)
    throw error
  }

  const isEnvelope = responseBody && typeof responseBody === 'object'
    && typeof responseBody.success === 'boolean'
    && typeof responseBody.message === 'string'
    && typeof responseBody.errors === 'object' && responseBody.errors !== null

  if (!isEnvelope) {
    const error = new ApiError(INVALID_RESPONSE_MESSAGE, {
      status: response.status,
      body: responseBody,
    })
    if (response.status === 401) await notifyUnauthorized(error, requestVersion, redirectOnUnauthorized)
    throw error
  }

  const result = {
    ok: response.ok && responseBody.success === true,
    status: response.status,
    body: responseBody,
  }

  if (response.status === 401) {
    await notifyUnauthorized(new ApiError(responseBody.message, result), requestVersion, redirectOnUnauthorized)
  }

  return result
}
