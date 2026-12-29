<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 页面的显示位置：页脚哪一栏、是否在顶部导航，以及页面模板（联系我们带留言表单）。
 * 已有页面按网址别名归栏。
 */
return new class extends Migration
{
    private const LEGAL = ['privacy-policy', 'terms-of-service'];

    private const SERVICE = ['shipping-returns', 'contact', 'shipping-policy', 'returns-refunds', 'payment-methods'];

    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->string('footer_group', 20)->default('service')->after('show_in_footer');
            $table->boolean('show_in_header')->default(false)->after('footer_group');
            $table->string('template', 20)->default('default')->after('show_in_header');
        });

        DB::table('pages')->whereIn('slug', self::LEGAL)->update(['footer_group' => 'legal']);
        DB::table('pages')->whereIn('slug', self::SERVICE)->update(['footer_group' => 'service']);
        DB::table('pages')->whereNotIn('slug', [...self::LEGAL, ...self::SERVICE])->update(['footer_group' => 'company']);
        DB::table('pages')->where('slug', 'contact')->update(['template' => 'contact']);
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn(['footer_group', 'show_in_header', 'template']);
        });
    }
};
