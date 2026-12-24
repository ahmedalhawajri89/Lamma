<script setup>
/**
 * الزيارات الميدانية: عرضان لشاشة واحدة.
 *
 * «الخطة» تجيب سؤال المشرف كل صباح: من أزور الآن؟ كل طفل مفتوح الملف بموعد
 * زيارته، ومن فات موعده أو لم يُزر قط أولاً. و«السجل» يجيب: ماذا رأينا؟
 * الزيارات السابقة بملاحظاتها، والاحتياجات المرصودة مجمّعة.
 */
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import BaseIcon from '@/components/BaseIcon.vue'
import VisitFormModal from '@/components/VisitFormModal.vue'
import VisitsPlan from '@/components/visits/VisitsPlan.vue'
import VisitsLog from '@/components/visits/VisitsLog.vue'
import { t } from '@/i18n'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const isLog = computed(() => route.params.view === 'log')

const formOpen = ref(false)
const preset = ref(null)
const plan = ref(null)
const log = ref(null)

/** من الخطة: الطفل مختار سلفاً؛ ومن الرأس: نموذج فارغ */
function record(orphan = null) {
  preset.value = orphan ? { id: orphan.id, label: `${orphan.name} · ${orphan.reference_code}` } : null
  formOpen.value = true
}

/**
 * من النظرة العامة: «سجّل زيارة» لطفل بعينه يفتح النموذج مختاراً فيه
 * (?record=<id>&name=<الاسم>&ref=<الرمز>)، ثم يُزال من الرابط فلا يُفتح ثانيةً.
 */
onMounted(() => {
  if (!route.query.record) return
  record({ id: Number(route.query.record), name: route.query.name ?? t('طفل'), reference_code: route.query.ref ?? t('رقم {n}', { n: route.query.record }) })
  const { record: _, name: __, ref: ___, ...rest } = route.query
  router.replace({ query: rest })
})

function onSaved() {
  formOpen.value = false
  plan.value?.load()
  log.value?.load()
}
</script>

<template>
  <div>
    <header class="flex flex-wrap items-end justify-between gap-3 mb-5">
      <div>
        <h1 class="text-2xl font-bold text-sand-900">{{ t('الزيارات الميدانية') }}</h1>
        <p class="text-sm text-sand-500 mt-0.5">
          {{ isLog ? t('ما رُصد في الزيارات السابقة.') : t('من يحتاج زيارة، ومتى.') }}
        </p>
      </div>

      <div class="flex items-center gap-2">
        <!-- العرضان: رابطان حقيقيان، فيُفتح كلٌّ في تبويب ويُرسل رابطه -->
        <nav class="inline-flex rounded-xl bg-sand-100 p-1 text-sm" :aria-label="t('عرض الزيارات')">
          <RouterLink
            :to="{ name: 'visits' }" class="px-3.5 py-1.5 rounded-lg transition-colors"
            :class="!isLog ? 'bg-sand-0 shadow-sm text-sand-900 font-medium' : 'text-sand-600 hover:text-sand-900'"
            :aria-current="!isLog ? 'page' : undefined"
          >{{ t('الخطة') }}</RouterLink>
          <RouterLink
            :to="{ name: 'visits', params: { view: 'log' } }" class="px-3.5 py-1.5 rounded-lg transition-colors"
            :class="isLog ? 'bg-sand-0 shadow-sm text-sand-900 font-medium' : 'text-sand-600 hover:text-sand-900'"
            :aria-current="isLog ? 'page' : undefined"
          >{{ pick('السجل', 'Log') }}</RouterLink>
        </nav>

        <button v-if="auth.can('visits.record')" class="btn btn-primary" type="button" @click="record()">
          <BaseIcon name="plus" :size="16" />
          {{ t('تسجيل زيارة') }}
        </button>
      </div>
    </header>

    <VisitsLog v-if="isLog" ref="log" :key="'log'" />
    <VisitsPlan v-else ref="plan" :key="'plan'" @record="record" />

    <VisitFormModal
      :open="formOpen" :preset-orphan="preset"
      @close="formOpen = false" @saved="onSaved"
    />
  </div>
</template>
