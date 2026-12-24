<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ContactStatus;
use App\Enums\GuardianRelation;
use App\Enums\HousingStatus;
use App\Enums\MessageStatus;
use App\Enums\OrphanStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PostStatus;
use App\Enums\ReportStatus;
use App\Enums\SponsorshipStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\City;
use App\Models\Country;
use App\Models\DisbursementCategory;
use App\Models\Orphan;
use App\Models\PostCategory;
use App\Models\Program;
use App\Support\Locale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

/**
 * سجل النشاط بلغة من يقرؤه.
 *
 * كان يُعرض كما خُزّن: «هدى النجارعدّلكفالة#139» بكلمات ملتصقة، وتواريخ
 * `2027-08-23T00:00:00.000000Z`، و`Report` و`draft` و`false` و«البرنامج: 1».
 * هنا يصير جملة عربية، والسجلّ باسمه أو مرجعه لا برقمه، والقيم بتسمياتها.
 */
class ActivityFormatter
{
    /** @var array<string, array{label: string, path: callable(Model|null, int|null): ?string}> */
    private array $subjects;

    /** @var array<string, string> */
    private const FIELDS = [
        'status' => 'الحالة',
        'is_urgent' => 'عاجل',
        'monthly_need' => 'الحاجة الشهرية',
        'monthly_amount' => 'المبلغ الشهري',
        'program_id' => 'البرنامج',
        'verified_at' => 'التوثيق',
        'published_at' => 'النشر',
        'next_due_at' => 'القسط القادم',
        'share_percent' => 'نسبة الحصة',
        'cancellation_reason' => 'سبب الإلغاء',
        'amount' => 'المبلغ',
        'amount_base' => 'المبلغ بالدولار',
        'currency' => 'العملة',
        'category_id' => 'البند',
        'orphan_id' => 'الطفل',
        'spent_on' => 'تاريخ الصرف',
        'description' => 'البيان',
        'role' => 'الدور',
        'assigned_country_id' => 'البلد المُسنَد',
        'name' => 'الاسم',
        'country_id' => 'الدولة',
        'city_id' => 'المدينة',
        'address' => 'العنوان',
        'members_count' => 'عدد الأفراد',
        'monthly_income' => 'دخل الأسرة الشهري',
        'housing_status' => 'السكن',
        'guardian.full_name' => 'اسم الوصي',
        'guardian.relation' => 'صلة الوصي',
        'guardian.phone' => 'هاتف الوصي',
        'guardian.occupation' => 'عمل الوصي',
        'guardian.monthly_income' => 'دخل الوصي',
        'phone' => 'الهاتف',
        'title' => 'العنوان',
        'method' => 'الوسيلة',
        'reference' => 'المرجع',
        'question' => 'السؤال',
        'answer' => 'الجواب',
        'is_published' => 'منشور',
        'is_active' => 'ظاهر',
        'sort_order' => 'الترتيب',
        'quote' => 'النص',
        'url' => 'الرابط',
    ];

    public function __construct()
    {
        $this->subjects = [
            'Orphan' => ['label' => 'ملف يتيم', 'path' => fn ($m, $id) => "/orphans/{$id}"],
            'Family' => ['label' => 'أسرة', 'path' => fn ($m, $id) => "/families/{$id}"],
            'Sponsorship' => ['label' => 'كفالة', 'path' => fn ($m, $id) => '/sponsorships?q='.urlencode((string) ($m?->getAttribute('reference_code') ?? ''))],
            'Payment' => ['label' => 'دفعة', 'path' => fn ($m, $id) => '/payments?q='.urlencode((string) ($m?->getAttribute('reference_code') ?? ''))],
            'Disbursement' => ['label' => 'صرف', 'path' => fn () => '/disbursements'],
            'ContinuityFundEntry' => ['label' => 'صندوق الاستمرارية', 'path' => fn () => '/fund'],
            'Report' => ['label' => 'تقرير', 'path' => fn ($m, $id) => "/reports?review={$id}"],
            'Message' => ['label' => 'رسالة', 'path' => fn () => '/messages'],
            'User' => ['label' => 'حساب', 'path' => fn () => '/users'],
            'Post' => ['label' => 'مقال', 'path' => fn () => '/content'],
            'Faq' => ['label' => 'سؤال شائع', 'path' => fn () => '/content'],
            'Testimonial' => ['label' => 'شهادة كافل', 'path' => fn () => '/content'],
            'Partner' => ['label' => 'شريك', 'path' => fn () => '/content'],
            'ContactMessage' => ['label' => 'رسالة تواصل', 'path' => fn () => '/contacts'],
        ];
    }

    /** @return array<string, string> */
    public function subjectTypes(): array
    {
        return array_map(fn ($s) => __($s['label']), $this->subjects);
    }

    /**
     * أقسام السجل كما يفكّر فيها من يراجعه: «ماذا جرى على المال هذا الأسبوع؟»
     * لا «ماذا جرى على جدول Payment». والإعدادات بلا سجلٍّ مرتبط (subject).
     *
     * @var array<string, array{label: string, types: array<int, string>}>
     */
    public const GROUPS = [
        'children' => ['label' => 'الأطفال والأسر', 'types' => ['Orphan', 'Family', 'Report']],
        'money' => ['label' => 'المال', 'types' => ['Sponsorship', 'Payment', 'Disbursement', 'ContinuityFundEntry']],
        'comms' => ['label' => 'التواصل', 'types' => ['Message', 'ContactMessage']],
        'content' => ['label' => 'المحتوى', 'types' => ['Post', 'Faq', 'Testimonial', 'Partner']],
        'system' => ['label' => 'الحسابات والإعدادات', 'types' => ['User']],
    ];

    /**
     * ما يستحق نظرة ثانية: حسابات الفريق والإعدادات، والحذف والاسترداد،
     * وتغيير مسار ملف طفل ورفض مستنداته، وكل تصدير أو تنزيل لبيانات خرجت
     * من المنصة. لا كل دفعة وصرف: ذاك عمل المحاسب اليومي، وعلامةٌ على ثلث
     * السجل لا تلفت النظر إلى شيء.
     */
    public const SENSITIVE_TYPES = ['User'];

    public const SENSITIVE_EVENTS = ['deleted', 'refunded', 'settings_updated', 'status_changed', 'document_rejected'];

    /** الوصف يبدأ بفعل تصدير أو تنزيل: بيانات غادرت المنصة */
    public const EXPORT_PATTERN = ['صدّر%', 'نزّل%'];

    public static function groupOf(string $type, ?string $event): ?string
    {
        if ($type === '' && $event === 'settings_updated') {
            return 'system';
        }

        foreach (self::GROUPS as $key => $group) {
            if (in_array($type, $group['types'], true)) {
                return $key;
            }
        }

        return null;
    }

    public static function isSensitive(Activity $a): bool
    {
        $type = class_basename((string) $a->subject_type);

        return in_array($type, self::SENSITIVE_TYPES, true)
            || in_array($a->event, self::SENSITIVE_EVENTS, true)
            || preg_match('/^(صدّر|نزّل)/u', (string) $a->description) === 1;
    }

    /** @return array<string, mixed> */
    public function format(Activity $activity): array
    {
        $type = class_basename((string) $activity->subject_type);
        $subject = $activity->relationLoaded('subject') ? $activity->subject : null;
        $props = $activity->properties?->toArray() ?? [];
        $meta = $this->subjects[$type] ?? null;
        /** @var Model|null $causer */
        $causer = $activity->causer;

        return [
            'id' => $activity->id,
            'event' => $activity->event,
            'actor' => $causer?->getAttribute('name') ?? __('النظام'),
            'action' => $this->action($activity, $meta),
            'subject_type' => $type ?: null,
            'subject_label' => $meta !== null ? __($meta['label']) : ($activity->event === 'settings_updated' ? __('الإعدادات') : null),
            'group' => self::groupOf($type, $activity->event),
            'sensitive' => self::isSensitive($activity),
            'actor_id' => $activity->causer_id,
            'subject_name' => $this->subjectName($type, $subject, $activity->subject_id),
            'subject_path' => $meta && $activity->subject_id ? ($meta['path'])($subject, $activity->subject_id) : ($type === '' && $activity->event === 'settings_updated' ? '/settings' : null),
            'changes' => $this->changes($type, $props['old'] ?? [], $props['attributes'] ?? []),
            'note' => $props['reason'] ?? $props['note'] ?? null,
            'created_at' => $activity->created_at?->toIso8601String(),
        ];
    }

    /** الفعل: الوصف العربي المكتوب عند التسجيل، وإلا فعلٌ من الحدث ونوع السجل */
    private function action(Activity $activity, ?array $meta): string
    {
        $description = (string) $activity->description;

        // السجلات الآلية (LogsActivity) تكتب الحدث بالإنجليزية وصفاً
        if ($description !== '' && ! in_array($description, ['created', 'updated', 'deleted', 'restored'], true)) {
            return __($description);
        }

        $label = $meta !== null ? __($meta['label']) : __('سجلاً');
        // «Created sponsorship» لا «Created Sponsorship»؛ العربية لا تتأثر
        $subject = ['subject' => preg_match('/^[A-Z][a-z]/', $label) === 1 ? lcfirst($label) : $label];

        return trim(match ($activity->event) {
            'created' => __('أنشأ :subject', $subject),
            'updated' => __('عدّل :subject', $subject),
            'deleted' => __('حذف :subject', $subject),
            'restored' => __('استعاد :subject', $subject),
            default => __('غيّر :subject', $subject),
        });
    }

    private function subjectName(string $type, ?Model $subject, ?int $id): ?string
    {
        if ($subject === null) {
            return $id ? __('رقم :id', ['id' => $id]) : null;
        }

        return match ($type) {
            'Orphan' => trim("{$subject->getAttribute('first_name')} · {$subject->getAttribute('reference_code')}"),
            'Sponsorship', 'Payment' => $subject->getAttribute('reference_code'),
            'Family' => $subject->getAttribute('family_code'),
            'Report' => $subject->getAttribute('title'),
            'User' => $subject->getAttribute('name'),
            'Post' => $subject->getAttribute('title'),
            'Faq' => mb_strimwidth((string) $subject->getAttribute('question'), 0, 60, '…'),
            'Testimonial' => $subject->getAttribute('author_name') ?? __('رقم :id', ['id' => $id]),
            'Partner' => $subject->getAttribute('name') ?? __('رقم :id', ['id' => $id]),
            'ContactMessage' => $subject->getAttribute('name'),
            'Disbursement' => "{$subject->getAttribute('amount')} {$subject->getAttribute('currency')}",
            default => __('رقم :id', ['id' => $id]),
        };
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<int, array{field: string, label: string, before: ?string, after: ?string}>
     */
    private function changes(string $type, array $before, array $after): array
    {
        $out = [];

        foreach (array_unique([...array_keys($after), ...array_keys($before)]) as $field) {
            if (in_array($field, ['updated_at', 'created_at', 'id', 'password', 'remember_token'], true)) {
                continue;
            }

            $out[] = [
                'field' => (string) $field,
                // «العنوان» بالعربية للعنوان البريدي وعنوان المقال معاً، وبالإنجليزية كلمتان
                'label' => $field === 'title' ? Locale::pick(self::FIELDS['title'], 'Title')
                    : (isset(self::FIELDS[$field]) ? __(self::FIELDS[$field]) : $this->settingLabel((string) $field)),
                'before' => array_key_exists($field, $before) ? $this->value($type, (string) $field, $before[$field]) : null,
                'after' => array_key_exists($field, $after) ? $this->value($type, (string) $field, $after[$field]) : null,
            ];
        }

        return $out;
    }

    private function value(string $type, string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return __('فارغ');
        }

        if (is_bool($value) || in_array($field, ['is_urgent', 'is_published', 'is_active', 'policy.moderate_messages'], true)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? __('نعم') : __('لا');
        }

        $enum = match (true) {
            $field === 'status' => match ($type) {
                'Orphan' => OrphanStatus::class,
                'Sponsorship' => SponsorshipStatus::class,
                'Payment' => PaymentStatus::class,
                'Message' => MessageStatus::class,
                'User' => UserStatus::class,
                'Post' => PostStatus::class,
                'Report' => ReportStatus::class,
                'ContactMessage' => ContactStatus::class,
                default => null,
            },
            $field === 'role' => UserRole::class,
            $field === 'housing_status' => HousingStatus::class,
            $field === 'guardian.relation' => GuardianRelation::class,
            $field === 'method' => PaymentMethod::class,
            default => null,
        };

        // «role» في شهادة الكافل نصّ حرّ (صفته)، لا دور مستخدم
        if ($type === 'Testimonial' && $field === 'role') {
            $enum = null;
        }

        if ($enum !== null && is_string($value) && ($case = $enum::tryFrom($value)) !== null) {
            return $case->label();
        }

        $named = match ($field) {
            'program_id' => ($p = Program::find($value)) ? Locale::pick($p->name_ar, $p->name_en) : null,
            'category_id' => ($c = ($type === 'Post' ? PostCategory::find($value) : DisbursementCategory::find($value))) ? Locale::pick($c->name_ar, $c->name_en) : null,
            'assigned_country_id', 'country_id' => ($c = Country::find($value)) ? Locale::pick($c->name_ar, $c->name_en) : null,
            'city_id' => ($c = City::find($value)) ? Locale::pick($c->name_ar, $c->name_en) : null,
            'orphan_id' => ($o = Orphan::withTrashed()->find($value)) ? "{$o->first_name} · {$o->reference_code}" : null,
            default => null,
        };
        if ($named !== null) {
            return $named;
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            /*
             * التاريخ المجرّد (موعد قسط، تاريخ صرف) يُخزَّن منتصف ليل UTC، فتحويله
             * إلى توقيت غزة كان يُظهره «02:00». يُعرض يوماً بلا ساعة ولا تحويل،
             * أما اللحظة (توثيق، نشر) فتُحوَّل وتُعرض ساعتها.
             */
            $dateOnly = in_array($field, ['next_due_at', 'spent_on', 'date_of_birth', 'started_at', 'visit_date'], true)
                || ! preg_match('/[T ]\d{2}:\d{2}/', $value)
                || str_contains($value, 'T00:00:00.000000Z');

            return $dateOnly
                ? Carbon::parse(substr($value, 0, 10))->locale(app()->getLocale())->translatedFormat('j F Y')
                : Carbon::parse($value)->timezone(config('kafala.display_timezone'))->locale(app()->getLocale())->translatedFormat(__('j F Y، H:i'));
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return mb_strimwidth((string) $value, 0, 140, '…');
    }

    private function settingLabel(string $field): string
    {
        $labels = [
            'site.name' => 'اسم المنصة',
            'site.name_en' => 'اسم المنصة بالإنجليزية',
            'site.tagline' => 'الوصف المختصر',
            'site.tagline_en' => 'الوصف المختصر بالإنجليزية',
            'site.email' => 'بريد التواصل',
            'site.phone' => 'الهاتف',
            'site.address' => 'العنوان',
            'site.address_en' => 'العنوان بالإنجليزية',
            'site.start_year' => 'سنة التأسيس',
            'finance.overhead_target_percent' => 'نسبة التشغيل المستهدفة',
            'finance.platform_fee_percent' => 'نسبة التشغيل من كل دفعة',
            'finance.continuity_fund_percent' => 'حصة صندوق الاستمرارية من التشغيل',
            'policy.moderate_messages' => 'مراجعة رسائل الكفلاء',
            'policy.report_cadence_months' => 'دورية التقارير بالأشهر',
        ];

        return isset($labels[$field]) ? __($labels[$field]) : $field;
    }
}
