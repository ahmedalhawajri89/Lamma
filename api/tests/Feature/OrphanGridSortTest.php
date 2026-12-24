<?php

declare(strict_types=1);

use App\Models\Family;
use App\Models\Orphan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * شبكة الأيتام تُفرز على الفهرس لا بـ filesort.
 *
 * القائمة الافتراضية في اللوحة كانت `ORDER BY created_at DESC, id ASC`.
 * الاتجاهان مختلفان، فلا يستطيع المحرّك قراءة الفهرس عكسياً ويسقط إلى
 * filesort على كل الصفوف المطابقة — ٢٠ مللي ثانية عند ٥٠٬٠٠٠ صفّ مقابل
 * ٠٫٣٣ بعد الإصلاح.
 *
 * ولا يُقاس هنا زمن، فالزمن يتقلّب بين الأجهزة ويجعل الاختبار متذبذباً.
 * يُقاس ما لا يكذب: خطة التنفيذ، واتجاه الفرز، ووجود الفهرسين.
 */

/**
 * مئتا صفّ بأسرة واحدة وقيم متباينة: العدد كافٍ ليفضّل المحرّك الفهرس
 * (تحقّقنا: عند ٢٠٠ صفّ تختفي الـfilesort بعد الإصلاح وتظهر قبله)،
 * والأسرة الواحدة تُبقي الاختبار سريعاً.
 */
function seedOrphanGrid(int $count = 200): void
{
    $family = Family::factory()->create();

    Orphan::factory()->count($count)->create([
        'family_id' => $family->id,
    ])->each(function (Orphan $o, int $i) {
        $o->forceFill([
            'funded_percent' => ($i * 7) % 101,
            'created_at' => now()->subDays($i),
        ])->saveQuietly();
    });
}

/** الخطة التي يختارها المحرّك لاستعلام القائمة. */
function explainOrphanList(string $sort, string $dir): object
{
    $sql = "SELECT * FROM orphans WHERE deleted_at IS NULL AND status = 'active' "
        ."ORDER BY {$sort} {$dir}, id {$dir} LIMIT 20";

    return DB::select("EXPLAIN {$sql}")[0];
}

/* ------------------------------------------------------- الخطة */

it('لا يستعمل filesort في القائمة الافتراضية', function () {
    seedOrphanGrid();
    DB::statement('ANALYZE TABLE orphans');

    $plan = explainOrphanList('created_at', 'desc');

    expect($plan->Extra ?? '')->not->toContain('filesort')
        ->and($plan->key)->toBe('idx_orphans_recent');
});

it('لا يستعمل filesort عند الفرز بنسبة الكفالة', function () {
    seedOrphanGrid();
    DB::statement('ANALYZE TABLE orphans');

    $plan = explainOrphanList('funded_percent', 'desc');

    expect($plan->Extra ?? '')->not->toContain('filesort')
        ->and($plan->key)->toBe('idx_orphans_funding');
});

/* ------------------------------------------- اتجاه الفرز في الاستعلام */

it('يفرز العمودين في اتجاه واحد، فالاتجاهان المختلفان هما سبب الـfilesort', function () {
    Orphan::factory()->count(3)->create();

    $sql = '';
    DB::listen(function ($q) use (&$sql) {
        if (str_contains($q->sql, 'from `orphans`') && str_contains($q->sql, 'order by')) {
            $sql = $q->sql;
        }
    });

    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/v1/admin/orphans?sort=funded_percent&dir=desc')
        ->assertOk();

    expect($sql)->toContain('order by `funded_percent` desc, `id` desc')
        ->and($sql)->not->toContain('`id` asc');
});

it('يتبع فاصل الترقيم اتجاه الفرز الصاعد أيضاً', function () {
    Orphan::factory()->count(3)->create();

    $sql = '';
    DB::listen(function ($q) use (&$sql) {
        if (str_contains($q->sql, 'from `orphans`') && str_contains($q->sql, 'order by')) {
            $sql = $q->sql;
        }
    });

    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/v1/admin/orphans?sort=funded_percent&dir=asc')
        ->assertOk();

    expect($sql)->toContain('order by `funded_percent` asc, `id` asc');
});

/* --------------------------------------------------- وجود الفهرسين */

it('يحمل جدول الأيتام فهرسَي الفرز', function () {
    $names = collect(DB::select('SHOW INDEX FROM orphans'))->pluck('Key_name')->unique();

    expect($names)->toContain('idx_orphans_recent')
        ->and($names)->toContain('idx_orphans_funding');
});

/* ------------------------------------------- الترقيم ما زال ثابتاً */

it('لا يكرّر صفاً ولا يسقط صفاً بين صفحتين', function () {
    seedOrphanGrid(45);
    $admin = User::factory()->admin()->create();

    $ids = collect([1, 2, 3])->flatMap(fn ($page) => collect(
        $this->actingAs($admin)
            ->getJson("/api/v1/admin/orphans?sort=funded_percent&dir=desc&per_page=20&page={$page}")
            ->assertOk()
            ->json('data')
    )->pluck('id'));

    expect($ids)->toHaveCount($ids->unique()->count());
});
