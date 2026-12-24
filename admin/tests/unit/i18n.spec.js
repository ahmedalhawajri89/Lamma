import { describe, it, expect } from 'vitest'
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join, resolve } from 'node:path'
import en from '@/locales/en.json'

/**
 * تغطية ترجمة اللوحة: كل نصٍّ عربي يمرّ بـ t('…') له مقابلٌ في en.json.
 * نصٌّ جديد بلا ترجمة يُفشل الاختبار بدل أن يظهر عربياً وسط لوحةٍ إنجليزية.
 * وكل نصٍّ عربيٍّ ظاهر خارج t() في القوالب يُعدّ كذلك (انظر الاختبار الثاني).
 */
const SRC = resolve(__dirname, '../../src')

function files(dir) {
  return readdirSync(dir).flatMap((name) => {
    const p = join(dir, name)
    if (statSync(p).isDirectory()) return files(p)
    return /\.(vue|js)$/.test(name) ? [p] : []
  })
}

const ARABIC = /[؀-ۿ]/
const sources = files(SRC).filter((f) => !f.endsWith('i18n.js')).map((f) => [f, readFileSync(f, 'utf8')])

describe('ترجمة اللوحة', () => {
  it('كل مفتاح عربي في t() له ترجمة إنجليزية', () => {
    const missing = new Set()
    for (const [, src] of sources) {
      for (const m of src.matchAll(/\bt\(\s*'((?:[^'\\]|\\.)*)'/g)) {
        const key = m[1].replace(/\\'/g, "'")
        if (ARABIC.test(key) && !(key in en)) missing.add(key)
      }
    }
    expect([...missing]).toEqual([])
  })

  it('لا نصّ عربي ظاهر في القوالب خارج t()', () => {
    const leaks = []
    for (const [file, src] of sources) {
      if (!file.endsWith('.vue')) continue
      const template = (src.match(/<template>([\s\S]*)<\/template>/) ?? [, ''])[1]
        .replace(/<!--[\s\S]*?-->/g, '')
        .replace(/\{\{[\s\S]*?\}\}/g, '')            // التعابير: t() داخلها يغطّيها الاختبار الأول
        .replace(/\s:[\w.-]+="[^"]*"/g, '')           // الخصائص المربوطة كذلك
        .replace(/\s(?:v-[\w:.-]+|@[\w.-]+)="[^"]*"/g, '')
        .replace(/\slang="ar"[^>]*>[^<]*/g, '')      // «العربية» زرّ اللغة، عمداً بالعربية
      for (const line of template.split('\n')) {
        if (ARABIC.test(line)) leaks.push(`${file.replace(SRC, 'src')}: ${line.trim().slice(0, 80)}`)
      }
    }
    expect(leaks).toEqual([])
  })
})
