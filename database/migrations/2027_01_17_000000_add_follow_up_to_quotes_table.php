<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 报价单跟进：负责人、最后跟进时间、首次回复时间和跟进记录表 quote_notes（结构同 inquiry_notes，删除报价单时一起删除）。
 * 已有的「内部备注」（admin_note）复制成一条跟进备注，标成旧内部备注（meta.legacy），时间取报价单的更新时间；
 * 有旧备注或后台改过状态的报价单，最后跟进时间也取更新时间。admin_note 列保留不动，以后不再写入。
 * 回滚时删除跟进记录表和新列，旧备注仍在 admin_note 里。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->foreignId('assigned_admin_id')->nullable()->after('status')->constrained('admins')->nullOnDelete();
            $table->timestamp('last_activity_at')->nullable()->after('submitted_at')->index();
            $table->timestamp('first_responded_at')->nullable()->after('last_activity_at');
        });

        Schema::create('quote_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
            // note 备注，status 改状态，assign 指派负责人，auto_assign 系统自动分配
            $table->string('type', 12)->default('note');
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::table('quotes')->whereNotNull('admin_note')->where('admin_note', '!=', '')->orderBy('id')
            ->select(['id', 'admin_note', 'updated_at'])
            ->chunk(500, function ($quotes): void {
                $rows = [];
                foreach ($quotes as $quote) {
                    if (trim($quote->admin_note) !== '') {
                        $rows[] = [
                            'quote_id' => $quote->id,
                            'admin_id' => null,
                            'type' => 'note',
                            'body' => $quote->admin_note,
                            'meta' => json_encode(['legacy' => true]),
                            'created_at' => $quote->updated_at,
                        ];
                    }
                }
                DB::table('quote_notes')->insert($rows);
            });

        DB::table('quotes')
            ->where(fn ($q) => $q->whereIn('status', ['contacted', 'won', 'closed'])->orWhereIn('id', DB::table('quote_notes')->select('quote_id')))
            ->update(['last_activity_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_notes');

        Schema::table('quotes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_admin_id');
            $table->dropIndex(['last_activity_at']);
            $table->dropColumn(['last_activity_at', 'first_responded_at']);
        });
    }
};
