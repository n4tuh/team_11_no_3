import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError, configureApiAuth } from '../src/services/api.js'

function response(status, body) {
  return {
    status,
    ok: status >= 200 && status < 300,
    json: vi.fn().mockResolvedValue(body),
  }
}

function envelope(success = true, overrides = {}) {
  return {
    success,
    code: success ? 200 : 422,
    message: success ? 'OK' : 'Invalid input',
    data: success ? {} : null,
    errors: success ? {} : { name: 'Required' },
    ...overrides,
  }
}

describe('api()', () => {
  beforeEach(() => {
    configureApiAuth()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    configureApiAuth()
  })

  it('includes cookies, encodes query parameters and serializes JSON', async () => {
    const fetchMock = vi.fn().mockResolvedValue(response(200, envelope()))
    vi.stubGlobal('fetch', fetchMock)

    const result = await api('/app/controller/admin_user.php', {
      method: 'PUT',
      query: { id: 12, tags: ['first', 'second'], empty: '' },
      body: { action: 'lock' },
    })

    const [url, options] = fetchMock.mock.calls[0]
    expect(url.toString()).toBe('http://localhost:8000/app/controller/admin_user.php?id=12&tags=first&tags=second')
    expect(options.credentials).toBe('include')
    expect(options.headers.get('Content-Type')).toBe('application/json')
    expect(options.body).toBe('{"action":"lock"}')
    expect(result).toMatchObject({ ok: true, status: 200, body: { success: true } })
  })

  it('passes FormData through without setting a multipart Content-Type', async () => {
    const fetchMock = vi.fn().mockResolvedValue(response(200, envelope()))
    vi.stubGlobal('fetch', fetchMock)
    const form = new FormData()
    form.append('name', 'Lan')

    await api('/app/controller/profile.php', { method: 'POST', body: form })

    const options = fetchMock.mock.calls[0][1]
    expect(options.body).toBe(form)
    expect(options.headers.has('Content-Type')).toBe(false)
    expect(options.credentials).toBe('include')
  })

  it('returns backend validation errors unchanged', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response(422, envelope(false))))

    const result = await api('/app/controller/profile.php', { method: 'POST', body: { name: '' } })

    expect(result).toMatchObject({
      ok: false,
      status: 422,
      body: { message: 'Invalid input', errors: { name: 'Required' } },
    })
  })

  it('preserves 403 account messages without treating them as an expired session', async () => {
    const handler = vi.fn()
    configureApiAuth({ getSessionVersion: () => 2, onUnauthorized: handler })
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response(403, envelope(false, {
      code: 403,
      message: 'Tài khoản đã bị khóa.',
      errors: {},
    }))))

    const result = await api('/app/controller/login.php', {
      method: 'POST',
      body: { login_id: 'user@example.test', password: 'incorrect' },
      redirectOnUnauthorized: false,
    })

    expect(result).toMatchObject({ ok: false, status: 403, body: { message: 'Tài khoản đã bị khóa.' } })
    expect(handler).not.toHaveBeenCalled()
  })

  it('calls the unauthorized handler for a current session version', async () => {
    const handler = vi.fn()
    configureApiAuth({ getSessionVersion: () => 3, onUnauthorized: handler })
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response(401, envelope(false, {
      code: 401,
      message: 'Please log in.',
      errors: {},
    }))))

    const result = await api('/app/controller/profile.php')

    expect(result.status).toBe(401)
    expect(handler).toHaveBeenCalledOnce()
    expect(handler.mock.calls[0][1]).toBe(3)
  })

  it('ignores a late 401 from a previous session version', async () => {
    let version = 3
    let resolveFetch
    const handler = vi.fn()
    configureApiAuth({ getSessionVersion: () => version, onUnauthorized: handler })
    vi.stubGlobal('fetch', vi.fn(() => new Promise((resolve) => { resolveFetch = resolve })))

    const pending = api('/app/controller/profile.php')
    version = 4
    resolveFetch(response(401, envelope(false, { code: 401, errors: {} })))
    await pending

    expect(handler).not.toHaveBeenCalled()
  })

  it('throws ApiError with the HTTP status when a response is invalid JSON', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
      status: 500,
      ok: false,
      json: vi.fn().mockRejectedValue(new SyntaxError('bad json')),
    }))

    await expect(api('/app/controller/profile.php')).rejects.toMatchObject({
      name: 'ApiError',
      status: 500,
    })
  })

  it('throws ApiError with status zero when the network is unavailable', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('offline')))

    await expect(api('/app/controller/login.php')).rejects.toBeInstanceOf(ApiError)
    await expect(api('/app/controller/login.php')).rejects.toMatchObject({ status: 0 })
  })
})
