<script setup>
/**
 * محرّر المقال: صفحة كتابة لا نافذة.
 *
 * كان المقال يُكتب في مربّع نصّ من عشرة أسطر داخل نافذة منبثقة، بلا معرفة
 * بشكله على الموقع حتى يُنشر. هنا العنوان بخطٍّ كبير، والنصّ في مساحة
 * محرّر منسّق (عناوين، قوائم، روابط، صور)، ومعاينةٌ بالشكل الذي يعرض به
 * الموقع المقال، والإعدادات في عمود جانبي.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter, RouterLink } from 'vue-router'
import { admin } from '@/api/endpoints'
import { confirmDialog } from '@/composables/useConfirm'
import { useUiStore } from '@/stores/ui'
import { date } from '@/utils/format'
import BaseIcon from '@/components/BaseIcon.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import RichTextEditor from '@/components/RichTextEditor.vue'
import { t, plural } from '@/i18n'

/* global __SITE_URL__ */
const route = useRoute()
const router = useRouter()
const ui = useUiStore()

const isNew = computed(() => route.params.id === 'new')

// الحالة ليست في النموذج: لا تتغيّر إلا بإجراءٍ صريح (احفظ المسوّدة، انشر، ألغِ النشر)
const BLANK = { title: '', excerpt: '', body: '', category_id: '', published_at: '', is_featured: false }
const form = ref({ ...BLANK })
const saved = ref(JSON.stringify(BLANK))
const post = ref(null)
const categories = ref([])
const loading = ref(true)
const saving = ref(false)
const errors = ref({})

const dirty = computed(() => JSON.stringify(form.value) !== saved.value || cover.value !== null)

async function load() {
  loading.value = true
  try {
    if (isNew.value) {
      const { data } = await admin.posts.list({ per_page: 1 })
      categories.value = data.meta?.categories ?? []
      form.value = { ...BLANK }
    } else {
      const { data } = await admin.posts.show(route.params.id)
      post.value = data.data
      categories.value = data.meta?.categories ?? []
      const p = data.data
      form.value = {
        title: p.title ?? '',
        excerpt: p.excerpt ?? '',
        body: p.body ?? '',
        category_id: p.category_id ?? '',
        published_at: p.date ?? '',
        is_featured: Boolean(p.featured),
      }
    }
    saved.value = JSON.stringify(form.value)
  } catch (e) {
    ui.error(e.userMessage ?? t('تعذّر فتح المقال.'))
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch(() => route.params.id, (id, prev) => { if (id !== prev) load() })

/* ── ما يُحسب من النصّ ───────────────────────────────────────────────── */

/** HTML المحرّر مُحلَّلاً: للعدّ لا للعرض */
const doc = computed(() => new DOMParser().parseFromString(form.value.body || '', 'text/html').body)
const words = computed(() => (doc.value.textContent ?? '').trim().split(/\s+/).filter(Boolean).length)
// قرابة مئتي كلمة في الدقيقة للقارئ العربي، ودقيقة على الأقل
const readMinutes = computed(() => Math.max(1, Math.round(words.value / 200)))

/** الفقرات: ما في المستوى الأول من <p> فيه نصّ (لا بنود القوائم ولا الاقتباس) */
const paragraphs = computed(() => [...doc.value.children].filter((el) => el.tagName === 'P' && el.textContent.trim()).length)

const readLabel = computed(() => plural(readMinutes.value, { ar: { one: '{n} دقيقة قراءة', other: '{n} دقائق قراءة' }, en: { one: '1 min read', other: '{n} min read' } }))

const tab = ref('write')

/* ── الغلاف ──────────────────────────────────────────────────────────── */

const cover = ref(null)
const coverPreview = ref(null)
function pickCover(e) {
  const file = e.target.files?.[0] ?? null
  if (coverPreview.value) URL.revokeObjectURL(coverPreview.value)
  cover.value = file
  coverPreview.value = file ? URL.createObjectURL(file) : null
}
onBeforeUnmount(() => { if (coverPreview.value) URL.revokeObjectURL(coverPreview.value) })
const coverShown = computed(() => coverPreview.value ?? post.value?.image ?? null)

/* ── الحفظ ───────────────────────────────────────────────────────────── */

/**
 * الحالة كما هي على الخادم: «draft» أو «published» أو «scheduled» (منشورٌ
 * بموعدٍ قادم). والأزرار تتبعها، فلا يُنشر مقالٌ بزرّ «حفظ».
 */
const current = computed(() => post.value?.status ?? 'draft')
const isLive = computed(() => current.value !== 'draft')

/** الموعد المكتوب في المستقبل؟ فالنشر جدولة، ويقول الزرّ ذلك */
const futureDate = computed(() => {
  if (!form.value.published_at) return null
  const d = new Date(`${form.value.published_at}T00:00:00`)
  const today = new Date(); today.setHours(0, 0, 0, 0)
  return d > today ? d : null
})
const publishLabel = computed(() => (futureDate.value ? t('جدولة لـ {date}', { date: date(form.value.published_at) }) : t('انشر الآن')))

/** ما يحدث عند الحفظ، بلغة الكاتب: يظهر بجانب الأزرار */
const statusNote = computed(() => {
  if (current.value === 'published') return t('منشور منذ {date}. «حفظ التغييرات» يحدّثه على الموقع فوراً.', { date: date(post.value.date) })
  if (current.value === 'scheduled') return t('مجدول، يُنشر في {date}.', { date: date(post.value.date) })
  return t('مسوّدة: لا تظهر على الموقع حتى تنشرها.')
})

/**
 * الحفظ بحالةٍ صريحة. كانت الحالة تُكتب في النموذج قبل فحص العنوان، فنقرة
 * «انشر الآن» بلا عنوان تقلب المقال «منشوراً» بصمت، ويصير «حفظ» بعدها نشراً.
 * الآن: الفحص أولاً، والحالة في الطلب وحده، والنموذج لا يتغيّر.
 */
async function save(status = null) {
  if (saving.value) return
  if (!form.value.title.trim()) {
    errors.value = { title: [t('العنوان مطلوب.')] }
    document.getElementById('postTitle')?.focus()
    return
  }

  // الحفظ العادي (وCtrl+S) يُبقي الحالة كما هي: المسوّدة مسوّدة، والمنشور منشور
  const target = status ?? (isLive.value ? 'published' : 'draft')

  saving.value = true
  errors.value = {}
  const payload = {
    ...form.value,
    status: target,
    category_id: form.value.category_id || null,
    published_at: form.value.published_at || null,
    read_minutes: readMinutes.value,
  }

  try {
    const { data } = isNew.value
      ? await admin.posts.create(payload, cover.value)
      : await admin.posts.update(post.value.id, payload, cover.value)

    ui.success(data.message ?? t('حُفظ المقال.'))
    cover.value = null
    saved.value = JSON.stringify(form.value)
    if (isNew.value && data.data?.id) router.replace(`/content/posts/${data.data.id}`)
    else load()
  } catch (e) {
    errors.value = e.fieldErrors ?? {}
    ui.error(Object.values(e.fieldErrors ?? {})[0]?.[0] ?? e.userMessage ?? t('تعذّر الحفظ.'))
  } finally {
    saving.value = false
  }
}

const siteUrl = computed(() => (post.value?.status === 'published' ? `${__SITE_URL__}post?slug=${encodeURIComponent(post.value.slug)}` : null))

/** إلغاء النشر يُخفي المقال عن القرّاء: يُسأل عنه */
async function unpublish() {
  const ok = await confirmDialog({
    title: current.value === 'scheduled' ? t('إلغاء الجدولة') : t('إلغاء النشر'),
    message: current.value === 'scheduled'
      ? t('يعود المقال مسوّدة ولا يُنشر في موعده.')
      : t('يختفي المقال عن المدونة فوراً ويعود مسوّدة. روابطه المشتركة تصير صفحة «غير موجود».'),
    confirmLabel: current.value === 'scheduled' ? t('ألغِ الجدولة') : t('ألغِ النشر'),
    danger: true,
  })
  if (ok) save('draft')
}

/* ── ما لم يُحفظ ─────────────────────────────────────────────────────── */

onBeforeRouteLeave(async () => {
  if (!dirty.value || saving.value) return true
  return Boolean(await confirmDialog({
    title: t('تغييرات لم تُحفظ'),
    message: t('في المقال تعديلات لم تُحفظ بعد، وتضيع إن خرجت.'),
    confirmLabel: t('اخرج دون حفظ'),
    danger: true,
  }))
})
function beforeUnload(e) { if (dirty.value) { e.preventDefault(); e.returnValue = '' } }
onMounted(() => window.addEventListener('beforeunload', beforeUnload))
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload))

// Ctrl/⌘+S يحفظ كما في أي محرّر
function onKey(e) {
  if ((e.ctrlKey || e.metaKey) && e.code === 'KeyS') { e.preventDefault(); save() }
}
onMounted(() => document.addEventListener('keydown', onKey))
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))

/** المساحة تتّسع مع النصّ: لا تمرير داخل مربّع صغير */
function grow(e) {
  const el = e.target
  el.style.height = 'auto'
  el.style.height = `${el.scrollHeight}px`
}
</script>

<template>
  <div v-if="loading" class="space-y-3">
    <div class="h-8 w-48 bg-sand-100 rounded animate-pulse" />
    <div class="h-96 bg-sand-100 rounded-2xl animate-pulse" />
  </div>

  <div v-else>
    <!-- الشريط العلوي: الرجوع، والحالة، والحفظ -->
    <div class="flex flex-wrap items-center gap-3 mb-5">
      <RouterLink to="/content" class="inline-flex items-center gap-1.5 text-sm text-sand-600 hover:text-clay-600">
        <BaseIcon name="chevron" :size="15" class="ltr:-scale-x-100" /> {{ t('المقالات') }}
      </RouterLink>
      <StatusBadge v-if="post" :label="post.status_label" :value="post.status" />
      <span v-if="dirty" class="text-xs text-amber-700">{{ t('تعديلات لم تُحفظ') }}</span>
      <span class="ms-auto flex flex-wrap items-center gap-2">
        <a v-if="siteUrl" :href="siteUrl" target="_blank" rel="noopener" class="btn btn-ghost text-sm">
          <BaseIcon name="external" :size="14" /> {{ t('على الموقع') }}
        </a>
        <template v-if="!isLive">
          <button class="btn btn-outline" type="button" :disabled="saving" @click="save('draft')">
            {{ t('حفظ المسوّدة') }} <kbd class="kbd">Ctrl S</kbd>
          </button>
          <button class="btn btn-primary" type="button" :disabled="saving" @click="save('published')">
            <BaseIcon name="eye" :size="15" /> {{ publishLabel }}
          </button>
        </template>
        <template v-else>
          <button class="btn btn-ghost text-sm" type="button" :disabled="saving" @click="unpublish">
            {{ current === 'scheduled' ? t('إلغاء الجدولة') : t('إلغاء النشر') }}
          </button>
          <button class="btn btn-primary" type="button" :disabled="saving" @click="save('published')">
            {{ t('حفظ التغييرات') }} <kbd class="kbd kbd--on-dark">Ctrl S</kbd>
          </button>
        </template>
      </span>
    </div>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
      <!-- ══ الكتابة ══ -->
      <section class="card p-6 lg:p-8 min-w-0">
        <div class="flex gap-1 mb-6 border-b border-sand-200" role="tablist">
          <button
            v-for="tb in [{ k: 'write', l: t('كتابة') }, { k: 'preview', l: t('معاينة كما على الموقع') }]" :key="tb.k"
            type="button" role="tab" :aria-selected="tab === tb.k"
            class="px-3 py-2 text-sm -mb-px border-b-2"
            :class="tab === tb.k ? 'border-clay-600 text-clay-700 font-medium' : 'border-transparent text-sand-500 hover:text-sand-800'"
            @click="tab = tb.k"
          >{{ tb.l }}</button>
        </div>

        <!-- v-show لا v-if: المحرّر يبقى بسجلّ تراجعه حين تُفتح المعاينة -->
        <div v-show="tab === 'write'">
          <label class="sr-only" for="postTitle">{{ pick('العنوان', 'Title') }}</label>
          <textarea
            id="postTitle" v-model="form.title" rows="1" maxlength="200"
            dir="auto" class="w-full resize-none bg-transparent text-3xl font-bold leading-snug text-sand-900 placeholder:text-sand-300 focus:outline-none"
            :placeholder="t('عنوان المقال')" :aria-invalid="Boolean(errors.title)" @input="grow"
          />
          <p v-if="errors.title" class="text-xs text-rose-700 mt-1" role="alert">{{ errors.title[0] }}</p>

          <label class="sr-only" for="postExcerpt">{{ t('المقتطف') }}</label>
          <textarea
            id="postExcerpt" v-model="form.excerpt" rows="2" maxlength="600"
            dir="auto" class="w-full resize-none bg-transparent text-lg text-sand-600 mt-3 placeholder:text-sand-300 focus:outline-none"
            :placeholder="t('سطران يقرؤهما الزائر في بطاقة المدونة قبل أن يفتح المقال…')" @input="grow"
          />

          <hr class="my-5 border-sand-100" />

          <RichTextEditor id="postBody" v-model="form.body" :placeholder="t('اكتب هنا. اختر نصّاً لتجعله عريضاً أو رابطاً، أو ابدأ سطراً بعنوان من الشريط.')" />
          <p class="text-xs text-sand-400 mt-4 border-t border-sand-100 pt-3">
            {{ plural(words, { ar: { one: '{n} كلمة', other: '{n} كلمة' }, en: { one: '1 word', other: '{n} words' } }) }} ·
            {{ plural(paragraphs, { ar: { one: '{n} فقرة', other: '{n} فقرة' }, en: { one: '1 paragraph', other: '{n} paragraphs' } }) }} ·
            {{ t('قرابة {x}', { x: readLabel }) }}
          </p>
        </div>

        <!-- المعاينة بقواعد الموقع: فقرات، والغلاف فوقها -->
        <article v-if="tab === 'preview'" class="max-w-2xl mx-auto">
          <p class="text-xs font-medium text-clay-700 mb-2">{{ categories.find((c) => c.id === Number(form.category_id))?.name ?? t('مقال') }}</p>
          <h1 class="text-3xl font-bold text-sand-900 leading-snug">{{ form.title || t('بلا عنوان') }}</h1>
          <p v-if="form.excerpt" class="text-lg text-sand-600 mt-3">{{ form.excerpt }}</p>
          <p class="text-xs text-sand-400 mt-3">{{ form.published_at ? date(form.published_at) : t('تاريخ النشر عند النشر') }} · {{ readLabel }}</p>
          <img v-if="coverShown" :src="coverShown" alt="" class="w-full aspect-video object-cover rounded-xl my-6" />
          <!-- ناتج المحرّر نفسه (مخطّطه لا يقبل إلا وسوم المقال)، والخادم ينظّفه عند الحفظ -->
          <!-- eslint-disable-next-line vue/no-v-html -->
          <div v-if="form.body" class="prose-admin mt-6" v-html="form.body" />
          <p v-else class="mt-6 text-sand-400">{{ t('لا نصّ بعد.') }}</p>
        </article>
      </section>

      <!-- ══ الإعدادات ══ -->
      <aside class="space-y-4">
        <section class="card p-5 space-y-4">
          <!-- الحالة تُقرأ ولا تُختار: تتغيّر بالأزرار أعلاه وحدها -->
          <div>
            <p class="block text-xs font-semibold text-sand-500 mb-1.5">{{ t('الحالة') }}</p>
            <p class="flex items-center gap-2 text-sm">
              <StatusBadge :label="post?.status_label ?? t('مسوّدة')" :value="current" />
            </p>
            <p class="text-[0.7rem] text-sand-500 mt-1.5 leading-relaxed" data-status-note>{{ statusNote }}</p>
          </div>
          <div>
            <label class="block text-xs font-semibold text-sand-500 mb-1.5" for="postDate">{{ t('تاريخ النشر') }}</label>
            <input id="postDate" v-model="form.published_at" type="date" lang="en" class="input text-sm" />
            <p class="text-[0.7rem] text-sand-400 mt-1">
              {{ futureDate ? t('تاريخٌ قادم: يُجدول المقال ويُنشر في يومه.') : t('فارغاً أو اليوم: يُنشر فوراً. واختر تاريخاً قادماً للجدولة.') }}
            </p>
          </div>
          <div>
            <label class="block text-xs font-semibold text-sand-500 mb-1.5" for="postCategory">{{ t('التصنيف') }}</label>
            <select id="postCategory" v-model="form.category_id" class="input text-sm">
              <option value="">{{ t('بلا تصنيف') }}</option>
              <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
          </div>
          <label class="flex items-start gap-2.5 text-sm cursor-pointer">
            <input v-model="form.is_featured" type="checkbox" class="mt-1 accent-clay-600" />
            <span>{{ t('مميّز') }}<span class="block text-xs text-sand-500">{{ t('يتصدّر المدونة.') }}</span></span>
          </label>
        </section>

        <section class="card p-5">
          <p class="text-xs font-semibold text-sand-500 mb-2">{{ t('صورة الغلاف') }}</p>
          <img v-if="coverShown" :src="coverShown" alt="" class="w-full aspect-video object-cover rounded-lg mb-3" />
          <div v-else class="w-full aspect-video rounded-lg bg-sand-100 grid place-items-center text-sand-400 mb-3">
            <BaseIcon name="eye" :size="22" />
          </div>
          <label class="btn btn-outline w-full justify-center cursor-pointer text-sm">
            <BaseIcon name="upload" :size="14" /> {{ coverShown ? t('استبدال الصورة') : t('اختر صورة') }}
            <input id="postCover" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pickCover" />
          </label>
          <p class="text-[0.7rem] text-sand-400 mt-2">{{ t('JPG أو PNG أو WebP. بلا وجوه أطفال واضحة.') }}</p>
        </section>

        <p v-if="post" class="text-xs text-sand-400 px-1">
          <span class="num" dir="ltr">/{{ post.slug }}</span><br />
          <template v-if="post.views_count">{{ plural(post.views_count, { ar: { one: '{n} قراءة', other: '{n} قراءة' }, en: { one: '1 read', other: '{n} reads' } }) }}</template>
        </p>
      </aside>
    </div>
  </div>
</template>
