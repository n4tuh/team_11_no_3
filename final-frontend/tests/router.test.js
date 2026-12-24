import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory } from 'vue-router'
import { session } from '../src/services/session.js'
import { createAppRouter, homeRouteForRole } from '../src/router/index.js'

beforeEach(() => {
  session.user = null
  session.loaded = true
  session.version = 0
})

afterEach(() => {
  vi.unstubAllGlobals()
})

function testRouter() {
  return createAppRouter(createMemoryHistory())
}

describe('role router', () => {
  it('redirects a guest opening a protected URL to login', async () => {
    const router = testRouter()

    await router.push('/admin/users')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/admin/users')
  })

  it('allows admin routes only for an admin', async () => {
    const router = testRouter()
    session.user = { id: 1, role: 'admin' }
    await router.push('/admin/users')
    expect(router.currentRoute.value.name).toBe('admin-users')

    session.user = { id: 2, role: 'user' }
    await router.push('/admin')
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('allows user routes only for a user', async () => {
    const router = testRouter()
    session.user = { id: 2, role: 'user' }
    await router.push('/user/profile')
    expect(router.currentRoute.value.name).toBe('user-profile')

    session.user = { id: 1, role: 'admin' }
    await router.push('/user')
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('chooses the home for each role', async () => {
    expect(homeRouteForRole('admin')).toEqual({ name: 'admin-home' })
    expect(homeRouteForRole('user')).toEqual({ name: 'user-home' })

    const router = testRouter()
    session.user = { id: 2, role: 'user' }
    await router.push('/')
    expect(router.currentRoute.value.name).toBe('user-home')
  })

  it('keeps unknown protected URLs guarded', async () => {
    const router = testRouter()
    session.user = { id: 2, role: 'user' }
    await router.push('/user/no-such-view')
    expect(router.currentRoute.value.name).toBe('user-not-found')

    session.user = null
    await router.push('/admin/no-such-view')
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('shows a retry page on API failure and can load the session afterward', async () => {
    session.loaded = false
    const fetchMock = vi.fn().mockRejectedValueOnce(new Error('Offline'))
    vi.stubGlobal('fetch', fetchMock)
    const router = testRouter()

    await router.push('/user/profile')
    expect(router.currentRoute.value.name).toBe('session-unavailable')

    fetchMock.mockResolvedValueOnce({
      status: 200,
      ok: true,
      json: async () => ({
        success: true, message: 'OK', errors: {}, data: { id: 2, role: 'user' },
      }),
    })
    await router.push('/')
    expect(router.currentRoute.value.name).toBe('user-home')
  })
})
