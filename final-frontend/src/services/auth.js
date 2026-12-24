import { reactive } from 'vue'
import { api } from './api.js'

function responseError(result) {
  const error = new Error(result.body?.message || 'Không thể kết nối phiên đăng nhập.')
  error.status = result.status
  error.body = result.body
  return error
}

export function createSessionStore(request = api, initial = {}) {
  const state = reactive({
    status: initial.status || (initial.user ? 'authenticated' : 'unknown'),
    user: initial.user || null,
    error: null,
    version: 0,
  })

  let bootstrapPromise = null

  async function ensureSession() {
    if (state.status === 'authenticated') return state.user
    if (state.status === 'anonymous') return null
    if (bootstrapPromise) return bootstrapPromise

    state.status = 'checking'
    state.error = null
    const requestVersion = state.version

    const currentPromise = Promise.resolve().then(async () => {
      try {
        const result = await request('/app/controller/login.php', {
          method: 'GET',
          redirectOnUnauthorized: false,
        })

        if (requestVersion !== state.version) return state.user
        if (result.status === 401) {
          state.user = null
          state.status = 'anonymous'
          return null
        }
        if (!result.ok || !result.body.data) throw responseError(result)

        state.user = result.body.data
        state.status = 'authenticated'
        return state.user
      } catch (error) {
        if (requestVersion === state.version) {
          state.status = 'error'
          state.error = error
        }
        throw error
      } finally {
        if (bootstrapPromise === currentPromise) bootstrapPromise = null
      }
    })

    bootstrapPromise = currentPromise
    return currentPromise
  }

  async function login(credentials) {
    try {
      await ensureSession()
    } catch {
      // The login request can still give the form a useful result when the
      // initial session check failed because the API was temporarily offline.
    }

    const requestVersion = ++state.version
    const previousStatus = state.status
    const previousUser = state.user

    try {
      const result = await request('/app/controller/login.php', {
        method: 'POST',
        body: credentials,
        redirectOnUnauthorized: false,
      })

      if (requestVersion !== state.version) return result
      if (result.ok && result.body.data) {
        state.user = result.body.data
        state.status = 'authenticated'
        state.error = null
      } else {
        state.user = previousUser
        state.status = previousStatus
      }
      return result
    } catch (error) {
      if (requestVersion === state.version) {
        state.user = previousUser
        state.status = previousStatus
        state.error = error
      }
      throw error
    }
  }

  async function logout() {
    const previousUser = state.user
    const previousStatus = state.status
    const requestVersion = ++state.version

    try {
      const result = await request('/app/controller/login.php', {
        method: 'DELETE',
        redirectOnUnauthorized: false,
      })

      if (requestVersion !== state.version) return result
      if (result.ok) {
        state.user = null
        state.status = 'anonymous'
        state.error = null
      } else {
        state.user = previousUser
        state.status = previousStatus
        state.error = responseError(result)
      }
      return result
    } catch (error) {
      if (requestVersion === state.version) {
        state.user = previousUser
        state.status = previousStatus
        state.error = error
      }
      throw error
    }
  }

  function expire(requestVersion) {
    if (requestVersion !== state.version || !state.user) return false
    state.version += 1
    state.user = null
    state.status = 'anonymous'
    state.error = null
    bootstrapPromise = null
    return true
  }

  function updateProfile(profile) {
    if (!profile || profile.sessionVersion !== state.version || state.status !== 'authenticated'
      || state.user?.role !== 'user' || Number(state.user.id) !== Number(profile.id)) {
      return false
    }

    state.user = {
      ...state.user,
      ...(typeof profile.name === 'string' ? { name: profile.name } : {}),
      ...(typeof profile.avatar === 'string' ? { avatar: profile.avatar } : {}),
    }
    return true
  }

  return { state, ensureSession, login, logout, expire, updateProfile }
}

export const sessionStore = createSessionStore()
export const session = sessionStore.state
export const ensureSession = sessionStore.ensureSession
export const login = sessionStore.login
export const logout = sessionStore.logout
