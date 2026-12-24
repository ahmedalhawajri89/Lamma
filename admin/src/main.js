import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import './assets/tokens.css'
import { applyDocumentLocale, t, plural, pick } from './i18n'

applyDocumentLocale()

const app = createApp(App)
// t() وplural() في كل قالب بلا استيراد
app.config.globalProperties.t = t
app.config.globalProperties.plural = plural
app.config.globalProperties.pick = pick
app.use(createPinia()).use(router).mount('#app')
