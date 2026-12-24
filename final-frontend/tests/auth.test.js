import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../src/services/api.js'
import { session } from '../src/services/session.js'
import { ensureSession, login, logout, updateProfile } from '../src/services/auth.js'

vi.mock('../src/services/api.js', () => ({ api: vi.fn() }))

function user() {
  return { id: 7, role: 'user', name: 'Lan', avatar: '', login_at: '2026-12-21 10:20:30' }
}

function result(status, data, errors = {}) {
  const success = status === 200
  return { ok: success, status: status, body: { success: success, message: 'Server message', data: data, errors: errors } }
}

beforeEach(() => {
  api.mockReset()
  session.user = null
  session.loaded = false
  session.version = 0
})

describe('shared session', () => {
  it('shares one bootstrap request and caches the session', async () => {
    let resolveRequest
    api.mockReturnValueOnce(new Promise((resolve) => { resolveRequest = resolve }))

    const first = ensureSession()
    const second = ensureSession()
    expect(api).toHaveBeenCalledOnce()

    resolveRequest(result(200, user()))
    await expect(first).resolves.toEqual(user())
    await expect(second).resolves.toEqual(user())
    expect(session.loaded).toBe(true)
    await ensureSession()
    expect(api).toHaveBeenCalledOnce()
  })

  it('treats a bootstrap 401 as an anonymous session', async () => {
    api.mockResolvedValueOnce(result(401, null))

    await expect(ensureSession()).resolves.toBeNull()

    expect(session.loaded).toBe(true)
    expect(api).toHaveBeenCalledWith('/app/controller/login.php', { redirectOnUnauthorized: false })
  })

  it('allows retry after a bootstrap error', async () => {
    api.mockRejectedValueOnce(new Error('Offline'))
    await expect(ensureSession()).rejects.toThrow('Offline')
    expect(session.loaded).toBe(false)

    api.mockResolvedValueOnce(result(200, user()))
    await expect(ensureSession()).resolves.toEqual(user())
  })

  it('sets the shared session after successful login', async () => {
    api.mockResolvedValueOnce(result(200, user()))

    const response = await login({ login_id: 'lan@example.test', password: 'test-password' })

    expect(response.ok).toBe(true)
    expect(session.user).toEqual(user())
    expect(session.loaded).toBe(true)
    expect(api).toHaveBeenCalledWith('/app/controller/login.php', {
      method: 'POST',
      body: { login_id: 'lan@example.test', password: 'test-password' },
      redirectOnUnauthorized: false,
    })
  })

  it('returns wrong-password and field errors to the login form', async () => {
    api.mockResolvedValueOnce(result(401, null))
    expect((await login({})).status).toBe(401)
    expect(session.user).toBeNull()

    api.mockResolvedValueOnce(result(422, null, { login_id: 'Required' }))
    const response = await login({})
    expect(response.body.errors).toEqual({ login_id: 'Required' })
    expect(session.user).toBeNull()
  })

  it('does not restore a late bootstrap response after logout', async () => {
    let resolveCurrent
    api.mockImplementation((_path, options) => {
      if (options.method === 'DELETE') return Promise.resolve(result(200, null))
      return new Promise((resolve) => { resolveCurrent = resolve })
    })

    const pending = ensureSession()
    await logout()
    resolveCurrent(result(200, user()))
    await pending

    expect(session.user).toBeNull()
    expect(session.loaded).toBe(true)
  })

  it('updates only profile fields belonging to the current user and session', () => {
    session.user = user()
    session.loaded = true

    expect(updateProfile({ id: 7, name: 'Lan mới', avatar: 'new.png', role: 'admin' }, 0)).toBe(true)
    expect(session.user).toMatchObject({
      role: 'user', name: 'Lan mới', avatar: 'new.png', login_at: user().login_at,
    })
    expect(updateProfile({ id: 8, name: 'Người khác' }, 0)).toBe(false)
    session.version += 1
    expect(updateProfile({ id: 7, name: 'Dữ liệu cũ' }, 0)).toBe(false)
    expect(session.user.name).toBe('Lan mới')
  })

  it('keeps the current session when logout fails', async () => {
    session.user = user()
    session.loaded = true
    api.mockResolvedValueOnce(result(500, null))

    expect((await logout()).ok).toBe(false)
    expect(session.user).toEqual(user())

    api.mockRejectedValueOnce(new Error('Offline'))
    await expect(logout()).rejects.toThrow('Offline')
    expect(session.user).toEqual(user())
  })
})
