import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../src/services/api.js'
import { session } from '../src/services/session.js'

const successBody = { success: true, code: 200, message: 'OK', data: {}, errors: {} }

function response(status, body) {
  return { status: status, ok: status >= 200 && status < 300, json: vi.fn().mockResolvedValue(body) }
}

beforeEach(() => {
  session.user = { id: 7, role: 'user' }
  session.loaded = true
  session.version = 0
  vi.stubGlobal('window', { location: { assign: vi.fn() } })
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('api()', () => {
  it('includes cookies, encodes query parameters and serializes JSON', async () => {
    const fetchMock = vi.fn().mockResolvedValue(response(200, successBody))
    vi.stubGlobal('fetch', fetchMock)

    const result = await api('/app/controller/admin_user.php', {
      method: 'PUT',
      query: { id: 12, q: 'Lan Nguyễn', status: 0, empty: '' },
      body: { action: 'lock' },
    })

    const url = fetchMock.mock.calls[0][0]
    const options = fetchMock.mock.calls[0][1]
    expect(url.searchParams.get('q')).toBe('Lan Nguyễn')
    expect(url.searchParams.get('status')).toBe('0')
    expect(url.searchParams.has('empty')).toBe(false)
    expect(options.credentials).toBe('include')
    expect(options.headers.get('Content-Type')).toBe('application/json')
    expect(options.body).toBe('{"action":"lock"}')
    expect(result).toMatchObject({ ok: true, status: 200, body: successBody })
  })

  it('passes FormData through without setting a multipart Content-Type', async () => {
    const fetchMock = vi.fn().mockResolvedValue(response(200, successBody))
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
    const body = {
      success: false, code: 422, message: 'Hãy nhập tên.', data: null, errors: { name: 'Hãy nhập tên.' },
    }
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response(422, body)))

    const result = await api('/app/controller/profile.php', { method: 'POST', body: { name: '' } })

    expect(result).toEqual({ ok: false, status: 422, body: body })
  })

  it('preserves 403 messages and keeps the current session', async () => {
    const body = {
      success: false, code: 403, message: 'Tài khoản đã bị khóa.', data: null, errors: {},
    }
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response(403, body)))

    const result = await api('/app/controller/login.php', { method: 'POST', body: {} })

    expect(result.body.message).toBe(body.message)
    expect(session.user.id).toBe(7)
    expect(window.location.assign).not.toHaveBeenCalled()
  })

  it('clears an expired session and redirects only once for simultaneous 401 responses', async () => {
    const body = { success: false, code: 401, message: 'Login required', data: null, errors: {} }
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response(401, body)))

    await Promise.all([api('/app/controller/profile.php'), api('/app/controller/profile.php')])

    expect(session.user).toBeNull()
    expect(window.location.assign).toHaveBeenCalledExactlyOnceWith('/login')
  })

  it('keeps login and bootstrap 401 responses local when requested', async () => {
    const body = { success: false, code: 401, message: 'Wrong password', data: null, errors: {} }
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response(401, body)))

    const result = await api('/app/controller/login.php', { redirectOnUnauthorized: false })

    expect(result.status).toBe(401)
    expect(window.location.assign).not.toHaveBeenCalled()
  })

  it('ignores a late 401 from an earlier session', async () => {
    let resolveFetch
    vi.stubGlobal('fetch', vi.fn(() => new Promise((resolve) => { resolveFetch = resolve })))

    const pending = api('/app/controller/profile.php')
    session.version += 1
    session.user = { id: 8, role: 'user' }
    resolveFetch(response(401, {
      success: false, code: 401, message: 'Expired', data: null, errors: {},
    }))
    await pending

    expect(session.user.id).toBe(8)
    expect(window.location.assign).not.toHaveBeenCalled()
  })

  it('preserves the HTTP status when JSON is invalid', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
      status: 500,
      json: vi.fn().mockRejectedValue(new SyntaxError('bad json')),
    }))

    await expect(api('/app/controller/profile.php')).rejects.toMatchObject({
      message: 'Máy chủ trả về dữ liệu không hợp lệ.',
      status: 500,
    })
    expect(session.user.id).toBe(7)
  })

  it('still expires a session when a 401 body is not JSON', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
      status: 401,
      json: vi.fn().mockRejectedValue(new SyntaxError('bad json')),
    }))

    await expect(api('/app/controller/profile.php')).rejects.toMatchObject({ status: 401 })
    expect(session.user).toBeNull()
    expect(window.location.assign).toHaveBeenCalledExactlyOnceWith('/login')
  })

  it('reports a network error without clearing the session', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('offline')))

    await expect(api('/app/controller/profile.php')).rejects.toMatchObject({ status: 0 })
    expect(session.user.id).toBe(7)
    expect(window.location.assign).not.toHaveBeenCalled()
  })
})
