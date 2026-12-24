<script setup>
/**
 * تسجيل دفعة يدوية.
 *
 * لا كل كافل يدفع ببطاقة: تصل حوالات بنكية ونقدٌ باليد، وبلا هذه النافذة
 * تبقى تلك الدفعات خارج النظام — فيبدو الكافل متأخّراً وهو قد دفع، وتُغلق
 * كفالته آلياً بعد مهلة السماح.
 *
 * ورقم الحوالة ليس حقلاً وصفياً: منه يُشتقّ `idempotency_key`، فتسجيل
 * الحوالة نفسها مرتين يُعيد الدفعة الأولى ولا يخصم ثانيةً. ولهذا هو مطلوب.
 */
import { computed, ref, watch } from 'vue'
import { admin } from '@/api/endpoints'
import { useForm } from '@/composables/useForm'
import { money } from '@/utils/format'
import { t } from '@/i18n'
import BaseIcon from './BaseIcon.vue'
import FormModal from './FormModal.vue'
import FormField from './FormField.vue'
import SearchSelect from './SearchSelect.vue'
import { searchLiveSponsorships } from '@/composables/lookups'

const props = defineProps({
  open: { type: Boolean, default: false },

  /** الكفالات الحيّة — `[{ id, sponsor, orphan, monthly_amount }]`. */
  sponsorships: { type: Array, default: () => [] },
})

const emit = defineEmits(['close', 'saved'])

const BLANK = {
  sponsorship_id: '',
  amount: null,
  method: 'bank_transfer',
  reference: '',
  paid_at: '',
  fx_rate: null,
}

const form = useForm(BLANK, (values) => admin.payments.record(values))


// الكفالة المختارة كما وصلت من البحث: منها مبلغ القسط في التلميح
const chosen = ref(null)

// كفالةٌ بعملة الكافل: المبلغ بعملته، وسعر الصرف من كشف البنك إن وُجد
const foreign = computed(() => Boolean(chosen.value && chosen.value.charge_currency && chosen.value.charge_currency !== chosen.value.currency))

const methods = [
  { value: 'bank_transfer', label: t('تحويل بنكي') },
  { value: 'cash', label: t('نقد') },
]


// اليوم بالتاريخ المحلي لا UTC: بعد منتصف الليل محلياً كان يظهر أمس
const now = new Date()
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.setValues(BLANK)
      chosen.value = null
    }
  },
  { immediate: true },
)

async function save() {
  const saved = await form.submit()
  if (saved) emit('saved', saved)
}
</script>

<template>
  <FormModal
    :open="open" :title="t('تسجيل دفعة يدوية')"
    :subtitle="t('للتحويل البنكي والنقد، أما دفعات البطاقات فتصل من البوابة وحدها.')"
    :busy="form.submitting.value" :dirty="form.dirty.value"
    @close="emit('close')" @submit="save"
  >
    <SearchSelect
      v-model="form.values.sponsorship_id" :label="t('الكفالة')" required autofocus
      :search="searchLiveSponsorships" :placeholder="t('مرجع الكفالة، أو اسم الطفل أو الكافل…')"
      :hint="t('الحيّة كلها، ومنها ما ينتظر أول دفعة.')"
      :error="form.errors.value.sponsorship_id"
      @update:model-value="form.touch('sponsorship_id')" @picked="chosen = $event.sponsorship"
    />

    <div class="grid sm:grid-cols-2 gap-4">
      <FormField
        v-model="form.values.method" :label="t('الوسيلة')" required
        :options="methods"
        :error="form.errors.value.method" @update:model-value="form.touch('method')"
      />
      <FormField
        v-model="form.values.amount" :label="foreign ? t('المبلغ بـ {currency}', { currency: chosen.charge_currency }) : t('المبلغ')" type="number"
        :min="0.01" :step="0.01"
        :hint="chosen ? t('اتركه فارغاً ليُسجَّل مبلغ الكفالة {amount}', { amount: money(chosen.charge_amount ?? chosen.monthly_amount, chosen.charge_currency ?? chosen.currency) }) : t('اتركه فارغاً ليُسجَّل مبلغ الكفالة.')"
        :error="form.errors.value.amount" @update:model-value="form.touch('amount')"
      />
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
      <FormField
        v-model="form.values.reference" :label="t('رقم الحوالة أو الإيصال')" required
        placeholder="TRX-88213"
        :hint="t('يُحفظ للمطابقة مع كشف البنك، ويمنع تسجيل الحوالة نفسها مرتين.')"
        :error="form.errors.value.reference" @update:model-value="form.touch('reference')"
      />
      <FormField
        v-model="form.values.paid_at" :label="t('تاريخ وصول المال')" type="date" :max="today"
        :hint="t('اتركه فارغاً إن وصل اليوم.')"
        :error="form.errors.value.paid_at" @update:model-value="form.touch('paid_at')"
      />
    </div>

    <FormField
      v-if="foreign"
      v-model="form.values.fx_rate" :label="t('سعر {currency} بالدولار', { currency: chosen.charge_currency })" type="number" :min="0.000001" :step="0.0001"
      :hint="t('كما في كشف البنك. فارغاً يُستعمل سعر اليوم.')"
      :error="form.errors.value.fx_rate" @update:model-value="form.touch('fx_rate')"
    />

    <template #actions="{ close }">
      <button class="btn btn-outline" type="button" :disabled="form.submitting.value" @click="close">
        {{ t('إلغاء') }}
      </button>
      <button class="btn btn-primary" type="submit" :disabled="form.submitting.value">
        <BaseIcon v-if="form.submitting.value" name="loader" :size="15" class="animate-spin" />
        {{ form.submitting.value ? t('جارٍ التسجيل…') : t('سجّل الدفعة') }}
      </button>
    </template>
  </FormModal>
</template>
