import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { t } from '@/i18n'

/**
 * الموجّه.
 *
 * `meta.permission` تُقرأ من صلاحيات المستخدم القادمة من الخادم، لا من قائمة
 * مكتوبة في الواجهة. وإخفاء الرابط ليس حماية: الخادم يرفض الطلب على أي حال —
 * هذا لتجنّب عرض شاشة تنتهي بـ 403.
 */
const routes = [
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { guest: true, layout: 'blank' },
  },
  {
    path: '/',
    redirect: '/dashboard',
  },
  {
    path: '/dashboard',
    name: 'dashboard',
    component: () => import('@/views/DashboardView.vue'),
    meta: { title: t('نظرة عامة'), icon: 'gauge' },
  },
  {
    path: '/orphans',
    name: 'orphans',
    component: () => import('@/views/OrphansView.vue'),
    meta: { group: 'cases', title: t('الأيتام'), icon: 'children', permission: 'orphans.view' },
  },
  {
    path: '/orphans/:id',
    name: 'orphan-detail',
    component: () => import('@/views/OrphanDetailView.vue'),
    meta: { title: t('ملف يتيم'), permission: 'orphans.view', hidden: true },
  },
  {
    path: '/families',
    name: 'families',
    component: () => import('@/views/FamiliesView.vue'),
    meta: { group: 'cases', title: t('الأسر'), icon: 'home', permission: 'orphans.view' },
  },
  {
    path: '/families/:id',
    name: 'family-detail',
    component: () => import('@/views/FamilyDetailView.vue'),
    meta: { title: t('ملف أسرة'), permission: 'orphans.view', hidden: true },
  },
  {
    path: '/sponsors',
    name: 'sponsors',
    component: () => import('@/views/SponsorsView.vue'),
    meta: { group: 'money', title: t('الكفلاء'), icon: 'users', permission: 'sponsors.view' },
  },
  {
    path: '/sponsors/:id',
    name: 'sponsor-detail',
    component: () => import('@/views/SponsorDetailView.vue'),
    meta: { title: t('ملف كافل'), permission: 'sponsors.view', hidden: true },
  },
  {
    path: '/sponsorships',
    name: 'sponsorships',
    component: () => import('@/views/SponsorshipsView.vue'),
    meta: { group: 'money', title: t('الكفالات'), icon: 'handshake', permission: 'sponsorships.view' },
  },
  {
    path: '/payments',
    name: 'payments',
    component: () => import('@/views/PaymentsView.vue'),
    meta: { group: 'money', title: t('المدفوعات'), icon: 'receipt', permission: 'payments.view' },
  },
  {
    path: '/disbursements',
    name: 'disbursements',
    component: () => import('@/views/DisbursementsView.vue'),
    meta: { group: 'money', title: t('الصرف'), icon: 'wallet', permission: 'disbursements.view' },
  },
  {
    path: '/reports',
    name: 'reports',
    component: () => import('@/views/ReportsView.vue'),
    meta: { group: 'cases', title: t('التقارير'), icon: 'file', permission: 'reports.view' },
  },
  {
    path: '/documents',
    name: 'documents',
    component: () => import('@/views/DocumentsView.vue'),
    meta: { group: 'cases', title: t('التحقق من المستندات'), icon: 'file-check', permission: 'orphans.verify' },
  },
  {
    // الخطة (/visits) والسجل (/visits/log) شاشة واحدة بعرضين
    path: '/visits/:view(log)?',
    name: 'visits',
    component: () => import('@/views/VisitsView.vue'),
    meta: { group: 'cases', title: t('الزيارات'), icon: 'map', permission: 'visits.view' },
  },
  {
    path: '/messages',
    name: 'messages',
    component: () => import('@/views/MessagesView.vue'),
    meta: { group: 'comms', title: t('مراسلات الكفالات'), icon: 'chat', permission: 'messages.review' },
  },
  {
    path: '/contacts',
    name: 'contacts',
    component: () => import('@/views/ContactsView.vue'),
    meta: { group: 'comms', title: t('استفسارات الزوار'), icon: 'mail', permission: 'content.manage' },
  },
  {
    path: '/transfers',
    name: 'transfers',
    component: () => import('@/views/TransfersView.vue'),
    meta: { group: 'money', title: t('التحويلات للجمعيات'), icon: 'handshake', permission: 'disbursements.view' },
  },
  {
    path: '/fund',
    name: 'fund',
    component: () => import('@/views/FundView.vue'),
    meta: { group: 'money', title: t('صندوق الاستمرارية'), icon: 'shield', permission: 'disbursements.view' },
  },
  {
    path: '/associations',
    name: 'associations',
    component: () => import('@/views/AssociationsView.vue'),
    meta: { group: 'system', title: t('الجمعيات الشريكة'), icon: 'handshake', permission: 'settings.manage' },
  },
  {
    path: '/users',
    name: 'users',
    component: () => import('@/views/UsersView.vue'),
    meta: { group: 'system', title: t('المستخدمون'), icon: 'shield', permission: 'users.manage' },
  },
  {
    path: '/content',
    name: 'content',
    component: () => import('@/views/ContentView.vue'),
    meta: { group: 'comms', title: t('محتوى الموقع'), icon: 'globe', permission: 'content.manage' },
  },
  {
    // محرّر المقال صفحةً كاملة: `new` للجديد، والمعرّف للتحرير
    path: '/content/posts/:id',
    name: 'post-editor',
    component: () => import('@/views/PostEditorView.vue'),
    meta: { title: t('محرّر المقال'), permission: 'content.manage', hidden: true },
  },
  {
    path: '/settings',
    name: 'settings',
    component: () => import('@/views/SettingsView.vue'),
    meta: { group: 'system', title: t('الإعدادات'), icon: 'sliders', permission: 'settings.manage' },
  },
  {
    path: '/activity',
    name: 'activity',
    component: () => import('@/views/ActivityView.vue'),
    meta: { group: 'system', title: t('سجل النشاط'), icon: 'history', permission: 'activity.view' },
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/views/NotFoundView.vue'),
    meta: { hidden: true },
  },
]

/**
 * جذر اللوحة في شريط العنوان.
 *
 * ليس `import.meta.env.BASE_URL` عمداً: ذاك يتبع **مكان الأصول**
 * (‏`/admin-app/`) لا **مكان التطبيق** (‏`/admin`)، والاثنان مختلفان قصداً —
 * انظر `vite.config.js`. واستعماله هنا كان يحوّل الزائر إلى
 * `/admin-app/login` فيصطدم بمجلد أصول لا تطبيق.
 */
const ROUTER_BASE = import.meta.env.DEV ? '/' : '/admin/'

const router = createRouter({
  history: createWebHistory(ROUTER_BASE),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  // استعادة الجلسة مرة واحدة عند أول تنقّل، لا عند كل واحد
  if (!auth.checked) {
    await auth.fetchUser()
  }

  if (to.meta.guest) {
    return auth.isAuthenticated ? { name: 'dashboard' } : true
  }

  if (!auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (!auth.isStaff) {
    return { name: 'login' }
  }

  if (to.meta.permission && !auth.can(to.meta.permission)) {
    return { name: 'dashboard' }
  }

  return true
})

// عنوان النافذة يضبطه App.vue: يحتاج اسم المنصة من الإعدادات

export default router
