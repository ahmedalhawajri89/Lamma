<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فهرسا الفرز لشبكة الأيتام.
 *
 * `idx_orphans_grid (status, is_urgent, funded_percent)` كان يخدم الفلترة
 * لا الفرز: قائمة اللوحة تفرز بـ created_at (الافتراضي) أو funded_percent،
 * وكلاهما يقفز فوق is_urgent، فيسقط الاستعلام إلى filesort على كل الصفوف
 * المطابقة لا على العشرين المعروضة.
 *
 * مقيس على ٥٠٬٠٠٠ صفّ، MariaDB 10.11، نفس الاستعلام:
 *   القائمة الافتراضية قبل:  ٢٠٫١٨ مللي ثانية — Using filesort
 *   الفهرس وحده:             ١٧٫٣٢ مللي ثانية — لا يزال filesort
 *   الفهرس + توحيد الاتجاه:   ٠٫٣٣ مللي ثانية — Using where
 *
 * والفهرس وحده لا يكفي: ما دام الفرز `created_at DESC, id ASC` باتجاهين
 * مختلفين فلا يستطيع المحرّك قراءة الفهرس عكسياً. لذلك يرافق هذه الهجرة
 * تعديلٌ في OrphanController يوحّد اتجاه العمودين.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orphans', function (Blueprint $table) {
            $table->index(['status', 'created_at', 'id'], 'idx_orphans_recent');
            $table->index(['status', 'funded_percent', 'id'], 'idx_orphans_funding');
        });
    }

    public function down(): void
    {
        Schema::table('orphans', function (Blueprint $table) {
            $table->dropIndex('idx_orphans_recent');
            $table->dropIndex('idx_orphans_funding');
        });
    }
};
