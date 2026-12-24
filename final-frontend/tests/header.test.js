import { createApp, nextTick } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory } from 'vue-router'
import AppHeader from '../src/components/layout/AppHeader.vue'
import { session } from '../src/services/session.js'
import { updateProfile } from '../src/services/auth.js'
import { createAppRouter } from '../src/router/index.js'

const mounted = []

beforeEach(() => {
  session.user = { id: 12, role: 'user', name: 'Lan', avatar: '', login_at: '2026-12-21 10:20:30' }
  session.loaded = true
  session.version = 0
})

async function mountHeader() {
  const router = createAppRouter(createMemoryHistory())
  await router.push('/')
  const host = document.createElement('div')
  document.body.append(host)
  const app = createApp(AppHeader)
  app.use(router)
  app.mount(host)
  await nextTick()
  mounted.push({ app: app, host: host })
  return { host: host, router: router }
}

afterEach(() => {
  for (const item of mounted.splice(0)) {
    item.app.unmount()
    item.host.remove()
  }
  vi.unstubAllGlobals()
})

function logoutResponse(status) {
  const success = status === 200
  return {
    status: status,
    ok: success,
    json: async () => ({
      success: success, message: 'Server message', data: null, errors: {},
    }),
  }
}

describe('AppHeader', () => {
  it('shows the user profile link and closes on outside click or Escape', async () => {
    const page = await mountHeader()
    const host = page.host

    host.querySelector('.account-trigger').click()
    await nextTick()
    expect(host.querySelector('[role="menu"]').textContent).toContain('My Profile')
    expect(host.querySelector('[role="menu"]').textContent).toContain('2026-12-21 10:20')

    document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }))
    await nextTick()
    expect(host.querySelector('[role="menu"]')).toBeNull()

    host.querySelector('.account-trigger').click()
    await nextTick()
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await nextTick()
    expect(host.querySelector('[role="menu"]')).toBeNull()
  })

  it('shows the admin login id and default avatar without My Profile', async () => {
    session.user = { id: 13, role: 'admin', login_id: 'admin001', avatar: 'ignored.png' }
    const page = await mountHeader()
    const host = page.host

    expect(host.querySelector('.account-name').textContent).toBe('admin001')
    expect(host.querySelector('.account-avatar.default-avatar')).not.toBeNull()
    host.querySelector('.account-trigger').click()
    await nextTick()
    expect(host.querySelector('[role="menu"]').textContent).not.toContain('My Profile')
  })

  it('updates the header directly from shared profile data and falls back when an image fails', async () => {
    const page = await mountHeader()
    const host = page.host

    updateProfile({ id: 12, name: 'Lan mới', avatar: 'lan.png' }, session.version)
    await nextTick()

    expect(host.querySelector('.account-name').textContent).toBe('Lan mới')
    expect(host.querySelector('img').src).toBe('http://localhost:8000/web/avatar/lan.png')
    host.querySelector('img').dispatchEvent(new Event('error'))
    await nextTick()
    expect(host.querySelector('.account-avatar.default-avatar')).not.toBeNull()
  })

  it('keeps the current session and shows a failed logout', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(logoutResponse(500)))
    const page = await mountHeader()
    const host = page.host
    host.querySelector('.account-trigger').click()
    await nextTick()
    host.querySelector('[role="menu"] button').click()

    await vi.waitFor(() => {
      expect(host.querySelector('[role="alert"]').textContent).toBe('Server message')
    })
    expect(host.querySelector('[role="menu"]')).not.toBeNull()
    expect(session.user.id).toBe(12)
  })

  it('clears the session and goes to login after successful logout', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(logoutResponse(200)))
    const page = await mountHeader()
    page.host.querySelector('.account-trigger').click()
    await nextTick()
    page.host.querySelector('[role="menu"] button').click()

    await vi.waitFor(() => {
      expect(page.router.currentRoute.value.name).toBe('login')
    })
    expect(session.user).toBeNull()
  })
})
