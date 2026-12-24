import { describe, expect, it, vi } from 'vitest'
import { createSessionStore } from '../src/services/auth.js'

const user = { id: 7, role: 'user', email: 'lan@example.test', name: 'Lan', avatar: '', login_at: '2026-12-21 10:20:30' }

function ok(data) {
  return { ok: true, status: 200, body: { success: true, message: 'OK', data, errors: {} } }
}

function unauthorized() {
  return { ok: false, status: 401, body: { success: false, message: 'Login required', data: null, errors: {} } }
}

describe('session store', () => {
  it('shares one bootstrap request and records the session', async () => {
    let resolveRequest
    const request = vi.fn(() => new Promise((resolve) => { resolveRequest = resolve }))
    const store = createSessionStore(request)

    const first = store.ensureSession()
    const second = store.ensureSession()
    await Promise.resolve()
    expect(request).toHaveBeenCalledOnce()

    resolveRequest(ok(user))
    await expect(first).resolves.toEqual(user)
    await expect(second).resolves.toEqual(user)
    expect(store.state.status).toBe('authenticated')
  })

  it('treats an anonymous bootstrap as a normal login page state', async () => {
    const store = createSessionStore(vi.fn().mockResolvedValue(unauthorized()))

    await expect(store.ensureSession()).resolves.toBeNull()
    expect(store.state.status).toBe('anonymous')
  })

  it('preserves a failed login result and field errors', async () => {
    const request = vi.fn()
      .mockResolvedValueOnce(unauthorized())
      .mockResolvedValueOnce({
        ok: false,
        status: 422,
        body: { success: false, message: 'Check fields', data: null, errors: { login_id: 'Required' } },
      })
    const store = createSessionStore(request)

    const result = await store.login({ login_id: '', password: '' })

    expect(result.body.errors).toEqual({ login_id: 'Required' })
    expect(store.state.status).toBe('anonymous')
    expect(store.state.user).toBeNull()
  })

  it('keeps a wrong-password 401 on the login form and opts out of global redirection', async () => {
    const request = vi.fn()
      .mockResolvedValueOnce(unauthorized())
      .mockResolvedValueOnce(unauthorized())
    const store = createSessionStore(request)

    const result = await store.login({ login_id: 'lan@example.test', password: 'wrong' })

    expect(result.status).toBe(401)
    expect(request.mock.calls[1][1]).toMatchObject({ method: 'POST', redirectOnUnauthorized: false })
    expect(store.state.status).toBe('anonymous')
    expect(store.state.user).toBeNull()
  })

  it('does not restore a late bootstrap response after logout', async () => {
    let resolveCurrent
    const request = vi.fn((_path, options) => options.method === 'GET'
      ? new Promise((resolve) => { resolveCurrent = resolve })
      : Promise.resolve(ok(null)))
    const store = createSessionStore(request)

    const bootstrap = store.ensureSession()
    await Promise.resolve()
    await store.logout()
    resolveCurrent(ok(user))
    await bootstrap

    expect(store.state.status).toBe('anonymous')
    expect(store.state.user).toBeNull()
  })

  it('keeps login_at and role when the matching user updates their profile', () => {
    const store = createSessionStore(vi.fn(), { user, status: 'authenticated' })

    expect(store.updateProfile({
      id: 7,
      name: 'Lan mới',
      avatar: 'new.png',
      role: 'admin',
      sessionVersion: store.state.version,
    })).toBe(true)
    expect(store.state.user).toMatchObject({ role: 'user', name: 'Lan mới', avatar: 'new.png', login_at: user.login_at })
    expect(store.updateProfile({ id: 8, name: 'Người khác', sessionVersion: store.state.version })).toBe(false)
    store.state.version += 1
    expect(store.updateProfile({ id: 7, name: 'Cũ', sessionVersion: 0 })).toBe(false)
    expect(store.state.user.name).toBe('Lan mới')
  })

  it('ignores a stale unauthorized response and invalidates the current one', () => {
    const store = createSessionStore(vi.fn(), { user, status: 'authenticated' })
    const version = store.state.version

    expect(store.expire(version - 1)).toBe(false)
    expect(store.state.user).toEqual(user)
    expect(store.expire(version)).toBe(true)
    expect(store.state.status).toBe('anonymous')
    expect(store.state.user).toBeNull()
  })

  it('preserves the current session when server logout fails', async () => {
    const store = createSessionStore(vi.fn().mockResolvedValue({
      ok: false,
      status: 500,
      body: { success: false, message: 'Server error', data: null, errors: {} },
    }), { user, status: 'authenticated' })

    const result = await store.logout()

    expect(result.ok).toBe(false)
    expect(store.state.user).toEqual(user)
    expect(store.state.status).toBe('authenticated')
  })
})
