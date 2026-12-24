import { describe, expect, it } from 'vitest'
import { avatarUrl, resolveApiUrl } from '../src/utils/avatar.js'

describe('avatar URL helpers', () => {
  it('resolves an uploaded file against the API origin and encodes its name', () => {
    expect(avatarUrl({ role: 'user', avatar: 'lan image.png' }, 'http://localhost:8000'))
      .toBe('http://localhost:8000/web/avatar/lan%20image.png')
  })

  it('accepts the profile endpoint avatar_url and uses the API host', () => {
    expect(avatarUrl({ role: 'user', avatar_url: '/web/avatar/lan.png' }, 'http://localhost:8000'))
      .toBe('http://localhost:8000/web/avatar/lan.png')
  })

  it('uses no profile image for admin or an empty avatar', () => {
    expect(avatarUrl({ role: 'admin', avatar: 'hidden.png' })).toBeNull()
    expect(avatarUrl({ role: 'user', avatar: '' })).toBeNull()
    expect(resolveApiUrl('')).toBeNull()
  })
})
