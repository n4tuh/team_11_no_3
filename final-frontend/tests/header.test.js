import { createApp, nextTick } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory } from 'vue-router'
import AppHeader from '../src/components/layout/AppHeader.vue'
import { createSessionStore } from '../src/services/auth.js'
import { sessionStoreKey } from '../src/services/session-key.js'
import { createAppRouter } from '../src/router/index.js'

const user = { id: 12, role: 'user', name: 'Lan', avatar: '', login_at: '2026-12-21 10:20:30' }
const admin = { id: 13, role: 'admin', login_id: 'admin001', login_at: '2026-12-21 11:22:33' }
const mounted = []

async function mountHeader(person, request = vi.fn()) {
  const store = createSessionStore(request, { user: person, status: 'authenticated' })
  const router = createAppRouter(store, { history: createMemoryHistory() })
  await router.push(person.role === 'admin' ? '/admin' : '/user')

  const host = document.createElement('div')
  document.body.append(host)
  const app = createApp(AppHeader)
    .provide(sessionStoreKey, store)
    .use(router)
  app.mount(host)
  await nextTick()
  mounted.push({ app, host })
  return { host, store, router }
}

afterEach(() => {
  for (const item of mounted.splice(0)) {
    item.app.unmount()
    item.host.remove()
  }
})

describe('AppHeader', () => {
  it('shows the user profile link and closes the menu on an outside click', async () => {
    const { host } = await mountHeader(user)

    host.querySelector('.account-trigger').click()
    await nextTick()
    expect(host.querySelector('[role="menu"]').textContent).toContain('My Profile')
    expect(host.querySelector('[role="menu"]').textContent).toContain('2026-12-21 10:20')

    document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }))
    await nextTick()
    expect(host.querySelector('[role="menu"]')).toBeNull()
  })

  it('shows the admin login id and default avatar, without My Profile', async () => {
    const { host } = await mountHeader(admin)

    expect(host.querySelector('.account-name').textContent).toBe('admin001')
    expect(host.querySelector('.account-avatar.default-avatar')).not.toBeNull()
    host.querySelector('.account-trigger').click()
    await nextTick()
    expect(host.querySelector('[role="menu"]').textContent).not.toContain('My Profile')
  })

  it('updates only the current user name and avatar from the profile event', async () => {
    const { host, store } = await mountHeader(user)

    window.dispatchEvent(new CustomEvent('user-updated', {
      detail: {
        id: user.id,
        name: 'Lan mới',
        avatar: 'lan.png',
        role: 'admin',
        login_at: 'wrong',
        sessionVersion: store.state.version,
      },
    }))
    await nextTick()

    expect(host.querySelector('.account-name').textContent).toBe('Lan mới')
    expect(store.state.user).toMatchObject({ role: 'user', login_at: user.login_at, avatar: 'lan.png' })

    window.dispatchEvent(new CustomEvent('user-updated', {
      detail: { id: 99, name: 'Người khác', avatar: 'other.png', sessionVersion: store.state.version },
    }))
    expect(store.state.user.name).toBe('Lan mới')
  })

  it('keeps the menu open and reports logout failure', async () => {
    const request = vi.fn().mockResolvedValue({
      ok: false,
      status: 500,
      body: { success: false, message: 'Server error', data: null, errors: {} },
    })
    const { host, store } = await mountHeader(user, request)

    host.querySelector('.account-trigger').click()
    await nextTick()
    host.querySelector('[role="menu"] button').click()
    await new Promise((resolve) => setTimeout(resolve, 0))
    await nextTick()

    expect(host.querySelector('[role="alert"]').textContent).toBe('Server error')
    expect(host.querySelector('[role="menu"]')).not.toBeNull()
    expect(store.state.user).toEqual(user)
  })
})
