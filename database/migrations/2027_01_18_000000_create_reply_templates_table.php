<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 设置 → 回复模板：询盘和报价单详情页「回复客户」里选用的邮件模板（英文，发给客户）。
 * 内置 3 条：感谢询盘、发送报价、跟进催问。占位符 {customer_name}、{quote_number}、{salesperson}、{store_name}
 * 在后台填进模板时替换（App\Services\Sales\ReplyComposer）。邮件最后自动加业务员和店铺的签名，模板只写到「Best regards,」。
 * 回滚时删除整张表。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reply_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('subject');
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('reply_templates')->insert(array_map(fn (array $row) => [...$row, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now], [
            [
                'name' => '感谢询盘',
                'sort' => 10,
                'subject' => 'Thank you for your inquiry - {store_name}',
                'body' => <<<'TEXT'
                    Dear {customer_name},

                    Thank you for contacting {store_name}. My name is {salesperson}, and I will be your contact person for this project.

                    To recommend the right LED display and give you an accurate price, could you please tell me a little more:

                    1. Indoor or outdoor use, and where the screen will be installed
                    2. Screen size (width x height) or the main viewing distance
                    3. Fixed installation or rental (events, stage)
                    4. Quantity, and when you need the screen

                    If you have drawings or photos of the site, feel free to send them with your reply.

                    I look forward to hearing from you.

                    Best regards,
                    TEXT,
            ],
            [
                'name' => '发送报价',
                'sort' => 20,
                'subject' => 'Quotation {quote_number} from {store_name}',
                'body' => <<<'TEXT'
                    Dear {customer_name},

                    Thank you for your patience. As promised, here is our quotation {quote_number} for your LED display project:

                    - Product: [model and pixel pitch]
                    - Screen size: [width x height, number of cabinets]
                    - Price: [unit price and total, price terms such as EXW or FOB]
                    - Lead time: [working days after the deposit]
                    - Payment: [for example 30% deposit, balance before shipment]

                    The quotation is valid for [number] days. If you would like to change the screen size or the configuration, just let me know and I will update it for you.

                    Best regards,
                    TEXT,
            ],
            [
                'name' => '跟进催问',
                'sort' => 30,
                'subject' => 'Following up on your LED display project',
                'body' => <<<'TEXT'
                    Dear {customer_name},

                    I hope you are doing well. I am following up on the quotation {quote_number} I sent you a few days ago.

                    Do you have any questions about the price, the configuration or the delivery time? If your plans have changed, for example a different screen size or budget, please let me know and I will be glad to suggest another option.

                    If it helps, we can also arrange a video call to show you the product in action.

                    I look forward to your reply.

                    Best regards,
                    TEXT,
            ],
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('reply_templates');
    }
};
