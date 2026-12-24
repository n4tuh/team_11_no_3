import { createApp } from 'vue'
import App from './App.vue'
import { configureApiAuth } from './services/api.js'
import { createAppRouter } from './router/index.js'
import { sessionStore } from './services/auth.js'
import { sessionStoreKey } from './services/session-key.js'
import './assets/main.css'

const router = createAppRouter(sessionStore)

configureApiAuth({
  getSessionVersion: () => sessionStore.state.version,
  onUnauthorized: async (_error, requestVersion) => {
    if (!sessionStore.expire(requestVersion)) return
    if (router.currentRoute.value.name !== 'login') {
      await router.replace({ name: 'login' })
    }
  },
})

createApp(App)
  .provide(sessionStoreKey, sessionStore)
  .use(router)
  .mount('#app')
