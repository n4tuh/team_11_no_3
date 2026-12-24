import { createRouter, createWebHistory } from 'vue-router'
import AppLayout from '../layouts/AppLayout.vue'
import LoginPlaceholderView from '../views/auth/LoginPlaceholderView.vue'
import NotFoundView from '../views/NotFoundView.vue'
import PlaceholderView from '../views/PlaceholderView.vue'
import SessionUnavailableView from '../views/SessionUnavailableView.vue'
import UserListView from '../views/admin/UserListView.vue'
import ProfileView from '../views/user/ProfileView.vue'
import { sessionStore } from '../services/auth.js'

export function homeRouteForRole(role) {
  if (role === 'admin') return { name: 'admin-home' }
  if (role === 'user') return { name: 'user-home' }
  return { name: 'login' }
}

function unavailableRoute(fullPath) {
  return { name: 'session-unavailable', query: { next: fullPath } }
}

export function createAppRouter(store = sessionStore, { history = createWebHistory() } = {}) {
  const router = createRouter({
    history,
    routes: [
      {
        path: '/',
        name: 'home',
        component: PlaceholderView,
        props: { title: 'CRM Team 11' },
      },
      {
        path: '/login',
        name: 'login',
        component: LoginPlaceholderView,
        meta: { public: true },
      },
      {
        path: '/session-unavailable',
        name: 'session-unavailable',
        component: SessionUnavailableView,
        meta: { public: true },
      },
      {
        path: '/admin',
        component: AppLayout,
        meta: { requiresAuth: true, role: 'admin' },
        children: [
          {
            path: '',
            name: 'admin-home',
            component: PlaceholderView,
            props: { title: 'Trang chủ admin' },
          },
          { path: 'users', name: 'admin-users', component: UserListView },
          {
            path: ':pathMatch(.*)*',
            name: 'admin-not-found',
            component: NotFoundView,
          },
        ],
      },
      {
        path: '/user',
        component: AppLayout,
        meta: { requiresAuth: true, role: 'user' },
        children: [
          {
            path: '',
            name: 'user-home',
            component: PlaceholderView,
            props: { title: 'Trang chủ user' },
          },
          { path: 'profile', name: 'user-profile', component: ProfileView },
          {
            path: 'customers',
            name: 'user-customers',
            component: PlaceholderView,
            props: { title: 'Khách hàng' },
          },
          {
            path: 'orders',
            name: 'user-orders',
            component: PlaceholderView,
            props: { title: 'Đơn hàng' },
          },
          {
            path: 'reports',
            name: 'user-reports',
            component: PlaceholderView,
            props: { title: 'Báo cáo' },
          },
          {
            path: ':pathMatch(.*)*',
            name: 'user-not-found',
            component: NotFoundView,
          },
        ],
      },
      { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFoundView },
    ],
  })

  router.beforeEach(async (to) => {
    if (to.name === 'home') {
      try {
        const user = await store.ensureSession()
        return homeRouteForRole(user?.role)
      } catch {
        return unavailableRoute(to.fullPath)
      }
    }

    if (!to.meta.requiresAuth) return true

    let user
    try {
      user = await store.ensureSession()
    } catch {
      return unavailableRoute(to.fullPath)
    }

    if (!user) return { name: 'login', query: { redirect: to.fullPath } }
    if (to.meta.role && user.role !== to.meta.role) {
      return { name: 'login', query: { redirect: to.fullPath } }
    }
    return true
  })

  return router
}
