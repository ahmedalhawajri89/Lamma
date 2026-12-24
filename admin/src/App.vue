<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { useQueueStore } from '@/stores/queue'
import BaseIcon from '@/components/BaseIcon.vue'
import ToastStack from '@/components/ToastStack.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { isAr, setLocale, t } from '@/i18n'

const auth = useAuthStore()
const ui = useUiStore()
const queue = useQueueStore()
const router = useRouter()
const route = useRoute()

const blank = computed(() => route.meta.layout === 'blank')

/**
 * قبل أن يُحسم «هل هذا موظف داخل؟» لا نرسم إطار اللوحة: كان يظهر فارغاً،
 * بلا اسم ولا روابط، طوال انتظار الخادم، فيبدو كأن دخولاً تمّ بلا كلمة مرور.
 * `matched` فارغة قبل أن ينتهي أول تنقّل.
 */
const booting = computed(() => !auth.checked || route.matched.length === 0)

/** القائمة تُبنى من الموجّه نفسه، فإضافة شاشة لا تحتاج تعديل مكانين. */
const declared = router.options.routes.map((r) => r.name)
const links = computed(() =>
  router.getRoutes().filter(
    (r) => r.meta?.title && !r.meta.hidden && !r.meta.guest &&
      (!r.meta.permission || auth.can(r.meta.permission)),
  )
    // بترتيب التعريف: getRoutes() يرتّب بخصوصية المسار، فمسارٌ بمُعامِل
    // (‏/visits/:view?) كان يقفز فوق غيره في الشريط
    .sort((a, b) => declared.indexOf(a.name) - declared.indexOf(b.name)),
)

/**
 * الشريط مجمّع بحسب طبيعة العمل (`meta.group` في الموجّه).
 * القسم الذي لم يبقَ فيه رابط مسموح لهذا الدور لا يظهر أصلاً.
 */
const GROUPS = [
  { key: null, title: null },
  { key: 'cases', title: t('الحالات') },
  { key: 'money', title: t('الكفالات والمال') },
  { key: 'comms', title: t('التواصل') },
  { key: 'system', title: t('النظام') },
]

const sections = computed(() =>
  GROUPS
    .map((g) => ({ ...g, links: links.value.filter((l) => (l.meta.group ?? null) === g.key) }))
    .filter((g) => g.links.length),
)

const ROLE_LABELS = { admin: t('مدير النظام'), accountant: t('محاسب'), field_supervisor: t('مشرف ميداني') }

// أرقام «بانتظارك» بجانب الروابط: تُحدَّث مع التنقّل، بحدّ أدنى دقيقة
watch(
  () => [auth.isStaff, route.fullPath],
  ([staff]) => { if (staff && !blank.value) queue.refresh() },
  { immediate: true },
)

// والتحديث الحيّ بلا تنقّل: جلب دوري وبعد كل إجراء، ما دام موظفٌ داخلاً
watch(() => auth.isStaff, (staff) => (staff ? queue.start() : queue.stop()), { immediate: true })
onBeforeUnmount(() => queue.stop())

/**
 * تلميح الوضع المطويّ: عنصر واحد خارج الشريط (`Teleport`)، يتموضع من
 * مكان الرابط لحظة المرور. لو بقي داخل القائمة لقصّه تمريرها؛ ولو كان
 * `fixed` داخل الشريط لتموضع نسبةً إليه، لأن على الشريط `translate`.
 */
const tip = reactive({ show: false, text: '', top: 0, side: 0 })

function showTip(event, text) {
  if (!ui.sidebarCollapsed || window.innerWidth < 1024) return
  const r = event.currentTarget.getBoundingClientRect()
  // الشريط على اليمين بالعربية وعلى اليسار بالإنجليزية: التلميح بجانبه الداخلي
  const side = isAr ? window.innerWidth - r.left + 10 : r.right + 10
  Object.assign(tip, { show: true, text, top: r.top + r.height / 2, side })
}

function hideTip() {
  tip.show = false
}

watch(() => ui.sidebarCollapsed, hideTip)

async function signOut() {
  queue.stop()
  queue.clear()
  await auth.logout()
  ui.success(t('تم تسجيل الخروج.'))
  router.push({ name: 'login' })
}

onMounted(() => {
  auth.fetchUser()
  ui.loadBrand()
})

// عنوان النافذة: اسم الشاشة ثم اسم المنصة من إعداداتها
watch(
  () => [route.meta.title, ui.brand],
  ([title, brand]) => {
    const console_ = t('لوحة {brand}', { brand })
    document.title = title ? `${title} | ${console_}` : console_
  },
  { immediate: true },
)
</script>

<template>
  <!-- شاشة انتظار التحقق من الجلسة -->
  <div v-if="booting" class="min-h-screen grid place-items-center bg-sand-50" role="status" aria-live="polite">
    <div class="flex flex-col items-center gap-3 text-sand-500">
      <img src="/logo.svg" alt="" width="44" height="44" />
      <span class="text-sm">{{ t('جارٍ التحقق من الجلسة…') }}</span>
    </div>
  </div>

  <RouterView v-else-if="blank" />

  <div v-else class="min-h-screen flex bg-sand-50">
    <a
      href="#main"
      class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:z-50 focus:bg-clay-600 focus:text-white focus:px-4 focus:py-2 focus:rounded-lg"
      style="inset-inline-start: 0.75rem"
    >
      {{ t('تخطَّ إلى المحتوى') }}
    </a>

    <!--
      الشريط الجانبي. على الشاشات الكبيرة يُطوى إلى عمود أيقونات (`is-rail`)
      بزرّ أعلاه، فتختفي التسميات بانسياب ويظهر اسم كل رابط عند المرور عليه.
      وعلى الجوال يبقى درجاً ينزلق من الجانب كما كان.
    -->
    <aside
      class="side fixed lg:sticky top-0 h-screen shrink-0 bg-sand-0 border-e border-sand-200 z-40 flex flex-col overflow-hidden"
      :class="[ui.sidebarOpen ? 'translate-x-0' : 'max-lg:rtl:translate-x-full max-lg:ltr:-translate-x-full', { 'is-rail': ui.sidebarCollapsed }]"
    >
      <div class="side__head p-4 border-b border-sand-200 flex items-center gap-2.5">
        <img src="/logo.svg" alt="" width="36" height="36" class="shrink-0" />
        <div class="side__label min-w-0">
          <p class="font-logo font-extrabold text-lg text-sand-900 leading-tight whitespace-nowrap">{{ ui.brand }}</p>
          <p class="text-xs text-sand-500 whitespace-nowrap">{{ t('لوحة الإدارة') }}</p>
        </div>

        <!-- الطيّ والتوسيع: على الشاشات الكبيرة وحدها -->
        <button
          class="side__toggle hidden lg:grid ms-auto size-8 place-items-center rounded-lg text-sand-500 hover:bg-sand-100 hover:text-sand-900"
          type="button"
          :aria-label="ui.sidebarCollapsed ? t('توسيع القائمة') : t('طيّ القائمة')"
          :aria-expanded="!ui.sidebarCollapsed"
          :title="ui.sidebarCollapsed ? t('توسيع القائمة') : t('طيّ القائمة')"
          @click="ui.toggleSidebar()"
        >
          <!-- الأيقونة ترسم الشريط على اليمين: تنعكس حين يكون على اليسار -->
          <span class="grid ltr:-scale-x-100"><BaseIcon name="sidebar" :size="18" /></span>
        </button>

        <button
          class="ms-auto lg:hidden text-sand-500" type="button"
          :aria-label="t('إغلاق القائمة')" @click="ui.sidebarOpen = false"
        >
          <BaseIcon name="close" :size="18" />
        </button>
      </div>

      <nav class="side__nav flex-1 overflow-y-auto p-3" :aria-label="t('التنقل الرئيسي')" @scroll="hideTip">
        <div v-for="section in sections" :key="section.key ?? 'home'" class="mb-2 last:mb-0">
          <p v-if="section.title" class="side__section px-3 pt-2 pb-1.5 text-xs font-medium text-sand-500 whitespace-nowrap">
            {{ section.title }}
          </p>
          <RouterLink
            v-for="link in section.links" :key="link.name" :to="{ name: link.name }"
            class="side__link relative flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-sm text-sand-700 hover:bg-sand-50 transition-colors"
            active-class="!bg-clay-50 !text-clay-700 font-medium"
            :aria-label="ui.sidebarCollapsed ? link.meta.title : undefined"
            @click="ui.sidebarOpen = false"
            @mouseenter="showTip($event, queue.countsByPath[link.path] ? `${link.meta.title} · ${queue.countsByPath[link.path]}` : link.meta.title)"
            @mouseleave="hideTip"
            @focus="showTip($event, link.meta.title)"
            @blur="hideTip"
          >
            <BaseIcon :name="link.meta.icon ?? 'gauge'" :size="18" class="shrink-0" />
            <span class="side__label flex-1 whitespace-nowrap">{{ link.meta.title }}</span>
            <span
              v-if="queue.countsByPath[link.path]"
              class="side__badge num min-w-5 h-5 px-1.5 grid place-items-center rounded-full bg-amber-100 text-amber-700 text-[0.7rem] font-semibold"
              :aria-label="t('{n} بانتظارك', { n: queue.countsByPath[link.path] })"
            >
              {{ queue.countsByPath[link.path] }}
            </span>
          </RouterLink>
        </div>
      </nav>

      <div class="p-3 border-t border-sand-200">
        <div
          class="side__user relative flex items-center gap-2.5 px-2 py-2 mb-1"
          @mouseenter="showTip($event, auth.user?.name)" @mouseleave="hideTip"
        >
          <span class="size-9 shrink-0 grid place-items-center rounded-full bg-clay-100 text-clay-700 font-semibold">
            {{ auth.user?.name?.charAt(0) ?? t('؟') }}
          </span>
          <div class="side__label min-w-0 flex-1">
            <p class="text-sm font-medium text-sand-900 truncate">{{ auth.user?.name }}</p>
            <p class="text-xs text-sand-500 truncate">{{ auth.user?.staff_profile?.title ?? ROLE_LABELS[auth.roles[0]] ?? auth.roles[0] }}</p>
          </div>
        </div>

        <button
          class="side__link relative btn btn-ghost w-full justify-start text-sm" type="button"
          :aria-label="ui.sidebarCollapsed ? t('تسجيل الخروج') : undefined" @click="signOut"
          @mouseenter="showTip($event, t('تسجيل الخروج'))" @mouseleave="hideTip"
          @focus="showTip($event, t('تسجيل الخروج'))" @blur="hideTip"
        >
          <BaseIcon name="logout" :size="17" class="shrink-0" />
          <span class="side__label whitespace-nowrap">{{ t('تسجيل الخروج') }}</span>
        </button>

        <!-- اللغة الأخرى باسمها بلغتها: يعرفها من لا يقرأ الحالية -->
        <button
          class="side__link relative btn btn-ghost w-full justify-start text-sm" type="button"
          :lang="isAr ? 'en' : 'ar'" @click="setLocale(isAr ? 'en' : 'ar')"
          @mouseenter="showTip($event, isAr ? 'English' : 'العربية')" @mouseleave="hideTip"
          @focus="showTip($event, isAr ? 'English' : 'العربية')" @blur="hideTip"
        >
          <BaseIcon name="globe" :size="17" class="shrink-0" />
          <span class="side__label whitespace-nowrap">{{ isAr ? 'English' : 'العربية' }}</span>
        </button>
      </div>
    </aside>

    <div
      v-if="ui.sidebarOpen" class="fixed inset-0 bg-sand-900/40 z-30 lg:hidden"
      @click="ui.sidebarOpen = false"
    />

    <div class="flex-1 min-w-0">
      <header class="lg:hidden sticky top-0 z-20 bg-sand-0/90 backdrop-blur border-b border-sand-200 px-4 py-3 flex items-center gap-3">
        <button type="button" :aria-label="t('فتح القائمة')" @click="ui.sidebarOpen = true">
          <BaseIcon name="menu" :size="22" />
        </button>
        <span class="font-medium">{{ route.meta.title }}</span>
      </header>

      <main id="main" class="p-4 sm:p-6 lg:p-8">
        <!-- بلا Suspense: لا setup غير متزامن هنا، وشاشات كثيرة جذرها
             v-if/v-else فتصبح أكثر من عقدة جذر وهو ما يشكو منه Suspense -->
        <RouterView />
      </main>
    </div>

    <ToastStack />
    <ConfirmDialog />

    <!-- تلميح الوضع المطويّ، خارج الشريط كي لا يقصّه تمريره -->
    <Teleport to="body">
      <span
        class="side__tip" :class="{ 'is-shown': tip.show }" aria-hidden="true"
        :style="{ top: `${tip.top}px`, [isAr ? 'right' : 'left']: `${tip.side}px` }"
      >{{ tip.text }}</span>
    </Teleport>
  </div>
</template>

<style>
/*
 * الشريط الجانبي وطيّه.
 * العرض يتغيّر بانسياب، والتسميات تختفي بالشفافية أسرع منه قليلاً، فلا
 * يُرى نصّ مقصوص أثناء الحركة. وكله يُلغى لمن طلب تقليل الحركة.
 */
.side {
  width: 16rem;
  transition:
    width 0.28s cubic-bezier(0.4, 0, 0.2, 1),
    transform 0.28s cubic-bezier(0.4, 0, 0.2, 1);
}

.side__label {
  transition: opacity 0.18s ease;
}

.side__toggle :deep(svg),
.side__toggle svg {
  transition: transform 0.28s cubic-bezier(0.4, 0, 0.2, 1);
}

/*
 * شريط التمرير: رفيع وشفاف، يظهر حين تمرّ الفأرة على القائمة وحدها.
 * القائمة تتسع للشاشة في أغلب الأحوال، والتمرير احتياط للشاشات القصيرة.
 */
.side__nav {
  scrollbar-width: thin;
  scrollbar-color: transparent transparent;
  transition: scrollbar-color 0.2s ease;
}

.side__nav:hover,
.side__nav:focus-within {
  scrollbar-color: var(--color-sand-300, #cfc8b8) transparent;
}

.side__nav::-webkit-scrollbar { width: 6px; }
.side__nav::-webkit-scrollbar-thumb { background: transparent; border-radius: 999px; }
.side__nav:hover::-webkit-scrollbar-thumb { background: var(--color-sand-300, #cfc8b8); }

/* التلميح: عنصر واحد فوق الصفحة، يظهر في الوضع المطويّ وحده */
.side__tip {
  position: fixed;
  z-index: 60;
  padding: 0.35rem 0.65rem;
  border-radius: 0.5rem;
  background: var(--color-sand-900);
  color: white;
  font-size: 0.8rem;
  font-weight: 500;
  white-space: nowrap;
  pointer-events: none;
  opacity: 0;
  transform: translate(-0.25rem, -50%);
  transition: opacity 0.15s ease, transform 0.15s ease;
}

.side__tip.is-shown {
  opacity: 1;
  transform: translate(0, -50%);
}

/* بالإنجليزية الشريط على اليسار: الانزلاق نفسه معكوساً */
[dir='ltr'] .side__tip:not(.is-shown) {
  transform: translate(0.25rem, -50%);
}

@media (min-width: 1024px) {
  .side.is-rail {
    width: 4.5rem;
  }

  .side.is-rail .side__label {
    flex: none;
    opacity: 0;
    width: 0;
    overflow: hidden;
    pointer-events: none;
  }

  /* الرأس: الشعار فوق زرّ التوسيع، والزرّ يدور ليشير إلى الجهة الأخرى */
  .side.is-rail .side__head {
    flex-direction: column;
    padding-inline: 0.5rem;
  }

  .side.is-rail .side__toggle {
    margin-inline-start: 0;
  }

  .side.is-rail .side__toggle svg {
    transform: scaleX(-1);
  }

  /* عناوين الأقسام تصير خطاً فاصلاً رفيعاً */
  .side.is-rail .side__section {
    height: 1px;
    margin: 0.5rem 0.75rem;
    padding: 0;
    overflow: hidden;
    font-size: 0;
    background: var(--color-sand-200);
  }

  /* الأيقونة في منتصف العمود: لا فجوة لتسمية مخفية، ولا حشو جانبي */
  .side.is-rail .side__link,
  .side.is-rail .side__user {
    justify-content: center;
    gap: 0;
    padding-inline: 0;
  }

  .side.is-rail .side__head {
    align-items: center;
    gap: 0.75rem;
  }

  /* الرقم يصير نقطة ذهبية على طرف الأيقونة */
  .side.is-rail .side__badge {
    position: absolute;
    inset-block-start: 0.3rem;
    inset-inline-start: calc(50% + 0.3rem);
    min-width: 0;
    width: 0.5rem;
    height: 0.5rem;
    padding: 0;
    font-size: 0;
    background: var(--color-amber-500);
    box-shadow: 0 0 0 2px var(--color-sand-0);
  }
}

@media (prefers-reduced-motion: reduce) {
  .side,
  .side__label,
  .side__toggle svg,
  .side__tip {
    transition: none !important;
  }
}
</style>
