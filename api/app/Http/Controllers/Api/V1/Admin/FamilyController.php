<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AssociationStatus;
use App\Enums\CareArrangement;
use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\HousingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\FamilyResource;
use App\Models\Association;
use App\Models\Country;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Program;
use App\Support\Locale;
use App\Support\StaffScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FamilyController extends Controller
{
    /** الترتيب المسموح؛ «دخل الفرد» مشتقّ فيُحسب في الاستعلام */
    private const SORTS = ['id', 'members_count', 'monthly_income', 'per_capita', 'orphans_count'];

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('families.manage') || $request->user()->can('orphans.view'), 403);

        $query = $this->filtered($request)
            ->with(['country', 'city:id,name_ar,name_en', 'guardian'])
            ->withCount('orphans')
            ->when($request->filled('housing_status'), fn ($q) => $q->where('housing_status', $request->string('housing_status')));

        $sort = in_array($request->string('sort')->toString(), self::SORTS, true) ? $request->string('sort')->toString() : 'id';
        $dir = $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc';

        $query = $sort === 'per_capita'
            // الدخل المجهول آخراً في الاتجاهين: ليس «صفراً»
            ? $query->orderByRaw('monthly_income IS NULL')->orderByRaw("monthly_income / GREATEST(members_count, 1) {$dir}")
            : $query->orderBy($sort, $dir);

        $families = $query->orderBy('id', 'desc')->paginate($this->perPage($request, 20));

        $base = $this->filtered($request);

        return response()->json([
            'data' => FamilyResource::collection($families->items()),
            'meta' => [
                'total' => $families->total(), 'current_page' => $families->currentPage(), 'last_page' => $families->lastPage(),
                // تبويبات السكن بأعدادها تحت الفلاتر الأخرى، وما يحتاج متابعة
                'housing_counts' => (clone $base)->toBase()->select('housing_status', DB::raw('COUNT(*) as aggregate'))
                    ->groupBy('housing_status')->pluck('aggregate', 'housing_status')->map(fn ($n) => (int) $n),
                'all_count' => (clone $base)->count(),
                'without_orphans_count' => (clone $base)->doesntHave('orphans')->count(),
            ],
        ]);
    }

    /**
     * الفلاتر المشتركة بين الجدول وعدّاداته، عدا السكن. والمشرف مقيّد ببلده
     * في الاستعلام نفسه، فلا يتسرّب عددٌ من بلد آخر.
     */
    private function filtered(Request $request): Builder
    {
        $query = StaffScope::for($request->user())->families(Family::query());

        return $query
            ->when($request->filled('q'), fn ($q) => $q->where(function ($w) use ($request): void {
                $term = addcslashes($request->string('q')->toString(), '%_\\');
                $w->where('family_code', 'like', "%{$term}%")
                    ->orWhereHas('guardian', fn ($g) => $g->where('full_name', 'like', "%{$term}%"))
                    // اسم أحد أيتامها: من يبحث عن «أمنية» يجد أسرتها
                    ->orWhereHas('orphans', fn ($o) => $o->where('first_name', 'like', "{$term}%"));
            }))
            ->when($request->filled('country_id'), fn ($q) => $q->where('country_id', $request->integer('country_id')))
            ->when($request->boolean('without_orphans'), fn ($q) => $q->doesntHave('orphans'));
    }

    public function show(Request $request, Family $family): JsonResponse
    {
        abort_unless($request->user()->can('families.manage') || $request->user()->can('orphans.view'), 403);

        // المشرف الميداني لا يرى أسرة خارج بلده، وفيها بيانات الوصي وهاتفه.
        // 404 لا 403: لا نؤكّد وجود سجل لمن لا يحقّ له رؤيته
        abort_unless(StaffScope::for($request->user())->allowsFamily($family), 404);

        return response()->json([
            'data' => new FamilyResource($family->load([
                'country', 'city', 'guardian', 'association', 'careAttester:id,name',
                'orphans' => fn ($q) => $q->orderBy('date_of_birth'),
                'orphans.program',
            ])),
        ]);
    }

    /**
     * الأسرة والوصي يُنشآن معاً في معاملة واحدة.
     * أسرةٌ بلا وصي تخرق المفتاح الأجنبي، ووصيٌّ بلا أسرة صفٌّ يتيم لا يُشار إليه.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('families.manage'), 403);

        $validated = $request->validate([
            'guardian.full_name' => ['required', 'string', 'min:3', 'max:120'],
            'guardian.relation' => ['required', Rule::in(GuardianRelation::values())],
            'guardian.phone' => ['nullable', 'string', 'max:24'],
            'guardian.national_id' => ['nullable', 'string', 'max:32'],
            'guardian.occupation' => ['nullable', 'string', 'max:80'],
            'guardian.monthly_income' => ['nullable', 'numeric', 'min:0', 'max:100000'],

            'country_id' => ['required', 'integer', 'exists:countries,id'],
            // المدينة من الدولة المختارة: كان يُقبل حفظ أسرة في غزة بمدينة القاهرة
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where('country_id', $request->integer('country_id'))],
            'address' => ['nullable', 'string', 'max:200'],
            'members_count' => ['required', 'integer', 'min:1', 'max:30'],
            'monthly_income' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'housing_status' => ['required', Rule::in(HousingStatus::values())],
            ...$this->careRules($request, $request->integer('country_id')),
        ], [
            'guardian.full_name.required' => __('اسم الوصي مطلوب.'),
            'guardian.relation.required' => __('صلة الوصي بالطفل مطلوبة.'),
            'country_id.required' => __('الدولة مطلوبة.'),
            'city_id.exists' => __('هذه المدينة ليست في الدولة المختارة.'),
        ]);

        $this->ensureCountryAllowed($request, (int) $validated['country_id']);
        $this->ensureAssociationAllowed($request, $validated['association_id'] ?? null);

        /*
         * كشف التكرار الذي يَعِد به النموذج: الوصيّ نفسه برقم هويته مسجَّل في
         * أسرة أخرى. بلا هذا تُسجَّل الأسرة مرتين وتُموَّل مرتين.
         */
        if (! empty($validated['guardian']['national_id'])) {
            $probe = new Guardian;
            $probe->setNationalId($validated['guardian']['national_id']);
            $existing = Family::whereHas('guardian', fn ($g) => $g->where('national_id_hash', $probe->national_id_hash))->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'guardian.national_id' => __('رقم الهوية هذا مسجَّل لوصيّ الأسرة :code. افتحها بدل إنشاء أسرة جديدة.', ['code' => $existing->family_code]),
                ]);
            }
        }

        $family = DB::transaction(function () use ($validated, $request): Family {
            /**
             * `national_id` يُستثنى من الإسناد الجماعي بقصد.
             *
             * الحقل ليس في `$fillable` لأن الرقم الخام لا يُخزَّن أبداً؛
             * `setNationalId` وحدها تكتب البصمة المُملَّحة. وتمريره في
             * المُنشئ كان يُسقط الطلب بـ`MassAssignmentException` تحت الوضع
             * الصارم — لكن فقط حين يرسله العميل، ولم يكن أي عميل يرسله قبل
             * أن يوجد هذا النموذج في اللوحة.
             */
            $guardian = new Guardian(collect($validated['guardian'])->except('national_id')->all());
            $guardian->setNationalId($validated['guardian']['national_id'] ?? null);
            $guardian->save();

            $family = Family::create([
                ...collect($validated)->except(['guardian', 'care_attest'])->all(),
                'guardian_id' => $guardian->id,
                'family_code' => $this->nextCode(),
            ]);
            $this->applyCareAttestation($family, $validated, $request);

            return $family;
        });

        return response()->json([
            'message' => __('أُنشئت الأسرة.'),
            'data' => new FamilyResource($family->load(['country', 'city', 'guardian', 'association'])),
        ], 201);
    }

    public function update(Request $request, Family $family): JsonResponse
    {
        abort_unless($request->user()->can('families.manage'), 403);
        abort_unless(StaffScope::for($request->user())->allowsFamily($family), 404);

        $validated = $request->validate([
            'country_id' => ['sometimes', 'integer', 'exists:countries,id'],
            'city_id' => ['sometimes', 'nullable', 'integer', Rule::exists('cities', 'id')->where('country_id', $request->integer('country_id', $family->country_id))],
            'address' => ['sometimes', 'nullable', 'string', 'max:200'],
            'members_count' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'monthly_income' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'housing_status' => ['sometimes', Rule::in(HousingStatus::values())],
            'guardian.full_name' => ['sometimes', 'string', 'min:3', 'max:120'],
            'guardian.relation' => ['sometimes', Rule::in(GuardianRelation::values())],
            'guardian.phone' => ['sometimes', 'nullable', 'string', 'max:24'],
            'guardian.occupation' => ['sometimes', 'nullable', 'string', 'max:80'],
            'guardian.monthly_income' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            ...$this->careRules($request, $request->integer('country_id', $family->country_id), partial: true),
        ], [
            'city_id.exists' => __('هذه المدينة ليست في الدولة المختارة.'),
        ]);

        if (isset($validated['country_id'])) {
            $this->ensureCountryAllowed($request, (int) $validated['country_id']);
        }
        if (array_key_exists('association_id', $validated)) {
            $this->ensureAssociationAllowed($request, $validated['association_id']);
        }

        DB::transaction(function () use ($validated, $family, $request): void {
            $arrangementBefore = $family->care_arrangement;
            $family->update(collect($validated)->except(['guardian', 'care_attest'])->all());

            // ترتيبٌ تغيّر بلا إقرار: الإقرار القديم كان عن ترتيبٍ آخر، فيسقط
            if ($family->care_arrangement !== $arrangementBefore && empty($validated['care_attest'])) {
                $family->forceFill(['care_attested_at' => null, 'care_attested_by' => null, 'care_review_due_at' => null])->save();
            }
            $this->applyCareAttestation($family, $validated, $request);

            if (isset($validated['guardian'])) {
                $guardian = $family->guardian;
                $guardian->fill($validated['guardian']);
                $dirty = $guardian->getDirty();

                /*
                 * الوصيّ جزءٌ من ملف الأسرة في السجل: من غيّر اسمه أو صلته.
                 * والهاتف يُسجَّل أنه تغيّر دون قيمته، فالسجل يقرؤه من لا يرى الهاتف.
                 */
                if ($dirty !== []) {
                    $old = collect($dirty)->keys()->mapWithKeys(fn ($k) => ["guardian.{$k}" => $k === 'phone' ? '•••' : $guardian->getOriginal($k)])->all();
                    $new = collect($dirty)->mapWithKeys(fn ($v, $k) => ["guardian.{$k}" => $k === 'phone' ? '•••' : $v])->all();
                    $guardian->save();

                    activity('families')->performedOn($family)->causedBy($request->user())->event('updated')
                        ->withProperties(['old' => $old, 'attributes' => $new])
                        ->log('updated');
                }
            }
        });

        return response()->json([
            'message' => __('حُفظت التعديلات.'),
            'data' => new FamilyResource($family->fresh()->load(['country', 'city', 'guardian', 'association', 'careAttester:id,name'])),
        ]);
    }

    /**
     * بيانات مرجعية للنماذج: الدول ومدنها والبرامج.
     *
     * طلب واحد بدل ثلاثة، والواجهة تخزّنه: هذه بيانات تتغيّر مرات معدودة
     * في السنة، ولا معنى لجلبها عند كل فتح لنموذج.
     */
    public function references(): JsonResponse
    {
        return response()->json([
            'data' => [
                'countries' => Country::operational()
                    ->with(['cities:id,country_id,name_ar,name_en'])
                    ->get()
                    ->map(fn (Country $c): array => [
                        'id' => $c->id,
                        'name' => Locale::pick($c->name_ar, $c->name_en),
                        'cities' => $c->cities->map(fn ($city): array => [
                            'id' => $city->id,
                            'name' => Locale::pick($city->name_ar, $city->name_en),
                        ])->all(),
                    ]),

                'programs' => Program::active()->get()->map(fn (Program $p): array => [
                    'id' => $p->id,
                    'name' => Locale::pick($p->name_ar, $p->name_en),
                    'price' => (float) $p->monthly_price,
                ]),

                // الجمعيات لنموذج الأسرة والموظف: الموقوفة لا تُسنَد إليها أسرٌ جديدة
                'associations' => Association::query()
                    ->where('status', '!=', AssociationStatus::Suspended)
                    ->orderBy('name_ar')
                    ->get(['id', 'name_ar', 'name_en', 'country_id', 'status'])
                    ->map(fn (Association $a): array => [
                        'id' => $a->id, 'name' => $a->displayName(), 'country_id' => $a->country_id,
                        'status' => $a->status->value, 'status_label' => $a->status->label(),
                    ]),
                'care_arrangements' => CareArrangement::options(),
                'relations' => GuardianRelation::options(),
                'housing' => HousingStatus::options(),
                'genders' => Gender::options(),
                'document_types' => DocumentType::options(),
            ],
        ]);
    }

    private function nextCode(): string
    {
        // الأكبر رقماً لا نصّاً، كي لا يتكرر الرمز بعد FAM-9999
        $next = (int) Family::query()->lockForUpdate()->max(DB::raw('CAST(SUBSTRING(family_code, 5) AS UNSIGNED)')) + 1;

        return 'FAM-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * المشرف الميداني مقيَّد ببلده المُسنَد، كما في `OrphanPolicy`.
     * المدير والمحاسب بلا بلد مُسنَد، فيريان الجميع.
     */

    /**
     * الجمعية وترتيب الرعاية في نموذج الأسرة: الجمعية من بلد الأسرة، والإقرار
     * («أؤكّد الآن») يسجّل من أقرّ ومتى يُراجَع.
     *
     * @return array<string, array<int, mixed>>
     */
    private function careRules(Request $request, int $countryId, bool $partial = false): array
    {
        $opt = $partial ? ['sometimes'] : [];

        return [
            'association_id' => [...$opt, 'nullable', 'integer', Rule::exists('associations', 'id')
                ->where('country_id', $countryId)
                ->whereNot('status', AssociationStatus::Suspended->value)],
            'care_arrangement' => [...$opt, 'nullable', Rule::in(CareArrangement::values())],
            'care_attest' => ['sometimes', 'boolean'],
        ];
    }

    /** موظف الجمعية لا يُسند أسرةً إلى جمعية غير جمعيته. */
    private function ensureAssociationAllowed(Request $request, ?int $associationId): void
    {
        $own = StaffScope::for($request->user())->associationId;

        if ($own !== null && $associationId !== null && $associationId !== $own) {
            throw ValidationException::withMessages(['association_id' => __('تُسند أسرك إلى جمعيتك وحدها.')]);
        }
    }

    /** @param array<string, mixed> $validated */
    private function applyCareAttestation(Family $family, array $validated, Request $request): void
    {
        if (! empty($validated['care_attest']) && $family->care_arrangement !== null) {
            $family->attestCare($family->care_arrangement, $request->user());
        }
    }

    /** لا يُنشئ المشرف أسرة في بلد آخر، ولا ينقل أسرة إليه. */
    private function ensureCountryAllowed(Request $request, int $countryId): void
    {
        if (! StaffScope::for($request->user())->allowsCountry($countryId)) {
            throw ValidationException::withMessages([
                'country_id' => __('لا يمكنك إضافة أسرة أو نقلها إلى بلد خارج منطقتك.'),
            ]);
        }
    }
}
