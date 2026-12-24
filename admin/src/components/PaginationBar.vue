<script setup>
import { computed } from 'vue'
import BaseIcon from './BaseIcon.vue'
import { num } from '@/utils/format'
import { t } from '@/i18n'

const props = defineProps({
  meta: { type: Object, required: true },
})

const page = defineModel({ type: Number, required: true })

/** نافذة من خمس صفحات حول الحالية — عشرون زر صفحة تشوّش ولا تفيد. */
const pages = computed(() => {
  const last = props.meta.last_page ?? 1
  const current = props.meta.current_page ?? 1
  const start = Math.max(1, Math.min(current - 2, last - 4))
  const end = Math.min(last, start + 4)

  return Array.from({ length: Math.max(0, end - start + 1) }, (_, i) => start + i)
})

/**
 * «صفحة ٣ من ١٠ · ١٢٠ نتيجة» جملة واحدة للترجمة، والأرقام فيها عناصر
 * `.num`: تُقطَّع الجملة عند المتغيّرات فيُرسم كل رقم في عنصره.
 */
const summary = computed(() => {
  const values = { '{page}': props.meta.current_page, '{last}': props.meta.last_page, '{total}': num(props.meta.total) }
  return t('صفحة {page} من {last} · {total} نتيجة')
    .split(/(\{\w+\})/)
    .filter(Boolean)
    .map((part) => (part in values ? { num: true, text: values[part] } : { num: false, text: part }))
})
</script>

<template>
  <nav
    v-if="(meta.last_page ?? 1) > 1"
    class="flex items-center justify-between gap-3 flex-wrap pt-4"
    :aria-label="t('تصفّح النتائج')"
  >
    <p class="text-xs text-sand-600">
      <template v-for="(part, i) in summary" :key="i">
        <span v-if="part.num" class="num">{{ part.text }}</span>
        <template v-else>{{ part.text }}</template>
      </template>
    </p>

    <div class="flex items-center gap-1">
      <button
        class="btn btn-outline !px-2" type="button"
        :disabled="meta.current_page <= 1"
        :aria-label="t('الصفحة السابقة')"
        @click="page = meta.current_page - 1"
      >
        <!-- السهم يشير إلى الخلف: يميناً بالعربية ويساراً بالإنجليزية -->
        <BaseIcon name="chevron" :size="16" class="ltr:-scale-x-100" />
      </button>

      <button
        v-for="p in pages" :key="p" type="button"
        class="btn !px-3"
        :class="p === meta.current_page ? 'btn-primary' : 'btn-ghost'"
        :aria-current="p === meta.current_page ? 'page' : undefined"
        @click="page = p"
      >
        <span class="num">{{ p }}</span>
      </button>

      <button
        class="btn btn-outline !px-2" type="button"
        :disabled="meta.current_page >= meta.last_page"
        :aria-label="t('الصفحة التالية')"
        @click="page = meta.current_page + 1"
      >
        <BaseIcon name="chevron" :size="16" class="rtl:-scale-x-100" />
      </button>
    </div>
  </nav>
</template>
