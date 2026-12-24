/**
 * لغة اللوحة: العربية افتراضاً، والإنجليزية لمن يختارها.
 *
 * المفتاح هو النص العربي نفسه، كما في الموقع (`__()` و`t()`): القالب يبقى
 * مقروءاً بلغته، ولا يُخترع اسمٌ لكل جملة. والترجمة في locales/en.json،
 * ويحرسها اختبارٌ يُفشل البناء إن بقي نصٌّ بلا مقابل (tests/unit/i18n.spec.js).
 *
 * تبديل اللغة يعيد تحميل الصفحة عمداً: قوائم الخيارات والتسميات تُبنى مرة
 * عند تحميل كل وحدة، فإعادة التحميل أصدق من جعل كل نصٍّ تفاعلياً.
 */
import en from './locales/en.json'

const KEY = 'lamma.admin.locale'
export const LOCALES = ['ar', 'en']

function stored() {
  try {
    const v = localStorage.getItem(KEY)
    return LOCALES.includes(v) ? v : 'ar'
  } catch {
    return 'ar'
  }
}

export const locale = stored()
export const isAr = locale === 'ar'
export const dir = isAr ? 'rtl' : 'ltr'
/** لغة Intl: العربية بأرقامٍ لاتينية كبقية أرقام اللوحة */
export const intl = isAr ? 'ar-u-nu-latn' : 'en-GB'

/** «{n} طفلاً» ← «{n} children»: المتغيّرات بين قوسين معقوفين */
export function t(key, vars) {
  let s = isAr ? key : (en[key] ?? key)
  if (vars) s = s.replace(/\{(\w+)\}/g, (m, k) => (vars[k] ?? m))
  return s
}

/**
 * العدد بصيغته: العربية مفرد ومثنى وجمع قلة وكثرة، والإنجليزية مفرد وجمع.
 * plural(n, { ar: { one, two, few, other }, en: { one, other } }) و{n} للعدد.
 */
export function plural(n, forms) {
  const f = forms[locale] ?? forms.ar
  let s
  if (isAr) {
    s = n === 1 ? f.one : n === 2 ? (f.two ?? f.other) : n >= 3 && n <= 10 ? (f.few ?? f.other) : f.other
  } else {
    s = n === 1 ? f.one : f.other
  }
  return (s ?? '').replace('{n}', new Intl.NumberFormat('en-US').format(n))
}

/**
 * كلمةٌ عربية واحدة بمعنيين في الإنجليزية («العنوان»: Address وTitle، و«موقوفة»:
 * Paused وSuspended): المفتاح الواحد لا يحمل إلا ترجمةً واحدة، فهنا الزوج صريحاً.
 */
export const pick = (ar, en) => (isAr ? ar : en)

export function setLocale(next) {
  if (!LOCALES.includes(next) || next === locale) return
  try { localStorage.setItem(KEY, next) } catch { /* التخزين معطّل: تبقى العربية */ }
  window.location.reload()
}

/** اتجاه الصفحة ولغتها وعنوانها، مرة عند الإقلاع */
export function applyDocumentLocale() {
  document.documentElement.lang = locale
  document.documentElement.dir = dir
}
