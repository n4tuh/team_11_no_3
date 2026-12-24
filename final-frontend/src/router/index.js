import { createRouter, createWebHistory } from 'vue-router'
import AppLayout from '../layouts/AppLayout.vue'
import PlaceholderView from '../views/PlaceholderView.vue'
import UserListView from '../views/admin/UserListView.vue'
import ProfileView from '../views/user/ProfileView.vue'
import { ensureSession } from '../services/auth.js'

export function homeRouteForRole(role) {
  if (role === 'admin') return { name: 'admin-home' }
  if (role === 'user') return { name: 'user-home' }
  return { name: 'login' }
}

export function createAppRouter(history = createWebHistory()) {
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
        component: PlaceholderView,
        props: { title: 'Đăng nhập', message: 'Hùng có thể gắn biểu mẫu đăng nhập vào route này.' },
      },
      {
        path: '/session-unavailable',
        name: 'session-unavailable',
        component: PlaceholderView,
        props: {
          title: 'Chưa kiểm tra được phiên đăng nhập',
          message: 'Không kết nối được máy chủ. Hãy kiểm tra kết nối rồi thử lại.',
          retry: true,
        },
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
            component: PlaceholderView,
            props: { title: 'Không tìm thấy trang' },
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
            component: PlaceholderView,
            props: { title: 'Không tìm thấy trang' },
          },
        ],
      },
      {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: PlaceholderView,
        props: { title: 'Không tìm thấy trang' },
      },
    ],
  })

  router.beforeEach(async (to) => {
    if (to.name !== 'home' && !to.meta.requiresAuth) return true
    try {
      const user = await ensureSession()
      if (to.name === 'home') {
        if (!user) return { name: 'login' }
        return homeRouteForRole(user.role)
      }
      if (!user || user.role !== to.meta.role) {
        return { name: 'login', query: { redirect: to.fullPath } }
      }
      return true
    } catch {
      return { name: 'session-unavailable' }
    }
  })

  return router
}
