<?php

namespace Tests\Feature;

use App\Mail\TestMail;
use Tests\TestCase;

class MailFooterTest extends TestCase
{
    public function test_a_store_name_ending_in_a_period_gets_one_period_in_the_footer(): void
    {
        config(['app.name' => 'Bright LED Technology Co., Ltd.']);

        $mail = new TestMail;

        $mail->assertSeeInHtml('Bright LED Technology Co., Ltd. All rights reserved.', false);
        $mail->assertSeeInText('Bright LED Technology Co., Ltd. All rights reserved.');
        $mail->assertDontSeeInHtml('Ltd..', false);
        $mail->assertDontSeeInText('Ltd..');
    }

    public function test_other_store_names_keep_the_period_after_the_name(): void
    {
        config(['app.name' => 'Acme LED']);

        (new TestMail)->assertSeeInHtml('Acme LED. All rights reserved.', false);
    }
}
