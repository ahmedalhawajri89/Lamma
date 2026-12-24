<script setup>
import { useUiStore } from '@/stores/ui'
import BaseIcon from './BaseIcon.vue'
import { t } from '@/i18n'

const ui = useUiStore()
</script>

<template>
  <!--
    `aria-live`: قارئ الشاشة يعلن التنبيه بلا نقل التركيز إليه.

    و`inset-inline-end` لا `start`: الشريط الجانبي على بداية السطر، وفي أسفله
    اسم المستخدم وزرّ الخروج — فتنبيهٌ هناك يغطّي زرّ الخروج نفسه، ومن أراد
    الخروج بعد عملية ناجحة وجد تأكيدها واقفاً في طريقه.

    والموضع بالنمط لا بصنف Tailwind: `inset-inline-start-4` ليس صنفاً موجوداً،
    فكان يُكتب ولا يفعل شيئاً.
  -->
  <div
    class="fixed bottom-4 z-50 flex flex-col gap-2 max-w-sm"
    style="inset-inline-end: 1rem"
    role="status" aria-live="polite"
  >
    <TransitionGroup name="toast">
      <div
        v-for="toast in ui.toasts" :key="toast.id"
        class="card px-4 py-3 flex items-start gap-3 shadow-lg"
        :class="{ error: 'border-rose-600/30', info: 'border-clay-200' }[toast.type] ?? 'border-olive-200'"
      >
        <BaseIcon
          :name="{ error: 'alert', info: 'clock' }[toast.type] ?? 'check'" :size="18"
          class="shrink-0 mt-0.5"
          :class="{ error: 'text-rose-700', info: 'text-clay-600' }[toast.type] ?? 'text-olive-600'"
        />
        <p class="text-sm text-sand-800 flex-1">{{ toast.message }}</p>
        <button
          class="text-sand-400 hover:text-sand-700" type="button"
          :aria-label="t('إغلاق')" @click="ui.dismiss(toast.id)"
        >
          <BaseIcon name="close" :size="15" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.toast-enter-active, .toast-leave-active { transition: all 0.25s ease; }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translateY(8px); }

@media (prefers-reduced-motion: reduce) {
  .toast-enter-active, .toast-leave-active { transition: none; }
}
</style>
