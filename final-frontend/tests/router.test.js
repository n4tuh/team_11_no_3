import { describe, expect, it, vi } from 'vitest'
import { createMemoryHistory } from 'vue-router'
import { createSessionStore } from '../src/services/auth.js'
import { createAppRouter, homeRouteForRole } from '../src/router/index.js'

const admin = { id: 1, role: 'admin', login_id: 'admin001', login_at: '2026-12-21 10:20:30' }
const user = { id: 2, role: 'user', name: 'Lan', login_at: '2026-12-21 10:20:30' }

function response(person) {
  return person
    ? { ok: true, status: 200, body: { success: true, message: 'OK', data: person, errors: {} } }
    : { ok: false, status: 401, body: { success: false, message: 'Login required', data: null, errors: {} } }
}

function testRouter(store) {
  return createAppRouter(store, { history: createMemoryHistory() })
}

describe('role router', () => {
  it('redirects a guest who opens a protected URL directly to login', async () => {
    const store = createSessionStore(vi.fn().mockResolvedValue(response(null)))
    const router = testRouter(store)

    await router.push('/admin/users')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/admin/users')
  })

  it('allows only the matching role and sends the other role to login', async () => {
    const adminRouter = testRouter(createSessionStore(vi.fn(), {
      user: admin,
      status: 'authenticated',
    }))
    await adminRouter.push('/admin/users')
    expect(adminRouter.currentRoute.value.name).toBe('admin-users')

    const userRouter = testRouter(createSessionStore(vi.fn(), {
      user,
      status: 'authenticated',
    }))
    await userRouter.push('/admin/users')
    expect(userRouter.currentRoute.value.name).toBe('login')
  })

  it('chooses the appropriate home and keeps unknown protected URLs guarded', async () => {
    expect(homeRouteForRole('admin')).toEqual({ name: 'admin-home' })
    expect(homeRouteForRole('user')).toEqual({ name: 'user-home' })

    const router = testRouter(createSessionStore(vi.fn().mockResolvedValue(response(user))))
    await router.push('/user/no-such-view')

    expect(router.currentRoute.value.name).toBe('user-not-found')
    expect(router.currentRoute.value.meta.role).toBe('user')
  })

  it('shows a retry route when session bootstrap fails instead of assuming anonymous', async () => {
    const request = vi.fn().mockRejectedValue(new Error('API offline'))
    const router = testRouter(createSessionStore(request))

    await router.push('/user/profile')

    expect(router.currentRoute.value.name).toBe('session-unavailable')
    expect(router.currentRoute.value.query.next).toBe('/user/profile')
  })
})
