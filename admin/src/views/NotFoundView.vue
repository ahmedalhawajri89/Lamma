<template>
  <div class="py-20 text-center">
    <p class="text-5xl font-semibold text-clay-600 num mb-3">404</p>
    <h1 class="text-xl mb-2">{{ t('لم نجد هذه الصفحة') }}</h1>
    <p class="text-sand-600 mb-6">{{ t('ربما تغيّر الرابط أو حُذف العنصر.') }}</p>
    <RouterLink to="/dashboard" class="btn btn-primary">{{ t('العودة إلى اللوحة') }}</RouterLink>
  </div>
</template>
