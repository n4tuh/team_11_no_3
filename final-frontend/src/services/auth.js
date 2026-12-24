import { api } from './api.js'
import { session } from './session.js'

const LOGIN_URL = '/app/controller/login.php'
let sessionRequest = null

async function loadSession() {
  const version = session.version
  try {
    const result = await api(LOGIN_URL, { redirectOnUnauthorized: false })
    if (version !== session.version) return session.user

    if (result.status === 401) {
      session.user = null
    } else if (result.ok) {
      session.user = result.body.data
    } else {
      throw new Error(result.body.message)
    }
    session.loaded = true
    return session.user
  } finally {
    sessionRequest = null
  }
}

export function ensureSession() {
  if (session.loaded) return Promise.resolve(session.user)
  if (!sessionRequest) sessionRequest = loadSession()
  return sessionRequest
}

export async function login(credentials) {
  const version = ++session.version
  const result = await api(LOGIN_URL, {
    method: 'POST',
    body: credentials,
    redirectOnUnauthorized: false,
  })
  if (result.ok && version === session.version) {
    session.user = result.body.data
    session.loaded = true
  }
  return result
}

export async function logout() {
  const version = ++session.version
  const result = await api(LOGIN_URL, {
    method: 'DELETE',
    redirectOnUnauthorized: false,
  })
  if (result.ok && version === session.version) {
    session.user = null
    session.loaded = true
  }
  return result
}

export function updateProfile(profile, version) {
  const user = session.user
  if (version !== session.version || !user || user.role !== 'user'
    || Number(user.id) !== Number(profile.id)) {
    return false
  }
  if (typeof profile.name === 'string') user.name = profile.name
  if (typeof profile.avatar === 'string') user.avatar = profile.avatar
  return true
}
